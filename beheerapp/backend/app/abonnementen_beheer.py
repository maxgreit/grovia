"""
Scherm Abonnementen en deelnemers (GRO-120).

Lijst met zoeken en filters op academie en status, een detail met tijdlijn (gebeurtenissen, betalingen met
korting bij uitval, pauzes), en pauzeren en hervatten vanuit beheer. De gegevens komen uit WooCommerce via de
koppeling (GRO-117).

Pauzeren gaat zoals bij een aanvraag van de ouder (GRO-112, ADR-032): een goedgekeurde pauze in de
tabel `pauze`. Het abonnement blijft actief in WooCommerce; WordPress haalt de pauze op bij de synchronisatie
en rekent de trainingen in die periode niet. Hervatten kort een lopende pauze in tot gisteren, of trekt een
pauze die nog moet beginnen in. Zo hoeft de beheerapp niet naar WooCommerce te schrijven (geen WAF,
één bron voor pauzes).
"""

from datetime import UTC, date, datetime, timedelta
from typing import Annotated, Literal

from fastapi import APIRouter, Depends, HTTPException, Query, status
from pydantic import BaseModel
from sqlalchemy import func, or_, select
from sqlalchemy.orm import Session

from . import academies
from .beveiliging import huidige_gebruiker, vereis_rol
from .database import haal_sessie
from .modellen import (
    ABONNEMENTSTATUSSEN,
    Abonnement,
    AbonnementGebeurtenis,
    Betaling,
    Gebruiker,
    Inschrijving,
    Kind,
    Ouder,
    Pauze,
)
from .pauzes import Toelichting, Weken, _overlapt, pauze_tot

# Wat een gebeurtenis in de tijdlijn heet.
GEBEURTENIS_TEKST = {
    "aangemaakt": "Aangemaakt",
    "gestart": "Gestart",
    "wacht_op_betaling": "Wacht op betaling",
    "hervat": "Weer actief",
    "opgezegd": "Opgezegd",
    "opzegging_ingetrokken": "Opzegging ingetrokken",
    "geannuleerd": "Geannuleerd",
    "verlopen": "Afgelopen",
    "verlengd": "Verlengd",
    "mislukt": "Incasso mislukt",
    "gepauzeerd": "Gepauzeerd",
}
# Statussen waarin pauzeren zin heeft.
PAUZEERBAAR = ("active", "pending-cancel")
MAX_RIJEN = 500


class PauzeIn(BaseModel):
    van: date
    weken: Weken
    reden: Literal["blessure", "omstandigheden", "anders"]
    toelichting: Toelichting = None


def _naam(voornaam: str, achternaam: str) -> str:
    return f"{voornaam} {achternaam}".strip()


def lopende_pauze(pauzes: list[Pauze], op: date) -> Pauze | None:
    """De goedgekeurde pauze die op deze dag loopt, of None."""
    return next((p for p in pauzes if p.status == "goedgekeurd" and p.van <= op <= p.tot), None)


def _pauzes_van(s: Session, a: Abonnement) -> list[Pauze]:
    return list(
        s.scalars(
            select(Pauze)
            .where(
                Pauze.test == a.test,
                or_(Pauze.abonnement_id == a.id, Pauze.woo_abonnement_id == a.woo_abonnement_id),
            )
            .order_by(Pauze.van)
        )
    )


def _laatste_betalingen(s: Session, ids: list[int]) -> dict[int, Betaling]:
    """Per abonnement de laatst bestelde betaling."""
    laatste: dict[int, Betaling] = {}
    if not ids:
        return laatste
    for b in s.scalars(select(Betaling).where(Betaling.abonnement_id.in_(ids)).order_by(Betaling.besteld_op)):
        laatste[b.abonnement_id] = b
    return laatste


def _lijst(
    s: Session, academie: str | None, status_: str | None, q: str | None, vandaag: date, test: bool = False
) -> dict:
    voorwaarden = [Abonnement.test == test]  # GRO-144: echt of test, nooit door elkaar
    if academie:
        voorwaarden.append(Abonnement.academie_code == academie)
    if q:
        zoek = f"%{q.strip().lower()}%"
        zoekvelden = [
            func.lower(Kind.voornaam + " " + Kind.achternaam).like(zoek),
            func.lower(Ouder.voornaam + " " + Ouder.achternaam).like(zoek),
            func.lower(Ouder.email).like(zoek),
        ]
        if q.strip().lstrip("#").isdigit():
            zoekvelden.append(Abonnement.woo_abonnement_id == int(q.strip().lstrip("#")))
        voorwaarden.append(or_(*zoekvelden))

    def _met_koppelingen(q_):
        return (
            q_.join(Kind, Abonnement.kind_id == Kind.id)
            .join(Ouder, Abonnement.ouder_id == Ouder.id)
            .where(*voorwaarden)
        )

    tellers = dict.fromkeys(("alle", *ABONNEMENTSTATUSSEN), 0)
    for st, n in s.execute(
        _met_koppelingen(select(Abonnement.status, func.count(Abonnement.id))).group_by(Abonnement.status)
    ):
        tellers[st] = n
    tellers["alle"] = sum(v for k, v in tellers.items() if k != "alle")

    basis = _met_koppelingen(select(Abonnement))
    if status_:
        basis = basis.where(Abonnement.status == status_)
    rijen = list(s.scalars(basis.order_by(Kind.voornaam, Kind.achternaam, Abonnement.id).limit(MAX_RIJEN)))
    ids = [a.id for a in rijen]
    laatste = _laatste_betalingen(s, ids)
    per_ouder = (
        dict(
            s.execute(
                select(Abonnement.ouder_id, func.count())
                .where(Abonnement.ouder_id.in_({a.ouder_id for a in rijen}))
                .group_by(Abonnement.ouder_id)
            ).all()
        )
        if rijen
        else {}
    )
    pauzes = {}
    if rijen:
        for p in s.scalars(
            select(Pauze).where(
                Pauze.test == test,
                Pauze.status == "goedgekeurd",
                Pauze.van <= vandaag,
                Pauze.tot >= vandaag,
                or_(
                    Pauze.abonnement_id.in_(ids),
                    Pauze.woo_abonnement_id.in_([a.woo_abonnement_id for a in rijen]),
                ),
            )
        ):
            pauzes[p.abonnement_id or p.woo_abonnement_id] = p
    return {
        "tellers": tellers,
        "afgekapt": len(rijen) == MAX_RIJEN,
        "abonnementen": [
            {
                "id": a.id,
                "woo_abonnement_id": a.woo_abonnement_id,
                "kind": _naam(a.kind.voornaam, a.kind.achternaam),
                "ouder": _naam(a.ouder.voornaam, a.ouder.achternaam) or a.ouder.email,
                "kinderen_op_account": per_ouder.get(a.ouder_id, 1),
                "academie_code": a.academie_code,
                "soort": a.soort,
                "vorm": a.vorm,
                "status": a.status,
                "gepauzeerd_tot": (
                    p.tot.isoformat() if (p := pauzes.get(a.id) or pauzes.get(a.woo_abonnement_id)) else None
                ),
                "volgende_betaling_op": a.volgende_betaling_op.isoformat()
                if a.volgende_betaling_op
                else None,
                "eind_op": a.eind_op.isoformat() if a.eind_op else None,
                "laatste_bedrag_cent": laatste[a.id].bedrag_cent if a.id in laatste else None,
                "laatste_korting_cent": laatste[a.id].korting_cent if a.id in laatste else None,
            }
            for a in rijen
        ],
    }


def _tijdlijn(gebeurtenissen, betalingen, pauzes) -> list[dict]:
    regels = []
    for g in gebeurtenissen:
        if g.soort in ("verlengd", "mislukt"):
            continue  # staat al bij de betaling
        regels.append(
            {
                "moment": g.moment.isoformat(),
                "soort": "gebeurtenis",
                "titel": GEBEURTENIS_TEKST[g.soort],
                "toon": g.soort,
            }
        )
    for b in betalingen:
        regels.append(
            {
                "moment": (b.betaald_op or b.besteld_op).isoformat(),
                "soort": "betaling",
                "titel": "Startbetaling" if b.soort == "start" else "Verlenging",
                "toon": b.status,
                "bedrag_cent": b.bedrag_cent,
                "korting_cent": b.korting_cent,
                "status": b.status,
                "woo_order_id": b.woo_order_id,
            }
        )
    for p in pauzes:
        regels.append(
            {
                "moment": datetime.combine(p.van, datetime.min.time()).isoformat(),
                "soort": "pauze",
                "titel": {
                    "aangevraagd": "Pauze aangevraagd",
                    "goedgekeurd": "Pauze",
                    "afgewezen": "Pauze afgewezen",
                }[p.status],
                "toon": p.status,
                "van": p.van.isoformat(),
                "tot": p.tot.isoformat(),
                "reden": p.reden,
                "pauze_id": p.id,
            }
        )
    return sorted(regels, key=lambda r: r["moment"], reverse=True)


def _detail(s: Session, a: Abonnement, gebruiker: Gebruiker, vandaag: date) -> dict:
    pauzes = _pauzes_van(s, a)
    betalingen = list(
        s.scalars(select(Betaling).where(Betaling.abonnement_id == a.id).order_by(Betaling.besteld_op))
    )
    gebeurtenissen = list(
        s.scalars(
            select(AbonnementGebeurtenis)
            .where(AbonnementGebeurtenis.abonnement_id == a.id)
            .order_by(AbonnementGebeurtenis.moment)
        )
    )
    broers = list(
        s.scalars(
            select(Abonnement)
            .where(Abonnement.ouder_id == a.ouder_id, Abonnement.id != a.id)
            .order_by(Abonnement.id)
        )
    )
    lopend = lopende_pauze(pauzes, vandaag)
    komend = next((p for p in pauzes if p.status == "goedgekeurd" and p.van > vandaag), None)
    beheerder = gebruiker.rol == "beheerder"
    return {
        "id": a.id,
        "woo_abonnement_id": a.woo_abonnement_id,
        "status": a.status,
        "academie_code": a.academie_code,
        "soort": a.soort,
        "vorm": a.vorm,
        "start_op": a.start_op.isoformat(),
        "volgende_betaling_op": a.volgende_betaling_op.isoformat() if a.volgende_betaling_op else None,
        "eind_op": a.eind_op.isoformat() if a.eind_op else None,
        "kind": {
            "id": a.kind.id,
            "naam": _naam(a.kind.voornaam, a.kind.achternaam),
            "geboortedatum": a.kind.geboortedatum.isoformat() if a.kind.geboortedatum else None,
            "club": a.kind.club,
            "team": a.kind.team,
        },
        "ouder": {
            "naam": _naam(a.ouder.voornaam, a.ouder.achternaam),
            "email": a.ouder.email,
            "telefoon": a.ouder.telefoon,
        },
        "ook_op_account": [
            {
                "id": b.id,
                "kind": _naam(b.kind.voornaam, b.kind.achternaam),
                "academie_code": b.academie_code,
                "status": b.status,
            }
            for b in broers
        ],
        "pauze": {
            "loopt": {"id": lopend.id, "van": lopend.van.isoformat(), "tot": lopend.tot.isoformat()}
            if lopend
            else None,
            "gepland": {"id": komend.id, "van": komend.van.isoformat(), "tot": komend.tot.isoformat()}
            if komend
            else None,
        },
        "tijdlijn": _tijdlijn(gebeurtenissen, betalingen, pauzes),
        "rechten": {
            "pauzeren": beheerder and a.status in PAUZEERBAAR and not lopend and not komend,
            "hervatten": beheerder and bool(lopend or komend),
        },
    }


def _deelnemers(s: Session, academie: str | None, q: str | None, test: bool = False) -> list[dict]:
    """Eén rij per kind met een abonnement of een losse inschrijving."""
    met_abo = select(Abonnement.kind_id)
    met_inschrijving = select(Inschrijving.kind_id).where(Inschrijving.kind_id.is_not(None))
    if academie:
        met_abo = met_abo.where(Abonnement.academie_code == academie)
        met_inschrijving = met_inschrijving.where(Inschrijving.academie_code == academie)
    basis = (
        select(Kind)
        .join(Ouder, Kind.ouder_id == Ouder.id)
        .where(Kind.test == test, or_(Kind.id.in_(met_abo), Kind.id.in_(met_inschrijving)))
    )
    if q:
        zoek = f"%{q.strip().lower()}%"
        basis = basis.where(
            or_(
                func.lower(Kind.voornaam + " " + Kind.achternaam).like(zoek),
                func.lower(Ouder.voornaam + " " + Ouder.achternaam).like(zoek),
                func.lower(Ouder.email).like(zoek),
            )
        )
    kinderen = list(s.scalars(basis.order_by(Kind.voornaam, Kind.achternaam).limit(MAX_RIJEN)))
    ids = [k.id for k in kinderen]
    abos: dict[int, list[Abonnement]] = {}
    for a in (
        s.scalars(select(Abonnement).where(Abonnement.kind_id.in_(ids)).order_by(Abonnement.id))
        if ids
        else []
    ):
        abos.setdefault(a.kind_id, []).append(a)
    laatste_inschrijving: dict[int, Inschrijving] = {}
    for i in (
        s.scalars(select(Inschrijving).where(Inschrijving.kind_id.in_(ids)).order_by(Inschrijving.besteld_op))
        if ids
        else []
    ):
        laatste_inschrijving[i.kind_id] = i
    return [
        {
            "kind_id": k.id,
            "kind": _naam(k.voornaam, k.achternaam),
            "ouder": _naam(k.ouder.voornaam, k.ouder.achternaam) or k.ouder.email,
            "geboortejaar": k.geboortedatum.year if k.geboortedatum else None,
            "club": k.club,
            "team": k.team,
            "abonnementen": [
                {"id": a.id, "academie_code": a.academie_code, "soort": a.soort, "status": a.status}
                for a in abos.get(k.id, [])
            ],
            "laatste_inschrijving": (
                {
                    "academie_code": i.academie_code,
                    "inschrijving": i.inschrijving,
                    "product": i.product,
                    "besteld_op": i.besteld_op.date().isoformat(),
                    "status": i.status,
                }
                if (i := laatste_inschrijving.get(k.id))
                else None
            ),
        }
        for k in kinderen
    ]


def maak_abonnementen_router() -> APIRouter:
    router = APIRouter(tags=["abonnementen"])

    @router.get("/abonnementen")
    def lijst(
        academie: Annotated[str | None, Query(max_length=10)] = None,
        status_: Annotated[str | None, Query(alias="status", max_length=20)] = None,
        q: Annotated[str | None, Query(max_length=100)] = None,
        test: bool = False,
        s: Session = Depends(haal_sessie),
        _gebruiker: Gebruiker = Depends(huidige_gebruiker),
    ) -> dict:
        if status_ and status_ not in ABONNEMENTSTATUSSEN:
            raise HTTPException(status.HTTP_422_UNPROCESSABLE_ENTITY, "onbekende status")
        return _lijst(s, academie or None, status_ or None, q or None, academies.vandaag(), test)

    @router.get("/abonnementen/{abonnement_id}")
    def detail(
        abonnement_id: int,
        s: Session = Depends(haal_sessie),
        gebruiker: Gebruiker = Depends(huidige_gebruiker),
    ) -> dict:
        a = s.get(Abonnement, abonnement_id)
        if a is None:
            raise HTTPException(status.HTTP_404_NOT_FOUND, "abonnement bestaat niet")
        return _detail(s, a, gebruiker, academies.vandaag())

    @router.post("/abonnementen/{abonnement_id}/pauze", status_code=status.HTTP_201_CREATED)
    def pauzeer(
        abonnement_id: int,
        invoer: PauzeIn,
        s: Session = Depends(haal_sessie),
        gebruiker: Gebruiker = Depends(vereis_rol("beheerder")),
    ) -> dict:
        a = s.get(Abonnement, abonnement_id)
        if a is None or a.woo_abonnement_id is None:
            raise HTTPException(status.HTTP_404_NOT_FOUND, "abonnement bestaat niet")
        vandaag = academies.vandaag()
        if a.status not in PAUZEERBAAR:
            raise HTTPException(status.HTTP_409_CONFLICT, "dit abonnement loopt niet")
        if invoer.van < vandaag:
            raise HTTPException(status.HTTP_422_UNPROCESSABLE_ENTITY, "kies een begindatum vanaf vandaag")
        tot = pauze_tot(invoer.van, invoer.weken)
        if _overlapt(s, a.woo_abonnement_id, invoer.van, tot, test=a.test):
            raise HTTPException(status.HTTP_409_CONFLICT, "die periode overlapt met een andere pauze")
        nu = datetime.now(UTC).replace(tzinfo=None)
        s.add(
            Pauze(
                woo_abonnement_id=a.woo_abonnement_id,
                abonnement_id=a.id,
                academie_code=a.academie_code,
                kind_naam=_naam(a.kind.voornaam, a.kind.achternaam),
                ouder_email=a.ouder.email,
                reden=invoer.reden,
                toelichting=invoer.toelichting,
                van=invoer.van,
                weken=invoer.weken,
                tot=tot,
                status="goedgekeurd",
                besluit_toelichting="Gepauzeerd door Grovia",
                aangevraagd_op=nu,
                besloten_op=nu,
                besloten_door=gebruiker.email,
                test=a.test,
            )
        )
        s.add(
            AbonnementGebeurtenis(
                abonnement_id=a.id,
                moment=nu,
                soort="gepauzeerd",
                door="grovia",
                tot_op=tot,
                reden=invoer.reden,
            )
        )
        s.commit()
        return _detail(s, a, gebruiker, vandaag)

    @router.post("/abonnementen/{abonnement_id}/hervat")
    def hervat(
        abonnement_id: int,
        s: Session = Depends(haal_sessie),
        gebruiker: Gebruiker = Depends(vereis_rol("beheerder")),
    ) -> dict:
        a = s.get(Abonnement, abonnement_id)
        if a is None:
            raise HTTPException(status.HTTP_404_NOT_FOUND, "abonnement bestaat niet")
        vandaag = academies.vandaag()
        pauzes = _pauzes_van(s, a)
        pauze = lopende_pauze(pauzes, vandaag) or next(
            (p for p in pauzes if p.status == "goedgekeurd" and p.van > vandaag), None
        )
        if pauze is None:
            raise HTTPException(status.HTTP_409_CONFLICT, "er loopt of komt geen pauze")
        nu = datetime.now(UTC).replace(tzinfo=None)
        if pauze.van >= vandaag:  # nog niet begonnen: intrekken
            pauze.status = "afgewezen"
            pauze.besluit_toelichting = f"Ingetrokken door Grovia ({gebruiker.email})"
        else:  # loopt: vanaf vandaag weer trainen
            pauze.tot = vandaag - timedelta(days=1)
            pauze.weken = max(1, min(13, -(-((pauze.tot - pauze.van).days + 1) // 7)))
            pauze.besluit_toelichting = f"Eerder hervat door Grovia ({gebruiker.email})"
        s.add(AbonnementGebeurtenis(abonnement_id=a.id, moment=nu, soort="hervat", door="grovia"))
        s.commit()
        return _detail(s, a, gebruiker, vandaag)

    @router.get("/deelnemers")
    def deelnemers(
        academie: Annotated[str | None, Query(max_length=10)] = None,
        q: Annotated[str | None, Query(max_length=100)] = None,
        test: bool = False,
        s: Session = Depends(haal_sessie),
        _gebruiker: Gebruiker = Depends(huidige_gebruiker),
    ) -> dict:
        rijen = _deelnemers(s, academie or None, q or None, test)
        return {"deelnemers": rijen, "afgekapt": len(rijen) == MAX_RIJEN}

    return router
