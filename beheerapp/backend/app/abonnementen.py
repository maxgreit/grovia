"""
Abonnementen uit WooCommerce ontvangen (GRO-117, ontwerp 2026-12-10).

De plugin `grovia-abonnementen` stuurt bij elke wijziging, en 's nachts als controle, per abonnement een
momentopname: het abonnement, de ouder, het kind (met de uuid uit WordPress, ADR-029) en de start- en
verlengingsorders. `POST /api/intern/wordpress/abonnementen`, alleen met de WordPress-sleutel.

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
from sqlalchemy import select
from sqlalchemy.orm import Session

from .academies import _leeg_is_none
from .beveiliging import vereis_wordpress_sleutel
from .database import haal_sessie
from .modellen import (
    Abonnement,
    AbonnementGebeurtenis,
    Academie,
    Betaling,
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
    woo_klant_id: Annotated[int, Field(gt=0)]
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
    kind: KindIn
    betalingen: list[BetalingIn] = []


class PortieIn(BaseModel):
    abonnementen: Annotated[list[AbonnementIn], Field(max_length=MAX_PORTIE)]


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


def _ouder(s: Session, invoer: OuderIn) -> Ouder:
    ouder = s.scalar(select(Ouder).where(Ouder.woo_klant_id == invoer.woo_klant_id))
    if ouder is None:  # misschien al bekend zonder account (overgang vanuit de Sheet)
        ouder = s.scalar(
            select(Ouder).where(Ouder.woo_klant_id.is_(None), Ouder.email == invoer.email.lower())
        )
    if ouder is None:
        ouder = Ouder(voornaam="", achternaam="", email=invoer.email)
        s.add(ouder)
    ouder.woo_klant_id = invoer.woo_klant_id
    ouder.voornaam = invoer.voornaam
    ouder.achternaam = invoer.achternaam
    ouder.email = invoer.email
    ouder.telefoon = invoer.telefoon
    ouder.bijgewerkt_op = _utc(datetime.now(UTC))
    s.flush()
    return ouder


def _kind(s: Session, invoer: KindIn, ouder: Ouder) -> Kind:
    kind = s.scalar(select(Kind).where(Kind.wp_uuid == invoer.uuid))
    if kind is None:
        kind = Kind(wp_uuid=invoer.uuid, voornaam="", achternaam="", ouder=ouder)
        s.add(kind)
    kind.voornaam, kind.achternaam = splits_naam(invoer.naam)
    kind.ouder = ouder
    kind.geboortedatum = invoer.geboortedatum
    kind.club = invoer.club
    kind.team = invoer.team
    kind.bijgewerkt_op = _utc(datetime.now(UTC))
    s.flush()
    return kind


def _gebeurtenis(s: Session, abonnement: Abonnement, moment: datetime, soort: str, **velden) -> None:
    s.add(
        AbonnementGebeurtenis(
            abonnement_id=abonnement.id, moment=moment, soort=soort, door="systeem", **velden
        )
    )


def _betalingen(s: Session, abonnement: Abonnement, betalingen: list[BetalingIn]) -> None:
    for invoer in betalingen:
        betaling = s.scalar(select(Betaling).where(Betaling.woo_order_id == invoer.woo_order_id))
        vorige = betaling.status if betaling else None
        if betaling is None:
            betaling = Betaling(woo_order_id=invoer.woo_order_id)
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


def verwerk(s: Session, invoer: AbonnementIn) -> str:
    """Eén momentopname verwerken. Geeft 'nieuw', 'bijgewerkt' of 'overgeslagen'."""
    if s.get(Academie, invoer.academie_code) is None:
        raise ValueError(f"academie {invoer.academie_code} bestaat niet")
    gewijzigd = _utc(invoer.gewijzigd_op)
    abonnement = s.scalar(select(Abonnement).where(Abonnement.woo_abonnement_id == invoer.woo_abonnement_id))
    if abonnement and abonnement.woo_gewijzigd_op and gewijzigd < abonnement.woo_gewijzigd_op:
        return "overgeslagen"

    ouder = _ouder(s, invoer.ouder)
    kind = _kind(s, invoer.kind, ouder)
    nieuw = abonnement is None
    vorige_status = None if nieuw else abonnement.status
    if nieuw:
        abonnement = Abonnement(woo_abonnement_id=invoer.woo_abonnement_id)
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
        _gebeurtenis(s, abonnement, gewijzigd, soort, van_status=vorige_status, naar_status=invoer.status)
    _betalingen(s, abonnement, invoer.betalingen)

    # Pauzes die al naar dit abonnement verwezen (GRO-112), koppelen.
    for pauze in s.scalars(
        select(Pauze).where(
            Pauze.woo_abonnement_id == invoer.woo_abonnement_id, Pauze.abonnement_id.is_(None)
        )
    ):
        pauze.abonnement_id = abonnement.id
    return "nieuw" if nieuw else "bijgewerkt"


def maak_wordpress_abonnementen_router() -> APIRouter:
    router = APIRouter(prefix="/intern/wordpress", tags=["intern"])

    @router.post("/abonnementen", dependencies=[Depends(vereis_wordpress_sleutel)])
    def ontvang(invoer: PortieIn, s: Session = Depends(haal_sessie)) -> dict:
        telling = {"nieuw": 0, "bijgewerkt": 0, "overgeslagen": 0}
        fouten = []
        for abonnement in invoer.abonnementen:
            try:
                telling[verwerk(s, abonnement)] += 1
                s.commit()
            except ValueError as fout:
                s.rollback()
                fouten.append({"woo_abonnement_id": abonnement.woo_abonnement_id, "fout": str(fout)})
            except Exception as fout:  # noqa: BLE001 — per abonnement melden, de rest gaat door
                # Geen foutmelding van de database teruggeven: daar kunnen persoonsgegevens in staan.
                s.rollback()
                log.warning(
                    "abonnement %s niet verwerkt: %s", abonnement.woo_abonnement_id, type(fout).__name__
                )
                fouten.append(
                    {"woo_abonnement_id": abonnement.woo_abonnement_id, "fout": "verwerken mislukt"}
                )
        return {**telling, "fouten": fouten}

    return router
