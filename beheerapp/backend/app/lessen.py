"""
Lessenkalender per academie (GRO-122).

De trainingen van een academie volgen uit de trainingsdag, min de lesvrije periodes (zomerstop,
vakanties) voor die academie of voor alle academies, en zonder de maanden die in `periode` niet
gefactureerd worden (zomerstop). Ze staan in de tabel `les`, voor de maanden in
`periode`. Bijwerken raakt alleen geplande lessen vanaf vandaag: lessen in het verleden en lessen
die gegeven of uitgevallen zijn (GRO-121), blijven staan.
"""
from datetime import date, timedelta

from sqlalchemy import or_, select
from sqlalchemy.orm import Session

from .modellen import Academie, Les, LesvrijePeriode, Periode


def lesdatums(trainingsdag: int, van: date, tot: date, lesvrij: list[tuple[date, date]]) -> list[date]:
    """Alle datums van van t/m tot op de trainingsdag (1 = maandag), behalve in een lesvrije periode."""
    dag = van + timedelta(days=(trainingsdag - van.isoweekday()) % 7)
    uit = []
    while dag <= tot:
        if not any(begin <= dag <= eind for begin, eind in lesvrij):
            uit.append(dag)
        dag += timedelta(days=7)
    return uit


def _maand_einde(maand: date) -> date:
    volgende = (maand.replace(day=28) + timedelta(days=4)).replace(day=1)
    return volgende - timedelta(days=1)


def lesvrij_voor(sessie: Session, academie_code: str) -> list[LesvrijePeriode]:
    return list(sessie.scalars(
        select(LesvrijePeriode)
        .where(or_(LesvrijePeriode.academie_code == academie_code, LesvrijePeriode.academie_code.is_(None)))
        .order_by(LesvrijePeriode.van)
    ))


def _lesvrij_als_uitval(
    sessie: Session, academie: Academie, vrij: list[LesvrijePeriode], vandaag: date
) -> None:
    """Lessen in een al gefactureerde maand (t/m de lopende) die in een lesvrije periode vallen, vallen uit in
    plaats van te verdwijnen, ook met terugwerkende kracht: zo worden ze verrekend (GRO-121)."""
    if not vrij:
        return
    volgende = _maand_einde(vandaag) + timedelta(days=1)
    for les in sessie.scalars(
        select(Les).where(
            Les.academie_code == academie.code, Les.datum < volgende, Les.status != "uitgevallen"
        )
    ):
        periode = next((p for p in vrij if p.van <= les.datum <= p.tot), None)
        if periode is not None:
            les.status, les.lesvrij_id = "uitgevallen", periode.id
            les.reden_uitval = f"Lesvrij: {periode.omschrijving}"[:500]


def werk_lessen_bij(sessie: Session, academie: Academie, vandaag: date) -> dict:
    """Zet de geplande lessen vanaf vandaag gelijk aan trainingsdag en lesvrije periodes. Idempotent."""
    eerste = vandaag.replace(day=1)
    periodes = {p.maand: p for p in sessie.scalars(select(Periode).where(Periode.maand >= eerste))}
    perioden_vrij = lesvrij_voor(sessie, academie.code)
    _lesvrij_als_uitval(sessie, academie, perioden_vrij, vandaag)
    gewenst: set[date] = set()
    if periodes and academie.actief and academie.trainingsdag:
        vrij = [(p.van, p.tot) for p in perioden_vrij]
        tot = _maand_einde(max(periodes))
        datums = lesdatums(academie.trainingsdag, vandaag, tot, vrij)
        # Een maand die niet gefactureerd wordt (zomerstop in `periode`), heeft ook geen trainingen.
        gewenst = {d for d in datums if (p := periodes.get(d.replace(day=1))) is not None and p.factureren}

    bestaand = {
        les.datum: les
        for les in sessie.scalars(select(Les).where(Les.academie_code == academie.code, Les.datum >= vandaag))
    }
    weg = [les for datum, les in bestaand.items() if les.status == "gepland" and datum not in gewenst]
    for les in weg:
        sessie.delete(les)
    nieuw = sorted(gewenst - set(bestaand))
    for datum in nieuw:
        sessie.add(Les(academie_code=academie.code, datum=datum, status="gepland",
                       periode_id=periodes[datum.replace(day=1)].id))
    sessie.flush()
    return {"toegevoegd": len(nieuw), "verwijderd": len(weg)}


def maanden(sessie: Session, academie_code: str, vandaag: date) -> list[dict]:
    """Per maand van twee maanden terug t/m het laatste seizoen: trainingen en uitgevallen trainingen.

    De afgelopen maanden staan erin zodat uitval met terugwerkende kracht vastgelegd kan worden (GRO-121).
    """
    eerste = (vandaag.replace(day=1) - timedelta(days=1)).replace(day=1)
    eerste = (eerste - timedelta(days=1)).replace(day=1)
    periodes = list(sessie.scalars(select(Periode).where(Periode.maand >= eerste).order_by(Periode.maand)))
    lessen = list(sessie.scalars(select(Les).where(Les.academie_code == academie_code, Les.datum >= eerste)))
    uit = []
    for p in periodes:
        in_maand = sorted((les for les in lessen if les.periode_id == p.id), key=lambda les: les.datum)
        uit.append({
            "maand": p.maand.strftime("%Y-%m"),
            "factureren": p.factureren,
            "aantal": sum(les.status != "uitgevallen" for les in in_maand),
            "uitgevallen": sum(les.status == "uitgevallen" for les in in_maand),
            "lessen": [
                {"id": les.id, "datum": les.datum.isoformat(), "status": les.status,
                 "reden": les.reden_uitval}
                for les in in_maand
            ],
        })
    return uit
