"""
Teamindeling (GRO-114): wie kan er bij een training van een academie zijn.

Een kind kan bij een training zijn als het op die datum
- een lopend abonnement heeft (jaar of maand, status active of pending-cancel, gestart en nog niet
  geëindigd) zonder goedgekeurde pauze over die datum, of
- een betaald cyclusproduct heeft waarvan de cyclus die datum dekt, of een betaalde seizoenkaart voor
  het seizoen van die datum.

De data komt uit WooCommerce via de koppeling van GRO-117 (abonnement, pauze, inschrijving); de
cyclusperiodes vult Grovia in (tabel cyclus). Niets verdwijnt stil: een betaalde inschrijving zonder
bekend kind komt apart terug, zodat de pagina hem kan tonen.
"""
from dataclasses import dataclass, field
from datetime import date, datetime

from sqlalchemy import or_, select, true
from sqlalchemy.orm import Session

from .modellen import (
    IXLY_SCHALEN,
    Abonnement,
    Betaling,
    Cyclus,
    IndelingGrens,
    IndelingGroep,
    IndelingSegment,
    IndelingWeging,
    Inschrijving,
    IxlyScore,
    Kind,
    Les,
    Pauze,
)

BETAALD = ("processing", "completed")
ABONNEMENT_LOOPT = ("active", "pending-cancel")
SEIZOENKAART = "SEIZOEN"


@dataclass(frozen=True)
class Periode:
    seizoen: str
    code: str
    van: date
    tot: date


@dataclass
class Deelnemer:
    kind_id: int
    soort: str | None = None
    bronnen: list[str] = field(default_factory=list)


@dataclass
class Selectie:
    datum: date
    academie_code: str
    deelnemers: list[Deelnemer]
    # Betaalde inschrijvingen voor deze training waarvan het kind niet bekend is (geen kind_id).
    zonder_kind: list[int]


def _als_datum(waarde: date | datetime) -> date:
    return waarde.date() if isinstance(waarde, datetime) else waarde


def cyclus_van_inschrijving(slug: str | None) -> str | None:
    """'cyclus-2' -> 'C2', 'seizoenkaart-…' -> SEIZOENKAART, anders None (strippenkaart, proeftraining)."""
    tekst = (slug or "").strip().lower()
    if tekst.startswith("seizoenkaart"):
        return SEIZOENKAART
    if tekst.startswith("cyclus-"):
        nummer = tekst.removeprefix("cyclus-").split("-")[0]
        code = f"C{nummer}"
        return code if code in ("C1", "C2", "C3", "C4") else None
    return None


def dekt_inschrijving(slug: str | None, besteld_op: date, datum: date, cycli: list[Periode]) -> bool:
    """Dekt een inschrijving (pa_inschrijving) die op besteld_op gekocht is, een training op datum?

    Een cyclusproduct hoort bij de eerstvolgende cyclus met die code die op de besteldatum nog niet
    voorbij is: wie in juni 'cyclus-1' koopt, koopt C1 van het nieuwe seizoen. Een seizoenkaart hoort
    bij het seizoen van de eerste cyclus die op de besteldatum nog niet voorbij is, en dekt dat seizoen
    van het begin van de eerste tot het einde van de laatste cyclus.
    """
    code = cyclus_van_inschrijving(slug)
    if code is None:
        return False
    nog_niet_voorbij = sorted((c for c in cycli if c.tot >= besteld_op), key=lambda c: c.van)
    if code == SEIZOENKAART:
        if not nog_niet_voorbij:
            return False
        seizoen = nog_niet_voorbij[0].seizoen
        van_seizoen = [c for c in cycli if c.seizoen == seizoen]
        return min(c.van for c in van_seizoen) <= datum <= max(c.tot for c in van_seizoen)
    cyclus = next((c for c in nog_niet_voorbij if c.code == code), None)
    return cyclus is not None and cyclus.van <= datum <= cyclus.tot


def gedekte_cycli(slug: str | None, besteld_op: date, cycli: list[Periode]) -> list[Periode]:
    """De cycli die een inschrijving dekt, met de regels van dekt_inschrijving; voor de afdracht (GRO-123)."""
    code = cyclus_van_inschrijving(slug)
    if code is None:
        return []
    nog_niet_voorbij = sorted((c for c in cycli if c.tot >= besteld_op), key=lambda c: c.van)
    if code == SEIZOENKAART:
        if not nog_niet_voorbij:
            return []
        seizoen = nog_niet_voorbij[0].seizoen
        return sorted((c for c in cycli if c.seizoen == seizoen), key=lambda c: c.van)
    cyclus = next((c for c in nog_niet_voorbij if c.code == code), None)
    return [cyclus] if cyclus else []


def abonnement_loopt(abonnement: Abonnement, datum: date) -> bool:
    if abonnement.status not in ABONNEMENT_LOOPT:
        return False
    if abonnement.start_op > datum:
        return False
    return abonnement.eind_op is None or abonnement.eind_op >= datum


def cycli_van(sessie: Session, academie_code: str) -> list[Periode]:
    return [
        Periode(c.seizoen, c.code, c.van, c.tot)
        for c in sessie.scalars(select(Cyclus).where(Cyclus.academie_code == academie_code))
    ]


def eerstvolgende_training(sessie: Session, academie_code: str, vanaf: date) -> date | None:
    """De eerste training op of na vanaf die niet uitvalt."""
    return sessie.scalar(
        select(Les.datum)
        .where(Les.academie_code == academie_code, Les.datum >= vanaf, Les.status != "uitgevallen")
        .order_by(Les.datum)
        .limit(1)
    )


def _gepauzeerd(sessie: Session, abonnement: Abonnement, datum: date) -> bool:
    koppeling = [Pauze.abonnement_id == abonnement.id]
    if abonnement.woo_abonnement_id is not None:
        # Een pauze van vóór de koppeling heeft alleen het WooCommerce-nummer.
        koppeling.append(Pauze.woo_abonnement_id == abonnement.woo_abonnement_id)
    return sessie.scalar(
        select(Pauze.id)
        .where(
            Pauze.test == abonnement.test,
            or_(*koppeling),
            Pauze.status == "goedgekeurd",
            Pauze.van <= datum,
            Pauze.tot >= datum,
        )
        .limit(1)
    ) is not None


def deelnemers_op(sessie: Session, datum: date, academie_code: str, test: bool = False) -> Selectie:
    """Iedereen die op datum bij een training van de academie kan zijn, één keer per kind.

    `test`: alleen kinderen van test.grovia.nl in plaats van alleen echte (GRO-144).
    """
    per_kind: dict[int, Deelnemer] = {}

    def voeg_toe(kind_id: int, soort: str | None, bron: str) -> None:
        deelnemer = per_kind.setdefault(kind_id, Deelnemer(kind_id=kind_id))
        # Een abonnement wint van een losse aankoop; die komt als eerste langs.
        deelnemer.soort = deelnemer.soort or soort
        deelnemer.bronnen.append(bron)

    for abonnement in sessie.scalars(
        select(Abonnement)
        .where(
            Abonnement.test == test,
            Abonnement.academie_code == academie_code,
            Abonnement.status.in_(ABONNEMENT_LOOPT),
        )
        .order_by(Abonnement.id)
    ):
        if abonnement_loopt(abonnement, datum) and not _gepauzeerd(sessie, abonnement, datum):
            voeg_toe(abonnement.kind_id, abonnement.soort, f"abonnement:{abonnement.vorm}")

    cycli = cycli_van(sessie, academie_code)
    zonder_kind: list[int] = []
    for inschrijving in sessie.scalars(
        select(Inschrijving)
        .where(
            Inschrijving.test == test,
            Inschrijving.academie_code == academie_code,
            Inschrijving.status.in_(BETAALD),
        )
        .order_by(Inschrijving.besteld_op, Inschrijving.id)
    ):
        besteld = _als_datum(inschrijving.besteld_op)
        if not dekt_inschrijving(inschrijving.inschrijving, besteld, datum, cycli):
            continue
        if inschrijving.kind_id is None:
            zonder_kind.append(inschrijving.woo_order_id)
            continue
        voeg_toe(inschrijving.kind_id, inschrijving.soort, f"inschrijving:{inschrijving.inschrijving}")

    actief = set(sessie.scalars(select(Kind.id).where(Kind.id.in_(per_kind), Kind.actief == true())))
    deelnemers = [d for kind_id, d in sorted(per_kind.items()) if kind_id in actief]
    return Selectie(datum=datum, academie_code=academie_code, deelnemers=deelnemers,
                    zonder_kind=sorted(set(zonder_kind)))


# --- Rekenen (GRO-136): dezelfde regel als Teams.gs in de Sheet (ADR-015, ADR-022). -----------

GEWOGEN_KOLOMMEN = (*IXLY_SCHALEN, "levels_voltooid", "levels_perfect")


def teamseizoen(datum: date) -> str:
    """Seizoen met de 1-meigrens, zoals bepaalTeamSeizoen in Teams.gs: 9 december 2026 -> '2627'."""
    start = datum.year if datum.month >= 5 else datum.year - 1
    return f"{start % 100:02d}{(start + 1) % 100:02d}"


def totaalscore(scores: dict, wegingen: dict[str, float]) -> float | None:
    """Gewogen gemiddelde over de kolommen met gewicht > 0; None als er een ontbreekt of niets weegt."""
    som = totaal_gewicht = 0.0
    for kolom in GEWOGEN_KOLOMMEN:
        gewicht = float(wegingen.get(kolom) or 0)
        if gewicht <= 0:
            continue
        waarde = scores.get(kolom)
        if waarde is None:
            return None
        som += float(waarde) * gewicht
        totaal_gewicht += gewicht
    if not totaal_gewicht:
        return None
    return round(som / totaal_gewicht, 2)


def leeftijdsgroep(geboortedatum: date | None, soort: str, academie: str,
                   grenzen: dict[tuple[str | None, str], int]) -> str:
    """'jong' als het geboortejaar >= de grens is; de grens van de academie gaat voor de algemene."""
    grens = grenzen.get((academie, soort), grenzen.get((None, soort)))
    if grens is None or geboortedatum is None:
        return ""
    return "jong" if geboortedatum.year >= grens else "oud"


def rangschik(rijen: list[dict]) -> list[dict]:
    """Hoog naar laag op totaalscore; gelijke score = gelijke ranking (1, 1, 3), daarbinnen op naam."""
    gesorteerd = sorted(rijen, key=lambda r: (-r["totaalscore"], r["naam"].lower(), r["kind_id"]))
    vorige, ranking = None, 0
    for i, rij in enumerate(gesorteerd, start=1):
        if rij["totaalscore"] != vorige:
            ranking, vorige = i, rij["totaalscore"]
        rij["ranking"] = ranking
    return gesorteerd


def verdeel_groottes(aantal: int, groepen: int) -> list[int]:
    basis, rest = divmod(aantal, groepen)
    return [basis + (1 if i < rest else 0) for i in range(groepen)]


STANDAARD_AANTAL_GROEPEN = 3


def groepsnamen(aantal: int) -> list[str]:
    """Genummerde groepen van sterk naar zwak: #1, #2, … (geen C-namen, keuze van Max 2026-12-10)."""
    return [f"#{n}" for n in range(1, aantal + 1)]


def aantal_groepen(segmenten: dict[tuple[str | None, str, str], int], academie: str, leeftijd: str,
                   soort: str) -> int:
    """Het aantal van de academie, anders dat voor alle academies, anders de standaard."""
    return segmenten.get((academie, leeftijd, soort),
                         segmenten.get((None, leeftijd, soort), STANDAARD_AANTAL_GROEPEN))


def deel_in(gerangschikt: list[dict], namen: list[str]) -> None:
    """Zet 'voorstel' op elke rij: de rest gaat naar de bovenste groepen."""
    if not namen:
        for rij in gerangschikt:
            rij["voorstel"] = ""
        return
    positie = 0
    for naam, grootte in zip(namen, verdeel_groottes(len(gerangschikt), len(namen)), strict=True):
        for rij in gerangschikt[positie: positie + grootte]:
            rij["voorstel"] = naam
        positie += grootte


def _orders_per_kind(sessie: Session, kind_ids: set[int]) -> dict[int, list[tuple[int, date]]]:
    """Alle WooCommerce-orders van deze kinderen, met besteldatum: losse aankopen en abonnementsbetalingen."""
    uit: dict[int, list[tuple[int, date]]] = {}
    for kind_id, order_id, besteld in sessie.execute(
        select(Inschrijving.kind_id, Inschrijving.woo_order_id, Inschrijving.besteld_op)
        .where(Inschrijving.kind_id.in_(kind_ids))
    ):
        uit.setdefault(kind_id, []).append((order_id, _als_datum(besteld)))
    for kind_id, order_id, besteld in sessie.execute(
        select(Abonnement.kind_id, Betaling.woo_order_id, Betaling.besteld_op)
        .join(Abonnement, Betaling.abonnement_id == Abonnement.id)
        .where(Abonnement.kind_id.in_(kind_ids), Betaling.woo_order_id.is_not(None))
    ):
        uit.setdefault(kind_id, []).append((order_id, _als_datum(besteld)))
    return uit


def _als_dict(score: IxlyScore) -> dict:
    return {kolom: getattr(score, kolom) for kolom in GEWOGEN_KOLOMMEN}


def scores_per_kind(sessie: Session, kinderen: list[Kind], seizoen: str) -> dict[int, dict]:
    """De Ixly-score van elk kind in dit seizoen.

    Uit de API via een order van het kind die in dit seizoen besteld is (de laatst opgehaalde wint); anders
    uit de Sheet-import op seizoen en naam_slug. Nooit een score van een ander seizoen (ADR-015).
    """
    orders = _orders_per_kind(sessie, {k.id for k in kinderen})
    order_naar_kind = {
        order_id: kind_id
        for kind_id, lijst in orders.items()
        for order_id, besteld in lijst
        if teamseizoen(besteld) == seizoen
    }
    uit: dict[int, dict] = {}
    if order_naar_kind:
        for score in sessie.scalars(
            select(IxlyScore)
            .where(IxlyScore.order_id.in_(order_naar_kind))
            .order_by(IxlyScore.opgehaald_op, IxlyScore.id)
        ):
            uit[order_naar_kind[score.order_id]] = _als_dict(score)
    zonder = {k.naam_slug: k.id for k in kinderen if k.id not in uit and k.naam_slug}
    if zonder:
        for score in sessie.scalars(
            select(IxlyScore).where(IxlyScore.seizoen == seizoen, IxlyScore.naam_slug.in_(zonder))
        ):
            uit[zonder[score.naam_slug]] = _als_dict(score)
    return uit


@dataclass
class Indeling:
    academie_code: str
    datum: date
    seizoen: str
    segmenten: dict[str, list[dict]]  # 'jong|speler' -> gerangschikte rijen
    zonder_indeling: list[dict]
    zonder_kind: list[int]
    meldingen: list[str]


def _naam(kind: Kind) -> str:
    return f"{kind.voornaam} {kind.achternaam}".strip()


def bereken_indeling(sessie: Session, academie_code: str, datum: date, test: bool = False) -> Indeling:
    """De teamindeling voor een training: selectie (deelnemers_op), score, segment, ranking en voorstel."""
    seizoen = teamseizoen(datum)
    selectie = deelnemers_op(sessie, datum, academie_code, test)
    kinderen = {k.id: k for k in sessie.scalars(
        select(Kind).where(Kind.id.in_([d.kind_id for d in selectie.deelnemers])))}
    wegingen = {w.kolom: w.gewicht for w in sessie.scalars(select(IndelingWeging))}
    grenzen = {(g.academie_code, g.soort): g.geboortejaar for g in sessie.scalars(select(IndelingGrens))}
    aantallen = {
        (g.academie_code, g.leeftijd, g.soort): g.aantal for g in sessie.scalars(select(IndelingSegment))}
    handmatig = {
        g.kind_id: g.groep
        for g in sessie.scalars(select(IndelingGroep).where(
            IndelingGroep.academie_code == academie_code, IndelingGroep.seizoen == seizoen))
    }
    scores = scores_per_kind(sessie, list(kinderen.values()), seizoen)
    geen_gewicht = not any((wegingen.get(k) or 0) > 0 for k in GEWOGEN_KOLOMMEN)

    meldingen = []
    if not cycli_van(sessie, academie_code):
        meldingen.append(
            "Er zijn geen cyclusperiodes ingevuld: cyclusproducten en seizoenkaarten tellen niet mee.")
    if geen_gewicht:
        meldingen.append("Er weegt geen enkele score mee: vul de wegingen in.")

    segmenten: dict[str, list[dict]] = {}
    zonder: list[dict] = []
    for deelnemer in selectie.deelnemers:
        kind = kinderen[deelnemer.kind_id]
        soort = deelnemer.soort or ""
        rij = {
            "kind_id": kind.id, "naam": _naam(kind), "geboortedatum": kind.geboortedatum,
            "club": kind.club, "team": kind.team, "soort": soort, "bronnen": deelnemer.bronnen,
            "scores": scores.get(kind.id), "totaalscore": None,
            "groep": handmatig.get(kind.id, ""),
        }
        if rij["scores"] is None:
            zonder.append({**rij, "reden": "nog geen score bekend"})
            continue
        rij["totaalscore"] = totaalscore(rij["scores"], wegingen)
        if rij["totaalscore"] is None:
            reden = "er weegt geen enkele score mee" if geen_gewicht else "onvolledige score"
            zonder.append({**rij, "reden": reden})
            continue
        if soort not in ("speler", "keeper"):
            zonder.append({**rij, "reden": "speler of keeper onbekend"})
            continue
        leeftijd = leeftijdsgroep(kind.geboortedatum, soort, academie_code, grenzen)
        if not leeftijd:
            heeft_grens = (academie_code, soort) in grenzen or (None, soort) in grenzen
            zonder.append({**rij, "reden": "geen geboortedatum" if heeft_grens
                           else f"geen geboortejaargrens voor {soort}"})
            continue
        segmenten.setdefault(f"{leeftijd}|{soort}", []).append(rij)

    for sleutel, rijen in segmenten.items():
        leeftijd, soort = sleutel.split("|")
        gerangschikt = rangschik(rijen)
        deel_in(gerangschikt, groepsnamen(aantal_groepen(aantallen, academie_code, leeftijd, soort)))
        segmenten[sleutel] = gerangschikt

    zonder.sort(key=lambda r: r["naam"].lower())
    return Indeling(academie_code=academie_code, datum=datum, seizoen=seizoen, segmenten=segmenten,
                    zonder_indeling=zonder, zonder_kind=selectie.zonder_kind, meldingen=meldingen)


def bewaar_groep(sessie: Session, academie_code: str, seizoen: str, kind_id: int, groep: str,
                 door: str | None) -> None:
    """Zet of wist (lege groep) de handmatige groep van een kind; matcht op kind, nooit op positie."""
    bestaand = sessie.scalar(select(IndelingGroep).where(
        IndelingGroep.academie_code == academie_code, IndelingGroep.seizoen == seizoen,
        IndelingGroep.kind_id == kind_id))
    groep = groep.strip()
    if not groep:
        if bestaand is not None:
            sessie.delete(bestaand)
        return
    if bestaand is None:
        bestaand = IndelingGroep(academie_code=academie_code, seizoen=seizoen, kind_id=kind_id, groep=groep)
        sessie.add(bestaand)
    bestaand.groep, bestaand.bijgewerkt_door, bestaand.bijgewerkt_op = groep, door, datetime.now()
