"""
Abonnementen uit WooCommerce ontvangen (GRO-117, ontwerp 2026-12-10).

De plugin `grovia-abonnementen` stuurt bij elke wijziging, en 's nachts als controle, per abonnement een
momentopname: het abonnement, de ouder, het kind (met de uuid uit WordPress, ADR-029) en de start- en
verlengingsorders. `POST /api/intern/wordpress/abonnementen`, alleen met de WordPress-sleutel.

Losse orders (cyclus, strippenkaart, seizoenkaart, proeftraining) komen via
`POST /api/intern/wordpress/orders`:
per orderregel een rij in `inschrijving`, met het kind op uuid of anders op ouder, naam en geboortedatum. Die
zijn nodig voor de teamindeling (GRO-114) en om Ixly (op order-ID) aan een kind te hangen.

Verwerken is idempotent: ouder op `woo_klant_id`, kind op `wp_uuid`, abonnement op `woo_abonnement_id`,
betaling op `woo_order_id`. Een momentopname die ouder is dan wat er al staat, wordt overgeslagen; de
volgorde waarin WordPress verstuurt is niet gegarandeerd. Elk abonnement is een eigen transactie: één
fout houdt de rest van de portie niet tegen.
"""

import logging
from datetime import UTC, date, datetime
from typing import Annotated, Literal

from fastapi import APIRouter, Depends
from pydantic import BaseModel, BeforeValidator, Field, StringConstraints
from sqlalchemy import case, select
from sqlalchemy.orm import Session

from .academies import _leeg_is_none
from .beveiliging import wordpress_is_test
from .database import haal_sessie
from .modellen import (
    Abonnement,
    AbonnementGebeurtenis,
    Academie,
    Betaling,
    Inschrijving,
    Kind,
    Ouder,
    Pauze,
)

MAX_PORTIE = 50
log = logging.getLogger(__name__)

Tekst100 = Annotated[str, StringConstraints(strip_whitespace=True, max_length=100)]


def _optioneel(lengte: int):
    return Annotated[
        Annotated[str, StringConstraints(strip_whitespace=True, max_length=lengte)] | None,
        BeforeValidator(_leeg_is_none),
    ]


Telefoon = _optioneel(30)
Club = _optioneel(100)
Team = _optioneel(50)
OptioneleDatum = Annotated[date | None, BeforeValidator(_leeg_is_none)]
OptioneelMoment = Annotated[datetime | None, BeforeValidator(_leeg_is_none)]
Cent = Annotated[int, Field(ge=0)]


class OuderIn(BaseModel):
    # Leeg bij een gast-checkout (losse order zonder account): dan herkennen op e-mail.
    woo_klant_id: Annotated[int | None, Field(gt=0), BeforeValidator(lambda w: w or None)] = None
    voornaam: Tekst100
    achternaam: Tekst100
    email: Annotated[
        str, StringConstraints(strip_whitespace=True, max_length=254, pattern=r"^[^@\s]+@[^@\s]+\.[^@\s]+$")
    ]
    telefoon: Telefoon = None


class KindIn(BaseModel):
    uuid: Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=36)]
    naam: Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=200)]
    geboortedatum: OptioneleDatum = None
    club: Club = None
    team: Team = None


class OrderKindIn(BaseModel):
    """Kind op een losse order: uuid als het uit een profiel komt (GRO-109), anders de checkoutvelden."""

    uuid: Annotated[str | None, BeforeValidator(_leeg_is_none)] = None
    naam: Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=200)]
    geboortedatum: OptioneleDatum = None
    club: Club = None
    team: Team = None


class BetalingIn(BaseModel):
    woo_order_id: Annotated[int, Field(gt=0)]
    soort: Literal["start", "verlenging"]
    bedrag_cent: Cent
    korting_cent: Cent = 0
    status: Literal[
        "pending", "processing", "on-hold", "completed", "cancelled", "refunded", "failed", "checkout-draft"
    ]
    besteld_op: datetime
    betaald_op: OptioneelMoment = None


class AbonnementIn(BaseModel):
    woo_abonnement_id: Annotated[int, Field(gt=0)]
    status: Literal["pending", "active", "on-hold", "pending-cancel", "cancelled", "expired"]
    vorm: Literal["maand", "jaar"] = "maand"
    academie_code: str
    soort: Literal["speler", "keeper"]
    start_op: date
    volgende_betaling_op: OptioneleDatum = None
    eind_op: OptioneleDatum = None
    gewijzigd_op: datetime
    ouder: OuderIn
    kind: OrderKindIn  # uuid uit het profiel; ontbreekt die (oud abonnement), dan naam en geboortedatum
    betalingen: list[BetalingIn] = []


class PortieIn(BaseModel):
    abonnementen: Annotated[list[AbonnementIn], Field(max_length=MAX_PORTIE)]


class RegelIn(BaseModel):
    woo_regel_id: Annotated[int, Field(gt=0)]
    product: Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=200)]
    inschrijving: Annotated[
        Annotated[str, StringConstraints(strip_whitespace=True, max_length=100)] | None,
        BeforeValidator(_leeg_is_none),
    ] = None
    academie_code: Annotated[str | None, BeforeValidator(_leeg_is_none)] = None
    soort: Annotated[Literal["speler", "keeper"] | None, BeforeValidator(_leeg_is_none)] = None
    bedrag_cent: Cent
    kind: OrderKindIn | None = None


class OrderIn(BaseModel):
    """Een losse order (geen abonnement): elke regel met een Grovia-product wordt een inschrijving."""

    woo_order_id: Annotated[int, Field(gt=0)]
    status: Literal[
        "pending", "processing", "on-hold", "completed", "cancelled", "refunded", "failed", "checkout-draft"
    ]
    besteld_op: datetime
    betaald_op: OptioneelMoment = None
    gewijzigd_op: datetime
    ouder: OuderIn
    regels: Annotated[list[RegelIn], Field(max_length=50)]


class OrderPortieIn(BaseModel):
    orders: Annotated[list[OrderIn], Field(max_length=MAX_PORTIE)]


def _utc(moment: datetime) -> datetime:
    """Naar UTC zonder zone, zoals de database datums bewaart."""
    return moment.astimezone(UTC).replace(tzinfo=None) if moment.tzinfo else moment


def splits_naam(naam: str) -> tuple[str, str]:
    """'Jan de Vries' → ('Jan', 'de Vries'). WordPress bewaart één naamveld per kind."""
    delen = naam.split(None, 1)
    return delen[0], (delen[1] if len(delen) > 1 else "")


def soort_bij_statuswissel(van: str | None, naar: str) -> str | None:
    """Welke gebeurtenis een statuswissel in Subscriptions is. None: niets vastleggen."""
    if van == naar:
        return None
    if naar == "pending":
        return "aangemaakt"
    if naar == "active":
        return {"on-hold": "hervat", "pending-cancel": "opzegging_ingetrokken"}.get(van or "", "gestart")
    # on-hold: in Subscriptions wacht het abonnement op een betaling; een pauze (ADR-032) laat het actief.
    return {
        "on-hold": "wacht_op_betaling",
        "pending-cancel": "opgezegd",
        "cancelled": "geannuleerd",
        "expired": "verlopen",
    }[naar]


def _ouder(s: Session, invoer: OuderIn, test: bool) -> Ouder:
    """Ouders van test en live zijn nooit dezelfde rij: test.grovia.nl is een kopie met dezelfde klanten."""
    email = invoer.email.lower()
    ouder = None
    hier = select(Ouder).where(Ouder.test == test)
    if invoer.woo_klant_id:
        ouder = s.scalar(hier.where(Ouder.woo_klant_id == invoer.woo_klant_id))
        if ouder is None:  # misschien al bekend zonder account (gast-checkout, overgang vanuit de Sheet)
            ouder = s.scalar(hier.where(Ouder.woo_klant_id.is_(None), Ouder.email == email))
    else:  # gast: liefst de ouder met een account op dit adres
        ouder = s.scalars(
            hier.where(Ouder.email == email)
            .order_by(case((Ouder.woo_klant_id.is_(None), 1), else_=0), Ouder.id)
        ).first()
    if ouder is None:
        ouder = Ouder(voornaam="", achternaam="", email=invoer.email, test=test)
        s.add(ouder)
    ouder.woo_klant_id = invoer.woo_klant_id or ouder.woo_klant_id
    ouder.voornaam = invoer.voornaam
    ouder.achternaam = invoer.achternaam
    ouder.email = invoer.email
    ouder.telefoon = invoer.telefoon or ouder.telefoon
    ouder.bijgewerkt_op = _utc(datetime.now(UTC))
    s.flush()
    return ouder


def _kind(s: Session, invoer: KindIn, ouder: Ouder) -> Kind:
    kind = s.scalar(select(Kind).where(Kind.test == ouder.test, Kind.wp_uuid == invoer.uuid))
    if kind is None:  # al bekend van een losse order, zonder uuid? Dan dat kind.
        kind = _zelfde_kind(s, ouder, invoer.naam, invoer.geboortedatum, zonder_uuid=True)
    if kind is None:
        kind = Kind(voornaam="", achternaam="", ouder=ouder, test=ouder.test)
        s.add(kind)
    kind.wp_uuid = invoer.uuid
    kind.voornaam, kind.achternaam = splits_naam(invoer.naam)
    kind.ouder = ouder
    kind.geboortedatum = invoer.geboortedatum
    kind.club = invoer.club
    kind.team = invoer.team
    kind.bijgewerkt_op = _utc(datetime.now(UTC))
    s.flush()
    return kind


def _zelfde_kind(
    s: Session, ouder: Ouder, naam: str, geboortedatum: date | None, zonder_uuid: bool = False
) -> Kind | None:
    """Zelfde ouder, naam en geboortedatum = hetzelfde kind (ADR-029, punt 3)."""
    voornaam, achternaam = splits_naam(naam)
    q = select(Kind).where(Kind.ouder_id == ouder.id)
    if zonder_uuid:
        q = q.where(Kind.wp_uuid.is_(None))
    for kind in s.scalars(q):
        zelfde_naam = (kind.voornaam.lower(), kind.achternaam.lower()) == (
            voornaam.lower(),
            achternaam.lower(),
        )
        zelfde_datum = not geboortedatum or not kind.geboortedatum or kind.geboortedatum == geboortedatum
        if zelfde_naam and zelfde_datum:
            return kind
    return None


def _kind_zonder_uuid(s: Session, invoer: OrderKindIn, ouder: Ouder) -> Kind:
    kind = _zelfde_kind(s, ouder, invoer.naam, invoer.geboortedatum)
    if kind is None:
        voornaam, achternaam = splits_naam(invoer.naam)
        kind = Kind(voornaam=voornaam, achternaam=achternaam, ouder=ouder, test=ouder.test)
        s.add(kind)
    kind.geboortedatum = kind.geboortedatum or invoer.geboortedatum
    kind.club = invoer.club or kind.club
    kind.team = invoer.team or kind.team
    s.flush()
    return kind


def _order_kind(s: Session, invoer: OrderKindIn, ouder: Ouder) -> Kind:
    if invoer.uuid:
        return _kind(s, KindIn(**invoer.model_dump()), ouder)
    return _kind_zonder_uuid(s, invoer, ouder)


def _gebeurtenis(s: Session, abonnement: Abonnement, moment: datetime, soort: str, **velden) -> None:
    s.add(
        AbonnementGebeurtenis(
            abonnement_id=abonnement.id, moment=moment, soort=soort, door="systeem", **velden
        )
    )


def _betalingen(s: Session, abonnement: Abonnement, betalingen: list[BetalingIn]) -> None:
    for invoer in betalingen:
        betaling = s.scalar(
            select(Betaling).where(
                Betaling.test == abonnement.test, Betaling.woo_order_id == invoer.woo_order_id
            )
        )
        vorige = betaling.status if betaling else None
        if betaling is None:
            betaling = Betaling(woo_order_id=invoer.woo_order_id, test=abonnement.test)
            s.add(betaling)
        betaling.abonnement_id = abonnement.id
        betaling.soort = invoer.soort
        betaling.bedrag_cent = invoer.bedrag_cent
        betaling.korting_cent = invoer.korting_cent
        betaling.status = invoer.status
        betaling.besteld_op = _utc(invoer.besteld_op)
        betaling.betaald_op = _utc(invoer.betaald_op) if invoer.betaald_op else None
        if invoer.soort == "verlenging" and vorige != invoer.status:
            if invoer.status in ("processing", "completed") and vorige not in ("processing", "completed"):
                _gebeurtenis(s, abonnement, betaling.betaald_op or betaling.besteld_op, "verlengd")
            elif invoer.status == "failed":
                _gebeurtenis(s, abonnement, betaling.besteld_op, "mislukt")


def verwerk(s: Session, invoer: AbonnementIn, test: bool = False) -> str:
    """Eén momentopname verwerken. Geeft 'nieuw', 'bijgewerkt' of 'overgeslagen'.

    `test`: van test.grovia.nl (GRO-144); alles wat zo binnenkomt, krijgt de testvlag.
    """
    if s.get(Academie, invoer.academie_code) is None:
        raise ValueError(f"academie {invoer.academie_code} bestaat niet")
    gewijzigd = _utc(invoer.gewijzigd_op)
    abonnement = s.scalar(
        select(Abonnement).where(
            Abonnement.test == test, Abonnement.woo_abonnement_id == invoer.woo_abonnement_id
        )
    )
    if abonnement and abonnement.woo_gewijzigd_op and gewijzigd < abonnement.woo_gewijzigd_op:
        return "overgeslagen"

    ouder = _ouder(s, invoer.ouder, test)
    kind = _order_kind(s, invoer.kind, ouder)
    nieuw = abonnement is None
    vorige_status = None if nieuw else abonnement.status
    if nieuw:
        abonnement = Abonnement(woo_abonnement_id=invoer.woo_abonnement_id, test=test)
        s.add(abonnement)
    abonnement.kind_id = kind.id
    abonnement.ouder_id = ouder.id
    abonnement.academie_code = invoer.academie_code
    abonnement.soort = invoer.soort
    abonnement.vorm = invoer.vorm
    abonnement.status = invoer.status
    abonnement.start_op = invoer.start_op
    abonnement.volgende_betaling_op = invoer.volgende_betaling_op
    abonnement.eind_op = invoer.eind_op
    abonnement.woo_gewijzigd_op = gewijzigd
    abonnement.bijgewerkt_op = _utc(datetime.now(UTC))
    s.flush()

    soort = soort_bij_statuswissel(vorige_status, invoer.status)
    if soort:
        # Een nieuw abonnement: "gestart" op de startdatum, niet op het moment dat de beheerapp het hoort.
        moment = (
            min(gewijzigd, datetime.combine(invoer.start_op, datetime.min.time())) if nieuw else gewijzigd
        )
        _gebeurtenis(s, abonnement, moment, soort, van_status=vorige_status, naar_status=invoer.status)
    _betalingen(s, abonnement, invoer.betalingen)

    # Pauzes die al naar dit abonnement verwezen (GRO-112), koppelen.
    for pauze in s.scalars(
        select(Pauze).where(
            Pauze.test == test,
            Pauze.woo_abonnement_id == invoer.woo_abonnement_id,
            Pauze.abonnement_id.is_(None),
        )
    ):
        pauze.abonnement_id = abonnement.id
    return "nieuw" if nieuw else "bijgewerkt"


def verwerk_order(s: Session, invoer: OrderIn, test: bool = False) -> str:
    """Eén losse order verwerken. Geeft 'nieuw', 'bijgewerkt' of 'overgeslagen'."""
    gewijzigd = _utc(invoer.gewijzigd_op)
    hier = select(Inschrijving).where(Inschrijving.test == test)
    bestaand = list(s.scalars(hier.where(Inschrijving.woo_order_id == invoer.woo_order_id)))
    if any(r.woo_gewijzigd_op and gewijzigd < r.woo_gewijzigd_op for r in bestaand):
        return "overgeslagen"
    for regel in invoer.regels:
        if regel.academie_code and s.get(Academie, regel.academie_code) is None:
            raise ValueError(f"academie {regel.academie_code} bestaat niet")

    ouder = _ouder(s, invoer.ouder, test)
    per_regel = {r.woo_regel_id: r for r in bestaand}
    for regel in invoer.regels:
        rij = per_regel.pop(regel.woo_regel_id, None) or s.scalar(
            hier.where(Inschrijving.woo_regel_id == regel.woo_regel_id)
        )
        # Eerst het kind: zoeken flusht de sessie, en een halve rij mag dan nog niet in de sessie staan.
        kind_id = _order_kind(s, regel.kind, ouder).id if regel.kind else None
        if rij is None:
            rij = Inschrijving(woo_regel_id=regel.woo_regel_id, test=test)
            s.add(rij)
        rij.woo_order_id = invoer.woo_order_id
        rij.ouder_id = ouder.id
        rij.kind_id = kind_id
        rij.academie_code = regel.academie_code
        rij.product = regel.product
        rij.inschrijving = regel.inschrijving
        rij.soort = regel.soort
        rij.bedrag_cent = regel.bedrag_cent
        rij.status = invoer.status
        rij.besteld_op = _utc(invoer.besteld_op)
        rij.betaald_op = _utc(invoer.betaald_op) if invoer.betaald_op else None
        rij.woo_gewijzigd_op = gewijzigd
    for weg in per_regel.values():  # regel uit de order gehaald
        s.delete(weg)
    return "bijgewerkt" if bestaand else "nieuw"


def _verwerk_portie(s: Session, items: list, verwerker, sleutel: str, test: bool) -> dict:
    telling = {"nieuw": 0, "bijgewerkt": 0, "overgeslagen": 0}
    fouten = []
    for item in items:
        id_ = getattr(item, sleutel)
        try:
            telling[verwerker(s, item, test)] += 1
            s.commit()
        except ValueError as fout:
            s.rollback()
            fouten.append({sleutel: id_, "fout": str(fout)})
        except Exception as fout:  # noqa: BLE001 — per item melden, de rest gaat door
            # Geen foutmelding van de database teruggeven: daar kunnen persoonsgegevens in staan.
            s.rollback()
            log.warning("%s %s niet verwerkt: %s", sleutel, id_, type(fout).__name__)
            fouten.append({sleutel: id_, "fout": "verwerken mislukt"})
    return {**telling, "fouten": fouten}


def maak_wordpress_abonnementen_router() -> APIRouter:
    router = APIRouter(prefix="/intern/wordpress", tags=["intern"])

    @router.post("/abonnementen")
    def ontvang(
        invoer: PortieIn, s: Session = Depends(haal_sessie), test: bool = Depends(wordpress_is_test)
    ) -> dict:
        return _verwerk_portie(s, invoer.abonnementen, verwerk, "woo_abonnement_id", test)

    @router.post("/orders")
    def ontvang_orders(
        invoer: OrderPortieIn, s: Session = Depends(haal_sessie), test: bool = Depends(wordpress_is_test)
    ) -> dict:
        return _verwerk_portie(s, invoer.orders, verwerk_order, "woo_order_id", test)

    return router
