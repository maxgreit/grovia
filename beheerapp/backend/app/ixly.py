"""
Ixly spiegelen (GRO-126). De Functions ixly-aanmelding, ixly-status en ixly-scores sturen
na hun eigen werk een kopie hierheen; het importscript stuurt de historie uit de Sheet.

Alle endpoints zijn idempotent: dezelfde aanroep twee keer geeft geen dubbele rijen.
Een resultaat met 'fout' (Ixly was even onbereikbaar) slaan we over, zodat een storing
nooit een eerder goed antwoord overschrijft.
"""
import logging
from collections.abc import Callable
from datetime import UTC, date, datetime
from typing import Annotated, Any

from fastapi import APIRouter, Depends, Request
from pydantic import BaseModel, BeforeValidator, Field, StringConstraints, ValidationError
from sqlalchemy import select
from sqlalchemy.exc import IntegrityError
from sqlalchemy.orm import Session

from .beveiliging import vereis_interne_sleutel, vereis_voorproef
from .modellen import IXLY_BRONNEN, IXLY_SCHALEN, IxlyKandidaat, IxlyScore, IxlyTaak

log = logging.getLogger("grovia.beheerapp.ixly")

# Ixly-sleutel per game -> kolom; dezelfde vertaling als VELD_VERTALING in Scores.gs.
VELD_VERTALING = {
    "blocks": {"planning": "blocks_planning", "flexibility": "blocks_flexibiliteit"},
    "rally": {
        "performance": "rally_prestatie",
        "quality": "rally_kwaliteit",
        "reaction_time": "rally_reactiesnelheid",
        "consistence": "rally_consistentie",
        "sustained_attention": "rally_volgehouden_aandacht",
        "response_inhibition": "rally_respons_inhibitie",
        "response_to_mistakes": "rally_reactie_op_fouten",
    },
}

MAX_PER_AANROEP = 500


# --- omzetten van wat Ixly en de Sheet aanleveren ----------------------------


def _leeg_is_none(waarde: Any) -> Any:
    if waarde is None or (isinstance(waarde, str) and not waarde.strip()):
        return None
    return waarde


_NL_FORMATEN = ("%d-%m-%Y", "%d/%m/%Y", "%d-%m-%Y %H:%M:%S", "%d/%m/%Y %H:%M:%S")


def _lees_tijdstip(tekst: str) -> datetime | None:
    """ISO (Ixly, Apps Script) of de Nederlandse notatie van een Sheets-export; anders None."""
    tekst = tekst.strip()
    try:
        return datetime.fromisoformat(tekst.replace("Z", "+00:00"))
    except ValueError:
        pass
    for formaat in _NL_FORMATEN:
        try:
            return datetime.strptime(tekst, formaat)
        except ValueError:
            continue
    return None


def _naar_utc_zonder_zone(waarde: Any) -> Any:
    """
    Ixly geeft tijden met zone; de database bewaart UTC zonder zone. Een onleesbare
    datum wordt None in plaats van een fout: een tijdstip is nooit reden om een rij te weigeren.
    """
    waarde = _leeg_is_none(waarde)
    if isinstance(waarde, str):
        waarde = _lees_tijdstip(waarde)
    if isinstance(waarde, datetime) and waarde.tzinfo is not None:
        waarde = waarde.astimezone(UTC).replace(tzinfo=None)
    return waarde


def _alleen_datum(waarde: Any) -> Any:
    waarde = _leeg_is_none(waarde)
    if isinstance(waarde, str):
        tijdstip = _lees_tijdstip(waarde)
        waarde = tijdstip.date() if tijdstip else None
    return waarde


def _getal(waarde: Any) -> Any:
    """De Sheet-export gebruikt soms een komma als decimaalteken."""
    waarde = _leeg_is_none(waarde)
    if isinstance(waarde, str):
        waarde = waarde.strip().replace(",", ".")
    return waarde


OrderId = Annotated[int, Field(gt=0)]
Tekst = Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=200)]
Tijdstip = Annotated[datetime | None, BeforeValidator(_naar_utc_zonder_zone)]
Datum = Annotated[date | None, BeforeValidator(_alleen_datum)]
Kommagetal = Annotated[float | None, BeforeValidator(_getal)]
Geheel = Annotated[int | None, BeforeValidator(_getal)]


class TaakRef(BaseModel):
    naam: Tekst
    assignment_uuid: Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=64)]


Naam = Annotated[
    Annotated[str, StringConstraints(strip_whitespace=True, max_length=200)] | None,
    BeforeValidator(_leeg_is_none),
]


class Aanmelding(BaseModel):
    order_id: OrderId
    naam_kind: Naam = None
    candidate_uuid: Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=64)]
    school_code: Annotated[
        Annotated[str, StringConstraints(max_length=10)] | None, BeforeValidator(_leeg_is_none)
    ] = None
    taken: list[TaakRef] = Field(default_factory=list, max_length=20)


class TaakStatus(TaakRef):
    state: Annotated[
        Annotated[str, StringConstraints(max_length=50)] | None, BeforeValidator(_leeg_is_none)
    ] = None
    completed_at: Tijdstip = None


class OrderStatus(BaseModel):
    order_id: OrderId
    af: bool = False
    completed_at: Datum = None
    taken: list[TaakStatus] = Field(default_factory=list, max_length=20)
    fout: str | None = None


class Statussen(BaseModel):
    # Per order gevalideerd in de handler: één afwijkende order mag de rest niet tegenhouden.
    orders: list[dict[str, Any]] = Field(max_length=MAX_PER_AANROEP)


class ScoreResultaat(BaseModel):
    blocks: dict[str, Kommagetal] = Field(default_factory=dict)
    rally: dict[str, Kommagetal] = Field(default_factory=dict)
    levels_voltooid: Geheel = None
    levels_perfect: Geheel = None
    fout: str | None = None


class Scores(BaseModel):
    resultaten: dict[str, dict[str, Any]] = Field(max_length=MAX_PER_AANROEP)


class _ScoreVanOrder(BaseModel):
    order_id: OrderId
    resultaat: ScoreResultaat


class ImportRij(BaseModel):
    seizoen: Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=20)]
    naam_slug: Tekst
    naam_kind: Naam = None
    blocks_planning: Kommagetal = None
    blocks_flexibiliteit: Kommagetal = None
    rally_prestatie: Kommagetal = None
    rally_kwaliteit: Kommagetal = None
    rally_reactiesnelheid: Kommagetal = None
    rally_consistentie: Kommagetal = None
    rally_volgehouden_aandacht: Kommagetal = None
    rally_respons_inhibitie: Kommagetal = None
    rally_reactie_op_fouten: Kommagetal = None
    levels_voltooid: Geheel = None
    levels_perfect: Geheel = None
    bron: str | None = None
    opgehaald_op: Tijdstip = None


class ScoresImport(BaseModel):
    rijen: list[ImportRij] = Field(max_length=MAX_PER_AANROEP)


# --- opslaan -----------------------------------------------------------------


def _nu() -> datetime:
    return datetime.now(UTC).replace(tzinfo=None)


def _kandidaat(sessie: Session, order_id: int) -> IxlyKandidaat:
    kandidaat = sessie.get(IxlyKandidaat, order_id)
    if kandidaat is None:
        kandidaat = IxlyKandidaat(order_id=order_id, af=False)
        sessie.add(kandidaat)
    kandidaat.bijgewerkt_op = _nu()
    return kandidaat


def _taak(sessie: Session, order_id: int, ref: TaakRef) -> IxlyTaak:
    taak = sessie.get(IxlyTaak, ref.assignment_uuid)
    if taak is None:
        taak = IxlyTaak(assignment_uuid=ref.assignment_uuid)
        sessie.add(taak)
    taak.order_id = order_id
    taak.naam = ref.naam
    taak.bijgewerkt_op = _nu()
    return taak


def _vertaal_scores(resultaat: ScoreResultaat) -> dict[str, float]:
    kolommen = {}
    for game, vertaling in VELD_VERTALING.items():
        scores = getattr(resultaat, game)
        for ixly_sleutel, kolom in vertaling.items():
            if scores.get(ixly_sleutel) is not None:
                kolommen[kolom] = scores[ixly_sleutel]
    return kolommen


def _met_herkansing(sessie: Session, werk: Callable[[], dict], pogingen: int = 3) -> dict:
    """
    Twee kopieën voor dezelfde nieuwe order die tegelijk binnenkomen, willen allebei een
    rij invoegen; de tweede botst op de unieke sleutel. Dan opnieuw: de rij bestaat nu,
    dus het wordt een update. Zo gaat er geen kopie verloren.
    """
    for poging in range(1, pogingen + 1):
        try:
            return werk()
        except IntegrityError:
            sessie.rollback()
            if poging == pogingen:
                raise
            log.info("ixly: gelijktijdige invoer, opnieuw (poging %s)", poging + 1)
    raise AssertionError("onbereikbaar")


def maak_ixly_router() -> APIRouter:
    router = APIRouter(prefix="/intern/ixly", dependencies=[Depends(vereis_interne_sleutel)])

    def sessie(request: Request):
        with request.app.state.sessiefabriek() as s:
            yield s

    @router.post("/aanmelding")
    def aanmelding(invoer: Aanmelding, s: Session = Depends(sessie)) -> dict:
        def werk() -> dict:
            kandidaat = _kandidaat(s, invoer.order_id)
            kandidaat.candidate_uuid = invoer.candidate_uuid
            kandidaat.school_code = invoer.school_code
            if invoer.naam_kind:  # een aanroep zonder naam wist een bekende naam niet
                kandidaat.naam_kind = invoer.naam_kind
            for ref in invoer.taken:
                _taak(s, invoer.order_id, ref)
            s.commit()
            return {"kandidaten": 1, "taken": len(invoer.taken)}

        return _met_herkansing(s, werk)

    @router.post("/status")
    def status(invoer: Statussen, s: Session = Depends(sessie)) -> dict:
        def werk() -> dict:
            kandidaten = taken = overgeslagen = 0
            for ruw in invoer.orders:
                try:
                    order = OrderStatus.model_validate(ruw)
                except ValidationError:
                    log.warning("ixly-status: order overgeslagen (ongeldige invoer)")
                    overgeslagen += 1
                    continue
                if order.fout:
                    overgeslagen += 1
                    continue
                kandidaat = _kandidaat(s, order.order_id)
                # Afgerond blijft afgerond: een lege status (bijv. een tijdelijke 404) zet niets terug.
                if order.af:
                    kandidaat.af = True
                    kandidaat.afgerond_op = order.completed_at or kandidaat.afgerond_op
                elif not kandidaat.af:
                    kandidaat.af = False
                kandidaten += 1
                for taak_status in order.taken:
                    taak = _taak(s, order.order_id, taak_status)
                    if taak_status.state:  # een lege status (Ixly onbereikbaar) wist niets
                        taak.status = taak_status.state
                        taak.afgerond_op = taak_status.completed_at
                    taken += 1
                s.flush()
            s.commit()
            return {"kandidaten": kandidaten, "taken": taken, "overgeslagen": overgeslagen}

        return _met_herkansing(s, werk)

    @router.post("/scores")
    def scores(invoer: Scores, s: Session = Depends(sessie)) -> dict:
        def werk() -> dict:
            opgeslagen = overgeslagen = 0
            for sleutel, ruw in invoer.resultaten.items():
                try:
                    geldig = _ScoreVanOrder.model_validate({"order_id": sleutel, "resultaat": ruw})
                except ValidationError:
                    log.warning("ixly-scores: resultaat overgeslagen (ongeldige invoer)")
                    overgeslagen += 1
                    continue
                order_id, resultaat = geldig.order_id, geldig.resultaat
                kolommen = _vertaal_scores(resultaat)
                levels = {
                    "levels_voltooid": resultaat.levels_voltooid,
                    "levels_perfect": resultaat.levels_perfect,
                }
                if resultaat.fout or (not kolommen and all(v is None for v in levels.values())):
                    overgeslagen += 1
                    continue
                score = s.scalar(select(IxlyScore).where(IxlyScore.order_id == order_id))
                if score is None:
                    score = IxlyScore(order_id=order_id)
                    s.add(score)
                for kolom in IXLY_SCHALEN:
                    setattr(score, kolom, kolommen.get(kolom))
                for kolom, waarde in levels.items():
                    setattr(score, kolom, waarde)
                score.bron = "api"
                score.opgehaald_op = _nu()
                opgeslagen += 1
                s.flush()
            s.commit()
            return {"scores": opgeslagen, "overgeslagen": overgeslagen}

        return _met_herkansing(s, werk)

    @router.post("/scores-import")
    def scores_import(invoer: ScoresImport, s: Session = Depends(sessie)) -> dict:
        def werk() -> dict:
            nieuw = bijgewerkt = 0
            for rij in invoer.rijen:
                score = s.scalar(
                    select(IxlyScore).where(
                        IxlyScore.seizoen == rij.seizoen, IxlyScore.naam_slug == rij.naam_slug
                    )
                )
                if score is None:
                    score = IxlyScore(seizoen=rij.seizoen, naam_slug=rij.naam_slug)
                    s.add(score)
                    nieuw += 1
                else:
                    bijgewerkt += 1
                for kolom in (*IXLY_SCHALEN, "levels_voltooid", "levels_perfect"):
                    setattr(score, kolom, getattr(rij, kolom))
                if rij.naam_kind:
                    score.naam_kind = rij.naam_kind
                score.bron = rij.bron if rij.bron in IXLY_BRONNEN else "import"
                score.opgehaald_op = rij.opgehaald_op or _nu()
                s.flush()
            s.commit()
            return {"nieuw": nieuw, "bijgewerkt": bijgewerkt}

        return _met_herkansing(s, werk)

    return router



_TUSSENVOEGSELS = {"van", "der", "den", "de", "het", "ter", "ten", "te", "in", "v", "d", "vd", "'t"}


def naam_uit_slug(slug: str | None) -> str | None:
    """Leesbare naam uit een naam-slug, als terugval zolang er geen echte naam is."""
    if not slug:
        return None
    delen = [d for d in slug.split("-") if d]
    return " ".join(
        d if i > 0 and d in _TUSSENVOEGSELS else d[:1].upper() + d[1:] for i, d in enumerate(delen)
    )


def maak_ixly_overzicht_router() -> APIRouter:
    """Alleen-lezen overzicht voor het scherm "Ixly" (GRO-128), voorlopig alleen in voorproef."""
    router = APIRouter(prefix="/ixly", dependencies=[Depends(vereis_voorproef)])

    def sessie(request: Request):
        with request.app.state.sessiefabriek() as s:
            yield s

    @router.get("/overzicht")
    def overzicht(s: Session = Depends(sessie)) -> dict:
        kandidaten = list(s.scalars(select(IxlyKandidaat).order_by(IxlyKandidaat.order_id.desc())))
        taken_per_order: dict[int, list[IxlyTaak]] = {}
        for taak in s.scalars(select(IxlyTaak).order_by(IxlyTaak.naam)):
            taken_per_order.setdefault(taak.order_id, []).append(taak)
        scores = list(s.scalars(select(IxlyScore).order_by(IxlyScore.opgehaald_op.desc())))
        orders_met_score = {sc.order_id for sc in scores if sc.order_id is not None}
        naam_per_order = {k.order_id: k.naam_kind for k in kandidaten if k.naam_kind}

        def naam_van_score(sc: IxlyScore) -> str | None:
            return sc.naam_kind or naam_per_order.get(sc.order_id) or naam_uit_slug(sc.naam_slug)

        per_bron: dict[str, int] = {}
        for sc in scores:
            per_bron[sc.bron] = per_bron.get(sc.bron, 0) + 1

        return {
            "tellingen": {
                "aanmeldingen": len(kandidaten),
                "af": sum(1 for k in kandidaten if k.af),
                "scores": len(scores),
                "scores_per_bron": per_bron,
            },
            "aanmeldingen": [
                {
                    "order_id": k.order_id,
                    "naam": k.naam_kind,
                    "school_code": k.school_code,
                    "af": k.af,
                    "afgerond_op": k.afgerond_op.isoformat() if k.afgerond_op else None,
                    "aangemaakt_op": k.aangemaakt_op.isoformat() if k.aangemaakt_op else None,
                    "heeft_score": k.order_id in orders_met_score,
                    "taken": [
                        {"naam": t.naam, "status": t.status} for t in taken_per_order.get(k.order_id, [])
                    ],
                }
                for k in kandidaten
            ],
            "scores": [
                {
                    "id": sc.id,
                    "order_id": sc.order_id,
                    "seizoen": sc.seizoen,
                    "naam_slug": sc.naam_slug,
                    "naam": naam_van_score(sc),
                    "bron": sc.bron,
                    "opgehaald_op": sc.opgehaald_op.date().isoformat() if sc.opgehaald_op else None,
                    "levels_voltooid": sc.levels_voltooid,
                    "levels_perfect": sc.levels_perfect,
                    "schalen": {kolom: getattr(sc, kolom) for kolom in IXLY_SCHALEN},
                }
                for sc in scores
            ],
        }

    return router
