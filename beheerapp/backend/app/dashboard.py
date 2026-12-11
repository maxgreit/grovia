"""
Dashboard met "Aandacht nodig" (GRO-119).

Tegels (actief, ontvangen in de gekozen maand, gepauzeerd, opgezegd), het aantal actieve abonnementen per
maand over het afgelopen jaar, en een lijst met wat aandacht nodig heeft. Alles komt uit de tabellen die de
koppeling met WooCommerce vult (GRO-117) en uit de pauzes (GRO-112) en lesvrije periodes (GRO-122).

De statussen zijn die van WooCommerce Subscriptions, zodat de tellingen naast die in WooCommerce te leggen
zijn. Let op: on-hold betekent daar "wacht op betaling", niet gepauzeerd (ADR-032). Gepauzeerd is een
goedgekeurde pauze die vandaag loopt.
"""

from datetime import date, datetime, time, timedelta
from typing import Annotated

from fastapi import APIRouter, Depends, HTTPException, Query, status
from sqlalchemy import func, or_, select
from sqlalchemy.orm import Session

from . import academies
from .beveiliging import huidige_gebruiker
from .database import haal_sessie
from .modellen import (
    Abonnement,
    AbonnementGebeurtenis,
    Betaling,
    Gebruiker,
    Inschrijving,
    Kind,
    LesvrijePeriode,
    Pauze,
)

# Orderstatussen waarbij het geld binnen is.
BETAALD = ("processing", "completed")
# Een pauze die binnen zoveel dagen afloopt, staat bij Aandacht nodig.
PAUZE_LOOPT_AF_DAGEN = 14
# Een lesvrije periode die binnen zoveel dagen begint, staat bij Aandacht nodig.
VAKANTIE_DAGEN = 30
MAANDEN_IN_GRAFIEK = 12
MAX_PER_SOORT = 50
# Statussen waarin een abonnement nog loopt (pending-cancel loopt tot het einde van de termijn).
LOPEND = ("active", "pending-cancel")


def _eerste_van(d: date) -> date:
    return d.replace(day=1)


def _volgende_maand(d: date) -> date:
    return (d.replace(day=28) + timedelta(days=4)).replace(day=1)


def _vorige_maand(d: date) -> date:
    return (d.replace(day=1) - timedelta(days=1)).replace(day=1)


def _naam(k: Kind) -> str:
    return f"{k.voornaam} {k.achternaam}".strip()


def _ontvangen(s: Session, van: date, tot: date, academie: str | None, test: bool = False) -> dict:
    """Wat in [van, tot) betaald is: abonnementen (start en verlenging) en losse orders."""
    begin, eind = datetime.combine(van, time.min), datetime.combine(tot, time.min)
    q_abo = (
        select(func.coalesce(func.sum(Betaling.bedrag_cent), 0))
        .join(Abonnement, Betaling.abonnement_id == Abonnement.id)
        .where(
            Abonnement.test == test,
            Betaling.status.in_(BETAALD),
            Betaling.betaald_op >= begin,
            Betaling.betaald_op < eind,
        )
    )
    q_los = select(func.coalesce(func.sum(Inschrijving.bedrag_cent), 0)).where(
        Inschrijving.test == test,
        Inschrijving.status.in_(BETAALD), Inschrijving.betaald_op >= begin, Inschrijving.betaald_op < eind
    )
    if academie:
        q_abo = q_abo.where(Abonnement.academie_code == academie)
        q_los = q_los.where(Inschrijving.academie_code == academie)
    abonnementen = s.scalar(q_abo) or 0
    los = s.scalar(q_los) or 0
    return {"totaal_cent": abonnementen + los, "abonnementen_cent": abonnementen, "los_cent": los}


def _einden(s: Session, abonnementen: list[Abonnement]) -> dict[int, date | None]:
    """Per abonnement de laatste dag dat het liep, of None als het nog loopt.

    WooCommerce zet bij annuleren meestal een einddatum; ontbreekt die, dan geldt het moment van de laatste
    gebeurtenis geannuleerd of verlopen, en anders de laatste wijziging.
    """
    gestopt = {a.id for a in abonnementen if a.status in ("cancelled", "expired") and a.eind_op is None}
    momenten: dict[int, datetime] = {}
    if gestopt:
        momenten = dict(
            s.execute(
                select(AbonnementGebeurtenis.abonnement_id, func.max(AbonnementGebeurtenis.moment))
                .where(
                    AbonnementGebeurtenis.abonnement_id.in_(gestopt),
                    AbonnementGebeurtenis.soort.in_(("geannuleerd", "verlopen")),
                )
                .group_by(AbonnementGebeurtenis.abonnement_id)
            ).all()
        )
    einden: dict[int, date | None] = {}
    for a in abonnementen:
        if a.eind_op is not None:
            einden[a.id] = a.eind_op
        elif a.id in gestopt:
            einden[a.id] = (momenten.get(a.id) or a.bijgewerkt_op).date()
        else:
            einden[a.id] = None
    return einden


def _per_maand(s: Session, laatste: date, academie: str | None, test: bool = False) -> list[dict]:
    """Per maand het aantal abonnementen dat aan het eind van de maand liep, plus nieuw en gestopt."""
    q = select(Abonnement).where(Abonnement.test == test, Abonnement.status != "pending")
    if academie:
        q = q.where(Abonnement.academie_code == academie)
    abonnementen = list(s.scalars(q))
    einden = _einden(s, abonnementen)
    maanden = [laatste]
    while len(maanden) < MAANDEN_IN_GRAFIEK:
        maanden.insert(0, _vorige_maand(maanden[0]))
    reeks = []
    for m in maanden:
        eind = _volgende_maand(m) - timedelta(days=1)
        actief = nieuw = gestopt = 0
        for a in abonnementen:
            stop = einden[a.id]
            if a.start_op <= eind and (stop is None or stop > eind):
                actief += 1
            if m <= a.start_op <= eind:
                nieuw += 1
            if stop is not None and m <= stop <= eind:
                gestopt += 1
        reeks.append({"maand": m.isoformat()[:7], "actief": actief, "nieuw": nieuw, "gestopt": gestopt})
    return reeks


def _gepauzeerd_vandaag(s: Session, vandaag: date, test: bool = False) -> list[Pauze]:
    return list(
        s.scalars(
            select(Pauze).where(
                Pauze.test == test, Pauze.status == "goedgekeurd", Pauze.van <= vandaag, Pauze.tot >= vandaag
            )
        )
    )


def _abonnement_bij_pauze(s: Session, pauzes: list[Pauze], test: bool = False) -> dict[int, Abonnement]:
    """Per pauze het abonnement: via de koppeling, anders via het WooCommerce-nummer."""
    ids = {p.abonnement_id for p in pauzes if p.abonnement_id}
    woo = {p.woo_abonnement_id for p in pauzes if not p.abonnement_id}
    gevonden: list[Abonnement] = []
    if ids or woo:
        gevonden = list(
            s.scalars(
                select(Abonnement).where(
                    Abonnement.test == test,
                    or_(Abonnement.id.in_(ids), Abonnement.woo_abonnement_id.in_(woo)),
                )
            )
        )
    op_id = {a.id: a for a in gevonden}
    op_woo = {a.woo_abonnement_id: a for a in gevonden}
    return {
        p.id: a
        for p in pauzes
        if (a := op_id.get(p.abonnement_id) if p.abonnement_id else op_woo.get(p.woo_abonnement_id))
    }


def _item(soort: str, a: Abonnement, tekst: str, toelichting: str) -> dict:
    return {
        "soort": soort,
        "abonnement_id": a.id,
        "woo_abonnement_id": a.woo_abonnement_id,
        "academie_code": a.academie_code,
        "tekst": tekst,
        "toelichting": toelichting,
    }


def _aandacht(s: Session, vandaag: date, academie: str | None, test: bool = False) -> dict:
    """Wat opgepakt moet worden, per soort; elk item over een abonnement linkt naar dat abonnement."""

    def _filter(q):
        q = q.where(Abonnement.test == test)
        return q.where(Abonnement.academie_code == academie) if academie else q

    # Mislukte incasso: het abonnement wacht op betaling, of de laatste betaling is mislukt.
    laatste_betaling = (
        select(Betaling.abonnement_id, func.max(Betaling.besteld_op).label("op"))
        .group_by(Betaling.abonnement_id)
        .subquery()
    )
    mislukt_ids = set(
        s.scalars(
            select(Betaling.abonnement_id)
            .join(
                laatste_betaling,
                (Betaling.abonnement_id == laatste_betaling.c.abonnement_id)
                & (Betaling.besteld_op == laatste_betaling.c.op),
            )
            .where(Betaling.status == "failed")
        )
    )
    incasso = list(
        s.scalars(
            _filter(
                select(Abonnement)
                .join(Kind, Abonnement.kind_id == Kind.id)
                .where(
                    or_(
                        Abonnement.status == "on-hold",
                        Abonnement.id.in_(mislukt_ids) & Abonnement.status.in_(LOPEND),
                    )
                )
                .order_by(Kind.voornaam, Kind.achternaam, Abonnement.id)
            ).limit(MAX_PER_SOORT)
        )
    )
    items = [
        _item(
            "incasso",
            a,
            f"Incasso mislukt: {_naam(a.kind)}",
            "Wacht op betaling" if a.status == "on-hold" else "Laatste incasso mislukt",
        )
        for a in incasso
    ]

    # Pauzes die binnenkort aflopen: het kind komt dan weer en de incasso loopt weer.
    grens = vandaag + timedelta(days=PAUZE_LOOPT_AF_DAGEN)
    aflopend = list(
        s.scalars(
            select(Pauze)
            .where(
                Pauze.test == test,
                Pauze.status == "goedgekeurd",
                Pauze.van <= vandaag,
                Pauze.tot >= vandaag,
                Pauze.tot <= grens,
            )
            .order_by(Pauze.tot, Pauze.id)
        )
    )
    bij_pauze = _abonnement_bij_pauze(s, aflopend, test)
    for p in aflopend:
        a = bij_pauze.get(p.id)
        if a is None or (academie and a.academie_code != academie):
            continue
        items.append(_item("pauze", a, f"Pauze loopt af: {_naam(a.kind)}", f"Tot en met {p.tot.isoformat()}"))

    # Actief zonder volgende incasso: dan betaalt niemand meer, terwijl het kind wel traint.
    zonder = list(
        s.scalars(
            _filter(
                select(Abonnement)
                .join(Kind, Abonnement.kind_id == Kind.id)
                .where(
                    Abonnement.status == "active",
                    or_(Abonnement.volgende_betaling_op.is_(None), Abonnement.volgende_betaling_op < vandaag),
                )
                .order_by(Kind.voornaam, Kind.achternaam, Abonnement.id)
            ).limit(MAX_PER_SOORT)
        )
    )
    for a in zonder:
        items.append(
            _item(
                "geen_incasso",
                a,
                f"Geen volgende incasso: {_naam(a.kind)}",
                "Geen datum in WooCommerce"
                if a.volgende_betaling_op is None
                else f"Datum verstreken: {a.volgende_betaling_op.isoformat()}",
            )
        )

    # Komende of lopende vakantie (lesvrije periode).
    vakanties = list(
        s.scalars(
            select(LesvrijePeriode)
            .where(
                LesvrijePeriode.tot >= vandaag,
                LesvrijePeriode.van <= vandaag + timedelta(days=VAKANTIE_DAGEN),
                *(
                    [or_(LesvrijePeriode.academie_code.is_(None), LesvrijePeriode.academie_code == academie)]
                    if academie
                    else []
                ),
            )
            .order_by(LesvrijePeriode.van, LesvrijePeriode.id)
        )
    )
    vakantie = [
        {
            "omschrijving": v.omschrijving,
            "van": v.van.isoformat(),
            "tot": v.tot.isoformat(),
            "academie_code": v.academie_code,
            "loopt": v.van <= vandaag,
        }
        for v in vakanties
    ]
    # Pauzeaanvragen van ouders die nog een besluit nodig hebben (GRO-112).
    q_aanvragen = select(func.count(Pauze.id)).where(Pauze.test == test, Pauze.status == "aangevraagd")
    if academie:
        q_aanvragen = q_aanvragen.where(Pauze.academie_code == academie)
    return {
        "items": items,
        "vakanties": vakantie,
        "pauzeaanvragen": s.scalar(q_aanvragen) or 0,
    }


def _dashboard(s: Session, vandaag: date, maand: date, academie: str | None, test: bool = False) -> dict:
    """`test`: alleen gegevens van test.grovia.nl in plaats van alleen echte (GRO-144)."""

    def _telling(*voorwaarden) -> int:
        q = select(func.count(Abonnement.id)).where(Abonnement.test == test, *voorwaarden)
        if academie:
            q = q.where(Abonnement.academie_code == academie)
        return s.scalar(q) or 0

    per_status = dict(
        s.execute(
            select(Abonnement.academie_code, func.count(Abonnement.id))
            .where(Abonnement.test == test, Abonnement.status == "active")
            .group_by(Abonnement.academie_code)
        ).all()
    )
    pauzes = _gepauzeerd_vandaag(s, vandaag, test)
    bij_pauze = _abonnement_bij_pauze(s, pauzes, test)
    gepauzeerd = {
        a.id
        for p in pauzes
        if (a := bij_pauze.get(p.id)) and a.status in LOPEND and (not academie or a.academie_code == academie)
    }
    begin = datetime.combine(maand, time.min)
    eind = datetime.combine(_volgende_maand(maand), time.min)
    opgezegd_in_maand = s.scalar(
        select(func.count(AbonnementGebeurtenis.id))
        .join(Abonnement, AbonnementGebeurtenis.abonnement_id == Abonnement.id)
        .where(
            Abonnement.test == test,
            AbonnementGebeurtenis.soort == "opgezegd",
            AbonnementGebeurtenis.moment >= begin,
            AbonnementGebeurtenis.moment < eind,
            *([Abonnement.academie_code == academie] if academie else []),
        )
    )
    return {
        "vandaag": vandaag.isoformat(),
        "maand": maand.isoformat()[:7],
        "tegels": {
            "actief": _telling(Abonnement.status == "active"),
            "actief_per_academie": per_status if not academie else {academie: per_status.get(academie, 0)},
            "wacht_op_betaling": _telling(Abonnement.status == "on-hold"),
            "gepauzeerd": len(gepauzeerd),
            "loopt_af": _telling(Abonnement.status == "pending-cancel"),
            "beeindigd": _telling(Abonnement.status == "cancelled"),
            "opgezegd_in_maand": opgezegd_in_maand or 0,
            "ontvangen": _ontvangen(s, maand, _volgende_maand(maand), academie, test),
        },
        "per_maand": _per_maand(s, maand, academie, test),
        "aandacht": _aandacht(s, vandaag, academie, test),
    }


def maak_dashboard_router() -> APIRouter:
    router = APIRouter(tags=["dashboard"])

    @router.get("/dashboard")
    def dashboard(
        maand: Annotated[str | None, Query(pattern=r"^\d{4}-\d{2}$")] = None,
        academie: Annotated[str | None, Query(max_length=10)] = None,
        test: bool = False,
        s: Session = Depends(haal_sessie),
        _gebruiker: Gebruiker = Depends(huidige_gebruiker),
    ) -> dict:
        vandaag = academies.vandaag()
        try:
            gekozen = date.fromisoformat(f"{maand}-01") if maand else _eerste_van(vandaag)
        except ValueError as fout:
            raise HTTPException(status.HTTP_422_UNPROCESSABLE_ENTITY, "onbekende maand") from fout
        return _dashboard(s, vandaag, gekozen, academie or None, test)

    return router
