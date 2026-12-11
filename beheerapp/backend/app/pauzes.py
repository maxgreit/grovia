"""
Pauzeaanvragen (GRO-112).

De ouder vraagt in Mijn account (WordPress) een pauze aan: een begindatum (een training) en een
aantal weken, hoogstens 13. WordPress meldt de aanvraag hier aan (`POST /api/intern/wordpress/pauze`,
WordPress-sleutel) en mailt Grovia. Grovia keurt goed (eventueel met een andere periode) of wijst af in
het scherm Pauzes; WordPress haalt de besluiten op bij de synchronisatie (`GET /api/intern/wordpress`,
sleutel "pauzes"). Tijdens een goedgekeurde pauze tellen de trainingen voor dat abonnement niet mee
(plugin, pauze.php).
"""

from datetime import UTC, date, datetime, timedelta
from typing import Annotated, Literal

from fastapi import APIRouter, Depends, HTTPException, status
from pydantic import BaseModel, BeforeValidator, Field, StringConstraints
from sqlalchemy import select
from sqlalchemy.orm import Session

from . import academies
from .academies import _leeg_is_none
from .beveiliging import huidige_gebruiker, vereis_rol, wordpress_is_test
from .database import haal_sessie
from .modellen import Academie, Gebruiker, Pauze

Weken = Annotated[int, Field(ge=1, le=13)]
Reden = Annotated[Annotated[str, StringConstraints(max_length=500)] | None, BeforeValidator(_leeg_is_none)]
Toelichting = Annotated[
    Annotated[str, StringConstraints(max_length=1000)] | None, BeforeValidator(_leeg_is_none)
]


def pauze_tot(van: date, weken: int) -> date:
    """Laatste dag van een pauze van `weken` weken vanaf `van`."""
    return van + timedelta(days=7 * weken - 1)


class AanvraagIn(BaseModel):
    woo_abonnement_id: Annotated[int, Field(gt=0)]
    academie_code: str
    kind_naam: Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=200)]
    ouder_email: Annotated[
        str, StringConstraints(strip_whitespace=True, max_length=254, pattern=r"^[^@\s]+@[^@\s]+\.[^@\s]+$")
    ]
    reden: Literal["blessure", "omstandigheden", "anders"]
    toelichting: Toelichting = None
    van: date
    weken: Weken


class BesluitIn(BaseModel):
    besluit: Literal["goedgekeurd", "afgewezen"]
    van: date | None = None  # alleen bij goedkeuren: een andere periode
    weken: Weken | None = None
    toelichting: Reden = None


def _json(p: Pauze) -> dict:
    return {
        "id": p.id,
        "woo_abonnement_id": p.woo_abonnement_id,
        "academie_code": p.academie_code,
        "kind_naam": p.kind_naam,
        "ouder_email": p.ouder_email,
        "reden": p.reden,
        "toelichting": p.toelichting,
        "van": p.van.isoformat(),
        "weken": p.weken,
        "tot": p.tot.isoformat(),
        "status": p.status,
        "besluit_toelichting": p.besluit_toelichting,
        "aangevraagd_op": p.aangevraagd_op.isoformat() if p.aangevraagd_op else None,
        "besloten_op": p.besloten_op.isoformat() if p.besloten_op else None,
        "besloten_door": p.besloten_door,
    }


def _overlapt(
    s: Session, abonnement: int, van: date, tot: date, behalve: int | None = None, test: bool = False
) -> bool:
    """Overlapt deze periode met een open of goedgekeurde pauze van hetzelfde abonnement?"""
    q = select(Pauze).where(
        Pauze.test == test,
        Pauze.woo_abonnement_id == abonnement,
        Pauze.status.in_(("aangevraagd", "goedgekeurd")),
        Pauze.van <= tot,
        Pauze.tot >= van,
    )
    return any(p.id != behalve for p in s.scalars(q))


def voor_wordpress(s: Session, vandaag: date, test: bool = False) -> list[dict]:
    """Pauzes voor de kopie in WordPress: van ruim een jaar terug (verrekening) tot in de toekomst.

    Elke site krijgt alleen zijn eigen pauzes (GRO-144): test en live hebben dezelfde abonnementnummers.
    """
    q = (
        select(Pauze)
        .where(Pauze.test == test, Pauze.tot >= vandaag - timedelta(days=400))
        .order_by(Pauze.van)
    )
    return [
        {
            "id": p.id,
            "woo_abonnement_id": p.woo_abonnement_id,
            "van": p.van.isoformat(),
            "tot": p.tot.isoformat(),
            "status": p.status,
            "toelichting": p.besluit_toelichting,
        }
        for p in s.scalars(q)
    ]


def maak_wordpress_pauze_router() -> APIRouter:
    router = APIRouter(prefix="/intern/wordpress", tags=["intern"])

    @router.post("/pauze", status_code=status.HTTP_201_CREATED)
    def aanvraag(
        invoer: AanvraagIn, s: Session = Depends(haal_sessie), test: bool = Depends(wordpress_is_test)
    ) -> dict:
        if s.get(Academie, invoer.academie_code) is None:
            raise HTTPException(status.HTTP_404_NOT_FOUND, "academie bestaat niet")
        tot = pauze_tot(invoer.van, invoer.weken)
        if _overlapt(s, invoer.woo_abonnement_id, invoer.van, tot, test=test):
            raise HTTPException(status.HTTP_409_CONFLICT, "er loopt al een pauze of aanvraag in deze periode")
        pauze = Pauze(**invoer.model_dump(), tot=tot, status="aangevraagd", test=test)
        s.add(pauze)
        s.commit()
        return _json(pauze)

    return router


def maak_pauzes_router() -> APIRouter:
    router = APIRouter(prefix="/pauzes", tags=["pauzes"])

    @router.get("")
    def overzicht(
        test: bool = False,
        s: Session = Depends(haal_sessie),
        gebruiker: Gebruiker = Depends(huidige_gebruiker),
    ) -> dict:
        alle = list(
            s.scalars(
                select(Pauze)
                .where(Pauze.test == test)
                .order_by(Pauze.aangevraagd_op.desc(), Pauze.id.desc())
            )
        )
        return {
            "open": [_json(p) for p in alle if p.status == "aangevraagd"],
            "besloten": [_json(p) for p in alle if p.status != "aangevraagd"][:50],
            "rechten": {"beslissen": gebruiker.rol == "beheerder"},
        }

    @router.put("/{pauze_id}")
    def beslis(
        pauze_id: int,
        invoer: BesluitIn,
        s: Session = Depends(haal_sessie),
        gebruiker: Gebruiker = Depends(vereis_rol("beheerder")),
    ) -> dict:
        pauze = s.get(Pauze, pauze_id)
        if pauze is None:
            raise HTTPException(status.HTTP_404_NOT_FOUND, "aanvraag bestaat niet")
        if pauze.status != "aangevraagd":
            raise HTTPException(status.HTTP_409_CONFLICT, "over deze aanvraag is al beslist")
        if invoer.besluit == "goedgekeurd" and (invoer.van or invoer.weken):
            van, weken = invoer.van or pauze.van, invoer.weken or pauze.weken
            if invoer.van and invoer.van < academies.vandaag():
                raise HTTPException(status.HTTP_422_UNPROCESSABLE_ENTITY, "kies een begindatum vanaf vandaag")
            tot = pauze_tot(van, weken)
            if _overlapt(s, pauze.woo_abonnement_id, van, tot, behalve=pauze.id, test=pauze.test):
                raise HTTPException(status.HTTP_409_CONFLICT, "die periode overlapt met een andere pauze")
            pauze.van, pauze.weken, pauze.tot = van, weken, tot
        pauze.status = invoer.besluit
        pauze.besluit_toelichting = invoer.toelichting
        pauze.besloten_op = datetime.now(UTC).replace(tzinfo=None)
        pauze.besloten_door = gebruiker.email
        s.commit()
        return _json(pauze)

    return router
