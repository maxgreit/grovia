"""
Financieel en afdracht per academie (GRO-123).

Per kalendermaand (de periode, besluit V1) en per academie: wat er ontvangen is, wat er aan korting en
verrekening bij uitval op de orders stond (GRO-121), en wat er aan de vereniging wordt afgedragen. Met een
export naar CSV die Excel in het Nederlands goed opent.

Ontvangen = betalingen van abonnementen en losse orders met status processing of completed en een
betaaldatum in de maand, inclusief 9% btw.

Afdracht = per training per abonnee het bedrag uit het tarief (academie, soort, vorm) dat op die datum gold
(addendum ADR-025: de afdracht staat per training op de tariefregel). Een abonnee telt voor een training als
het abonnement op die datum liep (gestart, niet beëindigd), er geen goedgekeurde pauze liep en het niet op
betaling wachtte. De trainingen komen uit de tabel `les` (niet uitgevallen); staat een maand daar nog niet
in, dan volgen ze uit de trainingsdag min de lesvrije periodes. Losse orders (cycli) tellen niet mee in de
afdracht: die blijven in de Sheet (scope van het ticket).
"""

import csv
import io
from datetime import date, datetime, time, timedelta
from typing import Annotated

from fastapi import APIRouter, Depends, HTTPException, Query, status
from fastapi.responses import Response
from sqlalchemy import false, func, select
from sqlalchemy.orm import Session

from . import academies
from .beveiliging import huidige_gebruiker
from .dashboard import BETAALD, _einden, _volgende_maand, _vorige_maand
from .database import haal_sessie
from .lessen import lesdatums, lesvrij_voor
from .modellen import (
    Abonnement,
    AbonnementGebeurtenis,
    Academie,
    Betaling,
    Gebruiker,
    Inschrijving,
    Les,
    Pauze,
    Periode,
    Tarief,
)
from .teamindeling import SEIZOENKAART, cycli_van, cyclus_van_inschrijving, gedekte_cycli

BTW = 9  # procent, op voetbaltraining
MAANDEN_IN_OVERZICHT = 12


def excl_btw(cent: int) -> int:
    return round(cent * 100 / (100 + BTW))


def _trainingen_tussen(s: Session, academie: Academie, van: date, tot: date) -> tuple[list[date], bool]:
    """De trainingsdatums van de academie van t/m tot, en of er berekende bij zitten.

    Een les in de tabel `les` gaat voor. Van voor de eerste les in die tabel (de kalender bestaat sinds
    GRO-122) volgen de trainingen uit de trainingsdag min de lesvrije periodes, behalve in maanden die
    niet gefactureerd worden (zomerstop in `periode`).
    """
    lessen = list(
        s.scalars(select(Les).where(Les.academie_code == academie.code, Les.datum >= van, Les.datum <= tot))
    )
    datums = {les.datum for les in lessen if les.status != "uitgevallen"}
    eerste_les = s.scalar(select(func.min(Les.datum)).where(Les.academie_code == academie.code))
    berekend: set[date] = set()
    if academie.trainingsdag and (eerste_les is None or van < eerste_les):
        geen_factuur = set(
            s.scalars(
                select(Periode.maand).where(
                    Periode.maand >= van.replace(day=1), Periode.maand <= tot, Periode.factureren == false()
                )
            )
        )
        vrij = [(p.van, p.tot) for p in lesvrij_voor(s, academie.code)]
        berekend = {
            d
            for d in lesdatums(academie.trainingsdag, van, tot, vrij)
            if (eerste_les is None or d < eerste_les) and d.replace(day=1) not in geen_factuur
        }
    return sorted(datums | berekend), bool(berekend)


def _trainingen(s: Session, academie: Academie, maand: date) -> tuple[list[date], bool]:
    return _trainingen_tussen(s, academie, maand, _volgende_maand(maand) - timedelta(days=1))


def _tarief(tarieven: list[Tarief], a: Abonnement, op: date) -> Tarief | None:
    geldig = [t for t in tarieven if t.soort == a.soort and t.vorm == a.vorm and t.geldig_vanaf <= op]
    return max(geldig, key=lambda t: t.geldig_vanaf) if geldig else None


def _afdracht(s: Session, academie: Academie, maand: date, test: bool = False) -> dict:
    """Afdracht van één academie in één maand, met een regel per abonnee."""
    datums, berekend = _trainingen(s, academie, maand)
    abonnementen = list(
        s.scalars(
            select(Abonnement).where(
                Abonnement.test == test,
                Abonnement.academie_code == academie.code,
                Abonnement.status != "pending",
            )
        )
    )
    tarieven = list(s.scalars(select(Tarief).where(Tarief.academie_code == academie.code)))
    einden = _einden(s, abonnementen)
    ids = [a.id for a in abonnementen]
    woo = {a.woo_abonnement_id: a.id for a in abonnementen if a.woo_abonnement_id}
    pauzes: dict[int, list[tuple[date, date]]] = {}
    for p in s.scalars(
        select(Pauze).where(
            Pauze.test == test, Pauze.status == "goedgekeurd", Pauze.academie_code == academie.code
        )
    ):
        abo = p.abonnement_id if p.abonnement_id in ids else woo.get(p.woo_abonnement_id)
        if abo is not None:
            pauzes.setdefault(abo, []).append((p.van, p.tot))
    # Wacht op betaling: vanaf de laatste keer dat het abonnement on-hold ging telt het niet mee.
    wacht = {a.id for a in abonnementen if a.status == "on-hold"}
    wacht_vanaf: dict[int, date] = {}
    if wacht:
        for abo, moment in s.execute(
            select(AbonnementGebeurtenis.abonnement_id, func.max(AbonnementGebeurtenis.moment))
            .where(
                AbonnementGebeurtenis.abonnement_id.in_(wacht),
                AbonnementGebeurtenis.soort == "wacht_op_betaling",
            )
            .group_by(AbonnementGebeurtenis.abonnement_id)
        ):
            wacht_vanaf[abo] = moment.date()

    regels = []
    zonder_tarief = 0
    for a in abonnementen:
        stop = einden[a.id]
        telt = []
        for d in datums:
            if d < a.start_op or (stop is not None and d > stop):
                continue
            if any(van <= d <= tot for van, tot in pauzes.get(a.id, [])):
                continue
            if a.id in wacht and d >= wacht_vanaf.get(a.id, a.start_op):
                continue
            telt.append(d)
        if not telt:
            continue
        cent = 0
        for d in telt:
            t = _tarief(tarieven, a, d)
            if t is None:
                zonder_tarief += 1
            else:
                cent += t.afdracht_cent
        regels.append(
            {
                "abonnement_id": a.id,
                "woo_abonnement_id": a.woo_abonnement_id,
                "kind": f"{a.kind.voornaam} {a.kind.achternaam}".strip(),
                "soort": a.soort,
                "vorm": a.vorm,
                "trainingen": len(telt),
                "afdracht_cent": cent,
            }
        )
    cyclus = _afdracht_cycli(s, academie, maand, tarieven, test)
    regels += cyclus["regels"]
    zonder_tarief += cyclus["zonder_tarief"]
    return {
        "trainingen": len(datums),
        "trainingen_berekend": berekend,
        "abonnees": len(regels),
        "afdracht_abonnementen_cent": sum(r["afdracht_cent"] for r in regels if r["vorm"] != "cyclus"),
        "afdracht_cycli_cent": sum(r["afdracht_cent"] for r in regels if r["vorm"] == "cyclus"),
        "afdracht_cent": sum(r["afdracht_cent"] for r in regels),
        "trainingen_zonder_tarief": zonder_tarief,
        "regels": sorted(regels, key=lambda r: r["kind"]),
    }


def _kindnaam(ins: Inschrijving) -> str:
    return f"{ins.kind.voornaam} {ins.kind.achternaam}".strip() if ins.kind else "Onbekend kind"


def _afdracht_cycli(
    s: Session, academie: Academie, maand: date, tarieven: list[Tarief], test: bool = False
) -> dict:
    """Afdracht voor cyclusproducten en seizoenkaarten in de maand.

    Per gedekte cyclus geldt de afdracht per cyclus uit het tarief (vorm cyclus) dat bij het begin van de
    cyclus gold. Die wordt teruggerekend naar de trainingen in de cyclus: de maand krijgt het deel dat bij
    zijn trainingen hoort. Afgerond op de som tot en met de maand, zodat de maanden samen precies het
    bedrag per cyclus geven.
    """
    eind = _volgende_maand(maand) - timedelta(days=1)
    cycli = cycli_van(s, academie.code)
    inschrijvingen = list(
        s.scalars(
            select(Inschrijving).where(
                Inschrijving.test == test,
                Inschrijving.academie_code == academie.code,
                Inschrijving.status.in_(BETAALD),
                Inschrijving.inschrijving.is_not(None),
            )
        )
    )
    trainingen_cache: dict[tuple[date, date], list[date]] = {}
    regels: dict[int, dict] = {}
    zonder_tarief = 0
    for ins in inschrijvingen:
        for c in gedekte_cycli(ins.inschrijving, ins.besteld_op.date(), cycli):
            if c.tot < maand or c.van > eind:
                continue
            if (c.van, c.tot) not in trainingen_cache:
                trainingen_cache[(c.van, c.tot)] = _trainingen_tussen(s, academie, c.van, c.tot)[0]
            alle = trainingen_cache[(c.van, c.tot)]
            in_maand = sum(maand <= d <= eind for d in alle)
            if not alle or not in_maand:
                continue
            soort = ins.soort or "speler"
            geldig = [
                t for t in tarieven if t.soort == soort and t.vorm == "cyclus" and t.geldig_vanaf <= c.van
            ]
            if not geldig:
                zonder_tarief += in_maand
                cent = 0
            else:
                per_cyclus = max(geldig, key=lambda t: t.geldig_vanaf).afdracht_cent
                tot_en_met = sum(d <= eind for d in alle)
                cent = round(per_cyclus * tot_en_met / len(alle)) - round(
                    per_cyclus * (tot_en_met - in_maand) / len(alle)
                )
            regel = regels.setdefault(
                ins.id,
                {
                    "abonnement_id": None,
                    "woo_abonnement_id": None,
                    "woo_order_id": ins.woo_order_id,
                    "kind": f"{ins.kind.voornaam} {ins.kind.achternaam}".strip()
                    if ins.kind
                    else "Onbekend kind",
                    "soort": soort,
                    "vorm": "cyclus",
                    "cyclus": c.code
                    if cyclus_van_inschrijving(ins.inschrijving) != SEIZOENKAART
                    else "seizoen",
                    "trainingen": 0,
                    "afdracht_cent": 0,
                },
            )
            regel["trainingen"] += in_maand
            regel["afdracht_cent"] += cent
    return {"regels": list(regels.values()), "zonder_tarief": zonder_tarief}


def _ontvangen_per_academie(s: Session, maand: date, test: bool = False) -> dict[str | None, dict]:
    begin = datetime.combine(maand, time.min)
    eind = datetime.combine(_volgende_maand(maand), time.min)
    uit: dict[str | None, dict] = {}

    def _bij(code, veld, cent):
        rij = uit.setdefault(code, {"abonnementen_cent": 0, "los_cent": 0, "korting_cent": 0})
        rij[veld] += cent or 0

    for code, bedrag, korting in s.execute(
        select(Abonnement.academie_code, func.sum(Betaling.bedrag_cent), func.sum(Betaling.korting_cent))
        .join(Abonnement, Betaling.abonnement_id == Abonnement.id)
        .where(
            Abonnement.test == test,
            Betaling.status.in_(BETAALD),
            Betaling.betaald_op >= begin,
            Betaling.betaald_op < eind,
        )
        .group_by(Abonnement.academie_code)
    ):
        _bij(code, "abonnementen_cent", bedrag)
        _bij(code, "korting_cent", korting)
    for code, bedrag in s.execute(
        select(Inschrijving.academie_code, func.sum(Inschrijving.bedrag_cent))
        .where(
            Inschrijving.test == test,
            Inschrijving.status.in_(BETAALD),
            Inschrijving.betaald_op >= begin,
            Inschrijving.betaald_op < eind,
        )
        .group_by(Inschrijving.academie_code)
    ):
        _bij(code, "los_cent", bedrag)
    return uit


def _maand(s: Session, maand: date, met_regels: bool = False, test: bool = False) -> dict:
    """`test`: alleen gegevens van test.grovia.nl in plaats van alleen echte (GRO-144)."""
    ontvangen = _ontvangen_per_academie(s, maand, test)
    per_academie = []
    for academie in s.scalars(select(Academie).order_by(Academie.naam)):
        o = ontvangen.get(academie.code, {"abonnementen_cent": 0, "los_cent": 0, "korting_cent": 0})
        af = _afdracht(s, academie, maand, test)
        if not academie.actief and not af["abonnees"] and not (o["abonnementen_cent"] or o["los_cent"]):
            continue
        rij = {
            "code": academie.code,
            "naam": academie.naam,
            "ontvangen_cent": o["abonnementen_cent"] + o["los_cent"],
            "abonnementen_cent": o["abonnementen_cent"],
            "los_cent": o["los_cent"],
            "korting_cent": o["korting_cent"],
            **{k: v for k, v in af.items() if k != "regels"},
        }
        if met_regels:
            rij["regels"] = af["regels"]
        per_academie.append(rij)
    zonder = ontvangen.get(None)
    totaal = sum(r["ontvangen_cent"] for r in per_academie) + (zonder["los_cent"] if zonder else 0)
    return {
        "maand": maand.isoformat()[:7],
        "ontvangen_cent": totaal,
        "ontvangen_excl_btw_cent": excl_btw(totaal),
        # Losse orders waarvan de academie niet uit het product volgt.
        "zonder_academie_cent": zonder["los_cent"] if zonder else 0,
        "korting_cent": sum(r["korting_cent"] for r in per_academie),
        "afdracht_cent": sum(r["afdracht_cent"] for r in per_academie),
        "per_academie": per_academie,
    }


def _kies_maand(maand: str | None) -> date:
    if not maand:
        return academies.vandaag().replace(day=1)
    try:
        return date.fromisoformat(f"{maand}-01")
    except ValueError as fout:
        raise HTTPException(status.HTTP_422_UNPROCESSABLE_ENTITY, "onbekende maand") from fout


def _euro(cent: int) -> str:
    """Bedrag zoals Excel het in het Nederlands leest: 1234,50 (geen duizendtallen, komma als decimaal)."""
    teken = "-" if cent < 0 else ""
    return f"{teken}{abs(cent) // 100},{abs(cent) % 100:02d}"


def export_csv(gegevens: dict) -> str:
    """Twee blokken: per academie, en per abonnee de trainingen en afdracht. Puntkomma's, voor Excel-NL."""
    uit = io.StringIO()
    w = csv.writer(uit, delimiter=";", lineterminator="\r\n")
    w.writerow([f"Financieel {gegevens['maand']}", f"bedragen in euro's, ontvangen inclusief {BTW}% btw"])
    w.writerow([])
    w.writerow(
        [
            "Academie",
            "Ontvangen",
            "Ontvangen excl. btw",
            "Waarvan abonnementen",
            "Waarvan losse orders",
            "Korting en verrekening",
            "Trainingen",
            "Abonnees",
            "Afdracht",
            "Waarvan abonnementen",
            "Waarvan cycli",
        ]
    )
    for r in gegevens["per_academie"]:
        w.writerow(
            [
                r["naam"],
                _euro(r["ontvangen_cent"]),
                _euro(excl_btw(r["ontvangen_cent"])),
                _euro(r["abonnementen_cent"]),
                _euro(r["los_cent"]),
                _euro(r["korting_cent"]),
                r["trainingen"],
                r["abonnees"],
                _euro(r["afdracht_cent"]),
                _euro(r["afdracht_abonnementen_cent"]),
                _euro(r["afdracht_cycli_cent"]),
            ]
        )
    if gegevens["zonder_academie_cent"]:
        w.writerow(["Zonder academie", _euro(gegevens["zonder_academie_cent"])])
    w.writerow(
        [
            "Totaal",
            _euro(gegevens["ontvangen_cent"]),
            _euro(gegevens["ontvangen_excl_btw_cent"]),
            "",
            "",
            _euro(gegevens["korting_cent"]),
            "",
            "",
            _euro(gegevens["afdracht_cent"]),
            _euro(sum(r["afdracht_abonnementen_cent"] for r in gegevens["per_academie"])),
            _euro(sum(r["afdracht_cycli_cent"] for r in gegevens["per_academie"])),
        ]
    )
    w.writerow([])
    w.writerow(["Afdracht per abonnee en cyclusproduct"])
    w.writerow(["Academie", "Abonnement of order", "Kind", "Soort", "Vorm", "Trainingen", "Afdracht"])
    for r in gegevens["per_academie"]:
        for regel in r.get("regels", []):
            if regel["vorm"] == "cyclus":
                nummer = f"order #{regel['woo_order_id']}"
                vorm = "seizoenkaart" if regel["cyclus"] == "seizoen" else f"cyclus {regel['cyclus']}"
            else:
                nummer = f"#{regel['woo_abonnement_id']}" if regel["woo_abonnement_id"] else ""
                vorm = regel["vorm"]
            w.writerow(
                [
                    r["naam"],
                    nummer,
                    regel["kind"],
                    regel["soort"],
                    vorm,
                    regel["trainingen"],
                    _euro(regel["afdracht_cent"]),
                ]
            )
    # Met BOM, zodat Excel het als UTF-8 leest (ë, ').
    return "﻿" + uit.getvalue()


def maak_financieel_router() -> APIRouter:
    router = APIRouter(prefix="/financieel", tags=["financieel"])

    @router.get("")
    def overzicht(
        maand: Annotated[str | None, Query(pattern=r"^\d{4}-\d{2}$")] = None,
        test: bool = False,
        s: Session = Depends(haal_sessie),
        _gebruiker: Gebruiker = Depends(huidige_gebruiker),
    ) -> dict:
        gekozen = _kies_maand(maand)
        maanden = [gekozen]
        while len(maanden) < MAANDEN_IN_OVERZICHT:
            maanden.insert(0, _vorige_maand(maanden[0]))
        reeks = []
        for m in maanden:
            g = _maand(s, m, test=test)
            reeks.append(
                {
                    "maand": g["maand"],
                    "ontvangen_cent": g["ontvangen_cent"],
                    "korting_cent": g["korting_cent"],
                    "afdracht_cent": g["afdracht_cent"],
                }
            )
        return {"btw": BTW, **_maand(s, gekozen, test=test), "per_maand": reeks}

    @router.get("/export")
    def export(
        maand: Annotated[str | None, Query(pattern=r"^\d{4}-\d{2}$")] = None,
        test: bool = False,
        s: Session = Depends(haal_sessie),
        _gebruiker: Gebruiker = Depends(huidige_gebruiker),
    ) -> Response:
        gekozen = _kies_maand(maand)
        inhoud = export_csv(_maand(s, gekozen, met_regels=True, test=test))
        return Response(
            content=inhoud.encode("utf-8"),
            media_type="text/csv; charset=utf-8",
            headers={"Content-Disposition": f'attachment; filename="grovia-financieel-{gekozen:%Y-%m}.csv"'},
        )

    return router
