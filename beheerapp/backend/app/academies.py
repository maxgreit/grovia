"""
Academies en tarieven beheren (GRO-129).

Per academie: trainingsdag, tijd, locatie en actief. Per academie, soort (speler, keeper) en
abonnementsvorm (maand, jaar, los) een prijs en afdracht per training met een ingangsdatum
(addendum ADR-025). Een nieuw tarief laat de historie staan; een tarief dat al ingegaan is, blijft
staan (er kan al mee gerekend zijn), een toekomstig tarief mag weg.

Rechten: iedereen met een rol ziet alles, alleen een beheerder wijzigt.
"""
from datetime import date, datetime, time
from typing import Annotated, Literal
from zoneinfo import ZoneInfo

from fastapi import APIRouter, Depends, HTTPException, status
from pydantic import BaseModel, BeforeValidator, Field, StringConstraints, model_validator
from sqlalchemy import select
from sqlalchemy.exc import IntegrityError
from sqlalchemy.orm import Session

from .beveiliging import huidige_gebruiker, vereis_rol
from .database import haal_sessie
from .lessen import lesvrij_voor, maanden, werk_lessen_bij
from .modellen import TARIEFSOORTEN, TARIEFVORMEN, Academie, Gebruiker, Les, LesvrijePeriode, Tarief
from .project import Bedrag

_AMSTERDAM = ZoneInfo("Europe/Amsterdam")


def vandaag() -> date:
    """De datum in Nederland (in tests te vervangen)."""
    return datetime.now(_AMSTERDAM).date()


def _leeg_is_none(waarde):
    if isinstance(waarde, str) and not waarde.strip():
        return None
    return waarde.strip() if isinstance(waarde, str) else waarde


Locatie = Annotated[Annotated[str, StringConstraints(max_length=200)] | None, BeforeValidator(_leeg_is_none)]
Tijd = Annotated[time | None, BeforeValidator(_leeg_is_none)]


class AcademieIn(BaseModel):
    trainingsdag: Annotated[int | None, Field(ge=1, le=7)] = None  # 1 = maandag … 7 = zondag
    trainingstijd: Tijd = None
    locatie: Locatie = None
    actief: bool


class LesvrijIn(BaseModel):
    academie_code: Annotated[str | None, BeforeValidator(_leeg_is_none)] = None  # leeg = alle academies
    van: date
    tot: date  # tot en met
    omschrijving: Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=100)]

    @model_validator(mode="after")
    def _volgorde(self) -> "LesvrijIn":
        if self.tot < self.van:
            raise ValueError("de einddatum ligt voor de begindatum")
        return self


Reden = Annotated[Annotated[str, StringConstraints(max_length=500)] | None, BeforeValidator(_leeg_is_none)]


class UitvalIn(BaseModel):
    """Een les laat niet door (uitgevallen = True, met reden) of toch wel (False)."""

    uitgevallen: bool
    reden: Reden = None

    @model_validator(mode="after")
    def _reden_nodig(self) -> "UitvalIn":
        if self.uitgevallen and not self.reden:
            raise ValueError("geef een reden op")
        return self


class TariefIn(BaseModel):
    soort: Literal["speler", "keeper"]
    vorm: Literal["maand", "jaar", "los", "cyclus"] = "maand"
    # Euro's per training, opgeslagen in centen; hoogstens € 1.000 (houdt het ook ruim binnen INT).
    bedrag: Annotated[Bedrag, Field(le=100_000)]
    afdracht: Annotated[Bedrag, Field(le=100_000)]
    geldig_vanaf: date


def _volgorde(t: Tarief) -> tuple[int, int]:
    return TARIEFSOORTEN.index(t.soort), TARIEFVORMEN.index(t.vorm)


def _tarieven(academie_code: str, tarieven: list[Tarief], op: date) -> list[dict]:
    """Nieuwste eerst; per soort en vorm is het laatste ingegane tarief het tarief van vandaag."""
    geldend: dict[tuple[str, str], int] = {}
    for t in sorted(tarieven, key=lambda t: t.geldig_vanaf):
        if t.geldig_vanaf <= op:
            geldend[(t.soort, t.vorm)] = t.id
    return [
        {
            "id": t.id,
            "soort": t.soort,
            "vorm": t.vorm,
            "bedrag_cent": t.bedrag_cent,
            "afdracht_cent": t.afdracht_cent,
            "geldig_vanaf": t.geldig_vanaf.isoformat(),
            "geldt_nu": geldend.get((t.soort, t.vorm)) == t.id,
            "ingegaan": t.geldig_vanaf <= op,
        }
        # Nieuwste ingangsdatum eerst; binnen een datum speler voor keeper, maand, jaar, los.
        for t in sorted(sorted(tarieven, key=_volgorde), key=lambda t: t.geldig_vanaf, reverse=True)
    ]


def _academie(a: Academie, tarieven: list[Tarief], op: date) -> dict:
    return {
        "code": a.code,
        "naam": a.naam,
        "trainingsdag": a.trainingsdag,
        "trainingstijd": a.trainingstijd.strftime("%H:%M") if a.trainingstijd else None,
        "locatie": a.locatie,
        "actief": a.actief,
        "tarieven": _tarieven(a.code, tarieven, op),
    }


def _haal(s: Session, code: str) -> Academie:
    academie = s.get(Academie, code)
    if academie is None:
        raise HTTPException(status.HTTP_404_NOT_FOUND, "academie bestaat niet")
    return academie


def maak_academies_router() -> APIRouter:
    router = APIRouter(prefix="/academies", tags=["academies"])
    beheerder = [Depends(vereis_rol("beheerder"))]

    @router.get("")
    def overzicht(s: Session = Depends(haal_sessie),
                  gebruiker: Gebruiker = Depends(huidige_gebruiker)) -> dict:
        op = vandaag()
        alle_tarieven = list(s.scalars(select(Tarief)))
        return {
            "academies": [
                _academie(a, [t for t in alle_tarieven if t.academie_code == a.code], op)
                for a in s.scalars(select(Academie).order_by(Academie.code))
            ],
            "vandaag": op.isoformat(),
            "rechten": {"wijzigen": gebruiker.rol == "beheerder"},
        }

    @router.put("/{code}", dependencies=beheerder)
    def wijzig(code: str, invoer: AcademieIn, s: Session = Depends(haal_sessie)) -> dict:
        academie = _haal(s, code)
        academie.trainingsdag = invoer.trainingsdag
        academie.trainingstijd = invoer.trainingstijd
        academie.locatie = invoer.locatie
        academie.actief = invoer.actief
        werk_lessen_bij(s, academie, vandaag())  # andere dag of niet meer actief: lessen mee (GRO-122)
        s.commit()
        tarieven = list(s.scalars(select(Tarief).where(Tarief.academie_code == code)))
        return _academie(academie, tarieven, vandaag())

    @router.get("/{code}/tarieven")
    def tarieven(code: str, s: Session = Depends(haal_sessie),
                 _gebruiker: Gebruiker = Depends(huidige_gebruiker)) -> list[dict]:
        _haal(s, code)
        return _tarieven(code, list(s.scalars(select(Tarief).where(Tarief.academie_code == code))), vandaag())

    @router.post("/{code}/tarieven", dependencies=beheerder, status_code=status.HTTP_201_CREATED)
    def nieuw_tarief(code: str, invoer: TariefIn, s: Session = Depends(haal_sessie)) -> dict:
        _haal(s, code)
        tarief = Tarief(academie_code=code, soort=invoer.soort, vorm=invoer.vorm, bedrag_cent=invoer.bedrag,
                        afdracht_cent=invoer.afdracht, geldig_vanaf=invoer.geldig_vanaf)
        s.add(tarief)
        try:
            s.commit()
        except IntegrityError:
            s.rollback()
            raise HTTPException(
                status.HTTP_409_CONFLICT,
                "er is al een tarief voor deze soort en vorm met deze ingangsdatum; kies een andere datum",
            ) from None
        return {"id": tarief.id}

    @router.delete("/{code}/tarieven/{tarief_id}", dependencies=beheerder)
    def verwijder_tarief(code: str, tarief_id: int, s: Session = Depends(haal_sessie)) -> dict:
        tarief = s.get(Tarief, tarief_id)
        if tarief is None or tarief.academie_code != code:
            raise HTTPException(status.HTTP_404_NOT_FOUND, "tarief bestaat niet")
        if tarief.geldig_vanaf <= vandaag():
            raise HTTPException(
                status.HTTP_409_CONFLICT,
                "dit tarief is al ingegaan en blijft staan; "
                "voeg een nieuw tarief toe met een latere ingangsdatum",
            )
        s.delete(tarief)
        s.commit()
        return {"verwijderd": tarief_id}

    @router.put("/{code}/lessen/{les_id}", dependencies=beheerder)
    def uitval(code: str, les_id: int, invoer: UitvalIn, s: Session = Depends(haal_sessie)) -> dict:
        """Uitval vastleggen of terugdraaien. Verrekenen van een al betaalde maand is GRO-121."""
        les = s.get(Les, les_id)
        if les is None or les.academie_code != code:
            raise HTTPException(status.HTTP_404_NOT_FOUND, "les bestaat niet")
        if les.lesvrij_id is not None and not invoer.uitgevallen:
            raise HTTPException(
                status.HTTP_409_CONFLICT,
                "deze training valt uit door een lesvrije periode; "
                "verwijder of verkort die periode om hem te laten doorgaan",
            )
        les.status = "uitgevallen" if invoer.uitgevallen else "gepland"
        les.reden_uitval = invoer.reden if invoer.uitgevallen else None
        les.lesvrij_id = None
        s.commit()
        return {"id": les.id, "status": les.status, "reden": les.reden_uitval}

    @router.get("/{code}/lessen")
    def lessen(code: str, s: Session = Depends(haal_sessie),
               _gebruiker: Gebruiker = Depends(huidige_gebruiker)) -> dict:
        # Eerst bijwerken (idempotent): na een uitrol of een nieuw seizoen staan de lessen er dan meteen.
        werk_lessen_bij(s, _haal(s, code), vandaag())
        s.commit()
        return {
            "maanden": maanden(s, code, vandaag()),
            "lesvrij": [_lesvrij(p) for p in lesvrij_voor(s, code)],
        }

    return router


def _lesvrij(p: LesvrijePeriode) -> dict:
    return {"id": p.id, "academie_code": p.academie_code, "van": p.van.isoformat(), "tot": p.tot.isoformat(),
            "omschrijving": p.omschrijving}


def _werk_bij(s: Session, academie_code: str | None) -> None:
    """Lessen bijwerken van de academie, of van alle academies bij een periode voor iedereen."""
    if academie_code:
        werk_lessen_bij(s, _haal(s, academie_code), vandaag())
    else:
        for academie in s.scalars(select(Academie)):
            werk_lessen_bij(s, academie, vandaag())


def maak_lesvrij_router() -> APIRouter:
    """Lesvrije periodes (GRO-122): zomerstop en vakanties, voor één of alle academies."""
    router = APIRouter(prefix="/lesvrij", tags=["academies"])
    beheerder = [Depends(vereis_rol("beheerder"))]

    @router.get("")
    def overzicht(s: Session = Depends(haal_sessie),
                  _gebruiker: Gebruiker = Depends(huidige_gebruiker)) -> list:
        return [_lesvrij(p) for p in s.scalars(select(LesvrijePeriode).order_by(LesvrijePeriode.van))]

    @router.post("", dependencies=beheerder, status_code=status.HTTP_201_CREATED)
    def nieuw(invoer: LesvrijIn, s: Session = Depends(haal_sessie)) -> dict:
        if invoer.academie_code:
            _haal(s, invoer.academie_code)
        periode = LesvrijePeriode(academie_code=invoer.academie_code, van=invoer.van, tot=invoer.tot,
                                  omschrijving=invoer.omschrijving)
        s.add(periode)
        s.flush()
        _werk_bij(s, invoer.academie_code)
        s.commit()
        return {"id": periode.id}

    @router.delete("/{periode_id}", dependencies=beheerder)
    def verwijder(periode_id: int, s: Session = Depends(haal_sessie)) -> dict:
        periode = s.get(LesvrijePeriode, periode_id)
        if periode is None:
            raise HTTPException(status.HTTP_404_NOT_FOUND, "periode bestaat niet")
        code = periode.academie_code
        # Lessen die door deze periode uitvielen, gaan weer door (GRO-121).
        for les in s.scalars(select(Les).where(Les.lesvrij_id == periode.id)):
            les.status, les.reden_uitval, les.lesvrij_id = "gepland", None, None
        s.flush()
        s.delete(periode)
        s.flush()
        _werk_bij(s, code)
        s.commit()
        return {"verwijderd": periode_id}

    return router
