"""
Lessen en tarieven voor WordPress (GRO-132).

De plugin `grovia-abonnementen` haalt dit op en bewaart een kopie in de opties `grovia_abo_lessen`
en `grovia_abo_tarieven` (ADR-027); de incasso rekent met die kopie, zodat hij niet afhangt van de
bereikbaarheid van de beheerapp (spike GRO-104). Alleen met de eigen WordPress-sleutel.
"""
from datetime import UTC, datetime, timedelta

from fastapi import APIRouter, Depends
from sqlalchemy import select
from sqlalchemy.orm import Session

from . import academies
from .beveiliging import wordpress_is_test
from .database import haal_sessie
from .lessen import werk_lessen_bij
from .modellen import TARIEFSOORTEN, Academie, Les, Tarief
from .pauzes import voor_wordpress


def maak_wordpress_router() -> APIRouter:
    router = APIRouter(prefix="/intern", tags=["intern"])

    @router.get("/wordpress")
    def wordpress(s: Session = Depends(haal_sessie), test: bool = Depends(wordpress_is_test)) -> dict:
        vandaag = academies.vandaag()
        alle = list(s.scalars(select(Academie).order_by(Academie.code)))
        for academie in alle:  # eerst bijwerken: de kalender schuift elke dag op
            werk_lessen_bij(s, academie, vandaag)
        s.commit()

        # Vanaf de 1e van de lopende maand: de verlenging en Mijn account tellen de hele maand.
        vanaf = vandaag.replace(day=1)
        lessen: dict[str, list[str]] = {}
        for les in s.scalars(
            select(Les).where(Les.datum >= vanaf, Les.status != "uitgevallen").order_by(Les.datum)
        ):
            lessen.setdefault(les.academie_code, []).append(les.datum.isoformat())

        # Uitgevallen lessen van ruim een jaar terug, met reden: de plugin verrekent wat al betaald was,
        # ook als de korting maanden doorschuift (pauze, zomerstop).
        uitgevallen: dict[str, dict[str, str]] = {}
        for les in s.scalars(
            select(Les).where(Les.datum >= vandaag - timedelta(days=400), Les.status == "uitgevallen")
            .order_by(Les.datum)
        ):
            reden = les.reden_uitval or "uitgevallen"
            uitgevallen.setdefault(les.academie_code, {})[les.datum.isoformat()] = reden

        tarieven: dict[str, dict[str, int]] = {}
        jaartarieven: dict[str, dict[str, int]] = {}
        for academie in alle:
            for soort in TARIEFSOORTEN:
                for vorm, doel in (("maand", tarieven), ("jaar", jaartarieven)):
                    tarief = Tarief.geldig_op(s, academie.code, soort, vandaag, vorm=vorm)
                    if tarief is not None:
                        doel.setdefault(academie.code, {})[soort] = tarief.bedrag_cent

        return {
            "gemaakt_op": datetime.now(UTC).isoformat(timespec="seconds"),
            "lessen": lessen,
            "tarieven": tarieven,
            "jaartarieven": jaartarieven,
            "uitgevallen": uitgevallen,
            "pauzes": voor_wordpress(s, vandaag, test),  # GRO-112; alleen die van deze site (GRO-144)
        }

    return router
