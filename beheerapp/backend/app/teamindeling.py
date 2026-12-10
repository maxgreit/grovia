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

from sqlalchemy import or_, select
from sqlalchemy.orm import Session

from .modellen import Abonnement, Cyclus, Inschrijving, Kind, Les, Pauze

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
        .where(or_(*koppeling), Pauze.status == "goedgekeurd", Pauze.van <= datum, Pauze.tot >= datum)
        .limit(1)
    ) is not None


def deelnemers_op(sessie: Session, datum: date, academie_code: str) -> Selectie:
    """Iedereen die op datum bij een training van de academie kan zijn, één keer per kind."""
    per_kind: dict[int, Deelnemer] = {}

    def voeg_toe(kind_id: int, soort: str | None, bron: str) -> None:
        deelnemer = per_kind.setdefault(kind_id, Deelnemer(kind_id=kind_id))
        # Een abonnement wint van een losse aankoop; die komt als eerste langs.
        deelnemer.soort = deelnemer.soort or soort
        deelnemer.bronnen.append(bron)

    for abonnement in sessie.scalars(
        select(Abonnement)
        .where(Abonnement.academie_code == academie_code, Abonnement.status.in_(ABONNEMENT_LOOPT))
        .order_by(Abonnement.id)
    ):
        if abonnement_loopt(abonnement, datum) and not _gepauzeerd(sessie, abonnement, datum):
            voeg_toe(abonnement.kind_id, abonnement.soort, f"abonnement:{abonnement.vorm}")

    cycli = cycli_van(sessie, academie_code)
    zonder_kind: list[int] = []
    for inschrijving in sessie.scalars(
        select(Inschrijving)
        .where(Inschrijving.academie_code == academie_code, Inschrijving.status.in_(BETAALD))
        .order_by(Inschrijving.besteld_op, Inschrijving.id)
    ):
        besteld = _als_datum(inschrijving.besteld_op)
        if not dekt_inschrijving(inschrijving.inschrijving, besteld, datum, cycli):
            continue
        if inschrijving.kind_id is None:
            zonder_kind.append(inschrijving.woo_order_id)
            continue
        voeg_toe(inschrijving.kind_id, inschrijving.soort, f"inschrijving:{inschrijving.inschrijving}")

    actief = set(sessie.scalars(select(Kind.id).where(Kind.id.in_(per_kind), Kind.actief.is_(True))))
    deelnemers = [d for kind_id, d in sorted(per_kind.items()) if kind_id in actief]
    return Selectie(datum=datum, academie_code=academie_code, deelnemers=deelnemers,
                    zonder_kind=sorted(set(zonder_kind)))
