"""Lessenkalender per academie: trainingen uit de trainingsdag, lesvrije periodes (GRO-122)."""
from datetime import date

import pytest
from fastapi.testclient import TestClient
from sqlalchemy import select
from sqlalchemy.orm import Session

from app import academies
from app.beheer import zet_startdata
from app.lessen import lesdatums
from app.main import maak_app
from app.modellen import Les

from .conftest import principal_header

BEHEERDER = "berry@voorbeeld.nl"
LEZER = "lezer@voorbeeld.nl"
VANDAAG = date(2026, 12, 8)  # dinsdag


# --- rekendeel -------------------------------------------------------------------


def test_lesdatums_op_de_trainingsdag():
    # Woensdagen in december 2026 vanaf dinsdag 8 december.
    assert lesdatums(3, date(2026, 12, 8), date(2026, 12, 31), []) == [
        date(2026, 12, 9), date(2026, 12, 16), date(2026, 12, 23), date(2026, 12, 30)]


def test_lesdatums_zonder_lesvrije_periodes():
    kerst = [(date(2026, 12, 19), date(2027, 1, 3))]
    assert lesdatums(3, date(2026, 12, 8), date(2027, 1, 13), kerst) == [
        date(2026, 12, 9), date(2026, 12, 16), date(2027, 1, 6), date(2027, 1, 13)]


def test_lesdatums_randen_van_de_periode_tellen_mee():
    # Een periode van één dag op de trainingsdag zelf haalt die les weg.
    assert lesdatums(3, date(2026, 12, 9), date(2026, 12, 16), [(date(2026, 12, 9), date(2026, 12, 9))]) == [
        date(2026, 12, 16)]


# --- API --------------------------------------------------------------------------


@pytest.fixture
def c(instellingen, engine, voeg_gebruiker_toe, monkeypatch) -> TestClient:
    voeg_gebruiker_toe(BEHEERDER, "beheerder")
    voeg_gebruiker_toe(LEZER, "lezer")
    zet_startdata(engine, "2627")
    monkeypatch.setattr(academies, "vandaag", lambda: VANDAAG)
    client = TestClient(maak_app(instellingen, engine=engine))
    for code, dag in (("KA", 3), ("SU", 1)):
        r = client.put(f"/api/academies/{code}", headers=_h(BEHEERDER),
                       json={"trainingsdag": dag, "trainingstijd": "18:00", "locatie": None, "actief": True})
        assert r.status_code == 200, r.text
    return client


def _h(email):
    return principal_header(email)


def _maanden(c, code):
    r = c.get(f"/api/academies/{code}/lessen", headers=_h(LEZER))
    assert r.status_code == 200, r.text
    return {m["maand"]: m["aantal"] for m in r.json()["maanden"]}


def _lesvrij(c, **velden):
    body = {"academie_code": None, "van": "2026-12-19", "tot": "2027-01-03", "omschrijving": "Kerstvakantie",
            **velden}
    return c.post("/api/lesvrij", json=body, headers=_h(BEHEERDER))


def test_trainingen_per_maand_vanaf_vandaag(c):
    maanden = _maanden(c, "KA")
    assert list(maanden)[:3] == ["2026-12", "2027-01", "2027-02"]
    assert list(maanden)[-1] == "2027-07"  # tot het einde van het seizoen
    assert maanden["2026-12"] == 4  # 9, 16, 23, 30 december
    assert maanden["2027-03"] == 5  # woensdagen in maart 2027
    assert maanden["2027-07"] == 0  # juli: zomerstop in de startdata (niet factureren)


def test_lesvrij_voor_alle_academies(c):
    assert _lesvrij(c).status_code == 201
    assert _maanden(c, "KA")["2026-12"] == 2  # 9 en 16 december; 23 en 30 vallen weg
    assert _maanden(c, "SU")["2026-12"] == 1  # maandag 14 december; 21 en 28 vallen weg
    assert _maanden(c, "KA")["2027-01"] == 4  # 6, 13, 20 en 27 januari (na 3 januari)


def test_lesvrij_voor_een_academie(c):
    assert _lesvrij(c, academie_code="KA").status_code == 201
    assert _maanden(c, "KA")["2026-12"] == 2
    assert _maanden(c, "SU")["2026-12"] == 3  # SU houdt 14, 21 en 28 december


def test_lesvrij_verwijderen_zet_trainingen_terug(c):
    lid = _lesvrij(c).json()["id"]
    assert c.delete(f"/api/lesvrij/{lid}", headers=_h(BEHEERDER)).status_code == 200
    assert _maanden(c, "KA")["2026-12"] == 4


def test_andere_trainingsdag_zet_toekomstige_lessen_om(c, engine):
    with Session(engine) as s:
        # Een uitgevallen les blijft staan, ook als de dag verandert (GRO-121 rekent ermee).
        les = s.scalar(select(Les).where(Les.academie_code == "KA", Les.datum == date(2027, 2, 3)))
        les.status, les.reden_uitval = "uitgevallen", "veld afgekeurd"
        s.commit()
    r = c.put("/api/academies/KA", headers=_h(BEHEERDER),
              json={"trainingsdag": 5, "trainingstijd": "18:00", "locatie": None, "actief": True})
    assert r.status_code == 200
    with Session(engine) as s:
        datums = list(s.scalars(select(Les.datum).where(Les.academie_code == "KA").order_by(Les.datum)))
    assert date(2026, 12, 11) in datums  # vrijdag
    assert date(2026, 12, 9) not in datums  # woensdag weg
    assert date(2027, 2, 3) in datums  # uitgevallen woensdag blijft


def test_opnieuw_berekenen_geeft_geen_dubbele_lessen(c, engine):
    for _ in range(2):
        c.put("/api/academies/KA", headers=_h(BEHEERDER),
              json={"trainingsdag": 3, "trainingstijd": "18:30", "locatie": None, "actief": True})
    with Session(engine) as s:
        datums = list(s.scalars(select(Les.datum).where(Les.academie_code == "KA")))
    assert len(datums) == len(set(datums))


def test_niet_actief_of_geen_trainingsdag_geeft_geen_lessen(c):
    c.put("/api/academies/KA", headers=_h(BEHEERDER),
          json={"trainingsdag": None, "trainingstijd": None, "locatie": None, "actief": True})
    assert set(_maanden(c, "KA").values()) == {0}


def test_lezer_mag_lesvrij_niet_wijzigen(c):
    body = {"academie_code": None, "van": "2026-12-19", "tot": "2027-01-03", "omschrijving": "x"}
    assert c.post("/api/lesvrij", json=body, headers=_h(LEZER)).status_code == 403
    lid = _lesvrij(c).json()["id"]
    assert c.delete(f"/api/lesvrij/{lid}", headers=_h(LEZER)).status_code == 403
    assert len(c.get("/api/lesvrij", headers=_h(LEZER)).json()) == 1


def test_lesvrij_validatie(c):
    assert _lesvrij(c, van="2027-01-03", tot="2026-12-19").status_code == 422  # tot voor van
    assert _lesvrij(c, academie_code="XX").status_code == 404
    assert _lesvrij(c, omschrijving=" ").status_code == 422


def test_lessen_staan_er_ook_zonder_opslaan(c, engine):
    """Na een uitrol: academies met een trainingsdag maar zonder lessen krijgen ze bij het openen."""
    with Session(engine) as s:
        for les in s.scalars(select(Les)):
            s.delete(les)
        s.commit()
    assert _maanden(c, "KA")["2027-03"] == 5


def test_lesvrij_met_lege_academie_is_alle_academies(c):
    assert _lesvrij(c, academie_code="").status_code == 201
    assert c.get("/api/lesvrij", headers=_h(LEZER)).json()[0]["academie_code"] is None
    assert _maanden(c, "SU")["2026-12"] == 1
