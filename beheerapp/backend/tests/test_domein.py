"""Basistabellen (GRO-127 stap 1): ouder, kind, academie, tarief, periode, les."""
from datetime import date

import pytest
from sqlalchemy import select
from sqlalchemy.exc import IntegrityError
from sqlalchemy.orm import Session

from app.beheer import zet_startdata
from app.modellen import Academie, Kind, Les, Ouder, Periode, Tarief


@pytest.fixture
def sessie(engine):
    with Session(engine) as s:
        yield s


def _academie(s: Session, code: str = "KA") -> Academie:
    academie = Academie(code=code, naam=f"Academie {code}")
    s.add(academie)
    s.flush()
    return academie


# --- ouder en kind -------------------------------------------------------------


def test_kind_hoort_bij_een_ouder(sessie):
    ouder = Ouder(voornaam="Ouder", achternaam="Test", email="OUDER@Voorbeeld.nl ")
    ouder.kinderen.append(Kind(voornaam="Kind", achternaam="Test", geboortedatum=date(2015, 3, 1)))
    sessie.add(ouder)
    sessie.commit()
    [kind] = sessie.scalars(select(Kind)).all()
    assert kind.ouder.email == "ouder@voorbeeld.nl"
    assert kind.actief is True


def test_kind_zonder_ouder_kan_niet(sessie):
    sessie.add(Kind(voornaam="Kind", achternaam="Los"))
    with pytest.raises(IntegrityError):
        sessie.commit()


def test_woo_klant_id_uniek_maar_mag_leeg(sessie):
    sessie.add_all([
        Ouder(voornaam="A", achternaam="A", email="a@v.nl"),
        Ouder(voornaam="B", achternaam="B", email="b@v.nl"),
        Ouder(voornaam="C", achternaam="C", email="c@v.nl", woo_klant_id=7),
    ])
    sessie.commit()
    sessie.add(Ouder(voornaam="D", achternaam="D", email="d@v.nl", woo_klant_id=7))
    with pytest.raises(IntegrityError):
        sessie.commit()


# --- academie, tarief, periode, les ------------------------------------------


def test_tarief_soort_en_uniek_per_ingangsdatum(sessie):
    _academie(sessie)
    sessie.add(Tarief(academie_code="KA", soort="speler", bedrag_cent=4500, afdracht_cent=1000,
                      geldig_vanaf=date(2026, 9, 1)))
    sessie.commit()
    sessie.add(Tarief(academie_code="KA", soort="speler", bedrag_cent=4800, afdracht_cent=1000,
                      geldig_vanaf=date(2026, 9, 1)))
    with pytest.raises(IntegrityError):
        sessie.commit()
    sessie.rollback()
    sessie.add(Tarief(academie_code="KA", soort="trainer", bedrag_cent=1, afdracht_cent=0,
                      geldig_vanaf=date(2027, 1, 1)))
    with pytest.raises(IntegrityError):
        sessie.commit()


def test_tarief_geldig_op(sessie):
    _academie(sessie)
    sessie.add_all([
        Tarief(academie_code="KA", soort="speler", bedrag_cent=4500, afdracht_cent=1000,
               geldig_vanaf=date(2026, 9, 1)),
        Tarief(academie_code="KA", soort="speler", bedrag_cent=4800, afdracht_cent=1100,
               geldig_vanaf=date(2027, 1, 1)),
    ])
    sessie.commit()
    assert Tarief.geldig_op(sessie, "KA", "speler", date(2026, 12, 31)).bedrag_cent == 4500
    assert Tarief.geldig_op(sessie, "KA", "speler", date(2027, 1, 1)).bedrag_cent == 4800
    assert Tarief.geldig_op(sessie, "KA", "speler", date(2026, 8, 1)) is None
    assert Tarief.geldig_op(sessie, "KA", "keeper", date(2027, 1, 1)) is None


def test_periode_is_een_maand(sessie):
    sessie.add(Periode(seizoen="2627", maand=date(2026, 9, 1), factureren=True))
    sessie.commit()
    sessie.add(Periode(seizoen="2627", maand=date(2026, 9, 1), factureren=False))
    with pytest.raises(IntegrityError):
        sessie.commit()
    with pytest.raises(ValueError):
        Periode(seizoen="2627", maand=date(2026, 9, 15))


def test_les_uniek_per_academie_en_dag(sessie):
    _academie(sessie)
    periode = Periode(seizoen="2627", maand=date(2026, 9, 1), factureren=True)
    sessie.add(periode)
    sessie.flush()
    sessie.add(Les(academie_code="KA", datum=date(2026, 9, 7), periode_id=periode.id))
    sessie.commit()
    [les] = sessie.scalars(select(Les)).all()
    assert les.status == "gepland"
    sessie.add(Les(academie_code="KA", datum=date(2026, 9, 7), periode_id=periode.id))
    with pytest.raises(IntegrityError):
        sessie.commit()
    sessie.rollback()
    sessie.add(Les(academie_code="KA", datum=date(2026, 9, 14), periode_id=periode.id, status="weg"))
    with pytest.raises(IntegrityError):
        sessie.commit()


# --- startdata ---------------------------------------------------------------


def test_startdata_academies_en_maanden(engine):
    uitkomst = zet_startdata(engine, "2627")
    assert uitkomst == {"academies": 4, "maanden": 12}
    with Session(engine) as s:
        codes = set(s.scalars(select(Academie.code)))
        maanden = list(s.scalars(select(Periode).order_by(Periode.maand)))
    assert codes == {"KA", "SU", "SVW", "MM"}
    assert maanden[0].maand == date(2026, 8, 1)
    assert maanden[-1].maand == date(2027, 7, 1)
    zomer = {p.maand.month for p in maanden if not p.factureren}
    assert zomer == {7, 8}


def test_startdata_is_idempotent_en_overschrijft_niets(engine):
    zet_startdata(engine, "2627")
    with Session(engine) as s:
        s.get(Academie, "KA").naam = "Zelf aangepast"
        s.scalar(select(Periode).where(Periode.maand == date(2026, 8, 1))).factureren = True
        s.commit()
    assert zet_startdata(engine, "2627") == {"academies": 0, "maanden": 0}
    with Session(engine) as s:
        assert s.get(Academie, "KA").naam == "Zelf aangepast"
        assert s.scalar(select(Periode).where(Periode.maand == date(2026, 8, 1))).factureren is True


def test_startdata_ongeldig_seizoen(engine):
    with pytest.raises(ValueError):
        zet_startdata(engine, "2026")
