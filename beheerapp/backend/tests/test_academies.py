"""Academies en tarieven beheren (GRO-129)."""
from datetime import date

import pytest
from fastapi.testclient import TestClient
from sqlalchemy.orm import Session

from app import academies
from app.beheer import zet_startdata
from app.main import maak_app
from app.modellen import Tarief

from .conftest import principal_header

BEHEERDER = "berry@voorbeeld.nl"
LEZER = "lezer@voorbeeld.nl"
VANDAAG = date(2026, 12, 8)


@pytest.fixture
def c(instellingen, engine, voeg_gebruiker_toe, monkeypatch) -> TestClient:
    voeg_gebruiker_toe(BEHEERDER, "beheerder")
    voeg_gebruiker_toe(LEZER, "lezer")
    zet_startdata(engine, "2627")
    monkeypatch.setattr(academies, "vandaag", lambda: VANDAAG)
    return TestClient(maak_app(instellingen, engine=engine))


def _h(email):
    return principal_header(email)


def _tarief(c, code="KA", wie=BEHEERDER, **velden):
    body = {"soort": "speler", "vorm": "maand", "bedrag": "12,75", "afdracht": "1,50",
            "geldig_vanaf": "2026-12-01", **velden}
    return c.post(f"/api/academies/{code}/tarieven", json=body, headers=_h(wie))


def _academie(c, code):
    data = c.get("/api/academies", headers=_h(LEZER)).json()
    return next(a for a in data["academies"] if a["code"] == code)


# --- academie --------------------------------------------------------------------


def test_iedereen_met_rol_ziet_de_academies(c):
    data = c.get("/api/academies", headers=_h(LEZER)).json()
    assert [a["code"] for a in data["academies"]] == ["KA", "MM", "SU", "SVW"]
    assert data["rechten"] == {"wijzigen": False}
    assert c.get("/api/academies", headers=_h(BEHEERDER)).json()["rechten"] == {"wijzigen": True}
    assert c.get("/api/academies").status_code == 401


def test_beheerder_wijzigt_academie(c):
    body = {"trainingsdag": 3, "trainingstijd": "18:00", "locatie": "Sportpark Kolping", "actief": True}
    r = c.put("/api/academies/KA", json=body, headers=_h(BEHEERDER))
    assert r.status_code == 200, r.text
    ka = _academie(c, "KA")
    assert (ka["trainingsdag"], ka["trainingstijd"], ka["locatie"], ka["actief"]) == (
        3, "18:00", "Sportpark Kolping", True)

    r = c.put("/api/academies/KA", json={**body, "trainingsdag": None, "trainingstijd": None,
                                          "locatie": "  ", "actief": False}, headers=_h(BEHEERDER))
    assert r.status_code == 200
    ka = _academie(c, "KA")
    assert (ka["trainingsdag"], ka["trainingstijd"], ka["locatie"], ka["actief"]) == (None, None, None, False)


def test_lezer_mag_niet_wijzigen(c):
    body = {"trainingsdag": 3, "trainingstijd": "18:00", "locatie": "x", "actief": True}
    assert c.put("/api/academies/KA", json=body, headers=_h(LEZER)).status_code == 403
    assert _tarief(c, wie=LEZER).status_code == 403
    tid = _tarief(c, geldig_vanaf="2027-01-01").json()["id"]
    assert c.delete(f"/api/academies/KA/tarieven/{tid}", headers=_h(LEZER)).status_code == 403


@pytest.mark.parametrize("dag", [0, 8])
def test_trainingsdag_tussen_1_en_7(c, dag):
    body = {"trainingsdag": dag, "trainingstijd": None, "locatie": None, "actief": True}
    assert c.put("/api/academies/KA", json=body, headers=_h(BEHEERDER)).status_code == 422


def test_onbekende_academie(c):
    body = {"trainingsdag": 1, "trainingstijd": None, "locatie": None, "actief": True}
    assert c.put("/api/academies/XX", json=body, headers=_h(BEHEERDER)).status_code == 404
    assert _tarief(c, code="XX").status_code == 404


# --- tarieven --------------------------------------------------------------------


def test_euro_met_komma_wordt_centen(c, engine):
    r = _tarief(c, bedrag="45,50", afdracht="1,5")
    assert r.status_code == 201, r.text
    with Session(engine) as s:
        t = s.get(Tarief, r.json()["id"])
        assert (t.bedrag_cent, t.afdracht_cent, t.vorm) == (4550, 150, "maand")


@pytest.mark.parametrize("veld", ["bedrag", "afdracht"])
def test_negatief_bedrag_geweigerd(c, veld):
    assert _tarief(c, **{veld: "-1,00"}).status_code == 422


def test_onbekende_soort_of_vorm_geweigerd(c):
    assert _tarief(c, soort="trainer").status_code == 422
    assert _tarief(c, vorm="week").status_code == 422


def test_nieuw_tarief_overschrijft_historie_niet(c):
    assert _tarief(c, bedrag="12,75", geldig_vanaf="2026-09-01").status_code == 201
    assert _tarief(c, bedrag="13,25", geldig_vanaf="2027-01-01").status_code == 201
    tarieven = _academie(c, "KA")["tarieven"]
    assert [(t["geldig_vanaf"], t["bedrag_cent"]) for t in tarieven] == [
        ("2027-01-01", 1325), ("2026-09-01", 1275)]
    assert [t["geldt_nu"] for t in tarieven] == [False, True]
    # Zelfde soort, vorm en ingangsdatum nog eens: geen overschrijving maar een fout.
    assert _tarief(c, bedrag="99", geldig_vanaf="2026-09-01").status_code == 409


def test_geldt_nu_per_soort_en_vorm(c):
    _tarief(c, soort="speler", vorm="maand", bedrag="12,75", geldig_vanaf="2026-09-01")
    _tarief(c, soort="keeper", vorm="maand", bedrag="14,75", geldig_vanaf="2026-09-01")
    _tarief(c, soort="speler", vorm="jaar", bedrag="11,50", geldig_vanaf="2026-09-01")
    tarieven = _academie(c, "KA")["tarieven"]
    assert all(t["geldt_nu"] for t in tarieven)
    assert {(t["soort"], t["vorm"]) for t in tarieven} == {
        ("speler", "maand"), ("keeper", "maand"), ("speler", "jaar")}


def test_ingegaan_tarief_niet_verwijderen_toekomstig_wel(c):
    oud = _tarief(c, geldig_vanaf="2026-12-08").json()["id"]  # vandaag: al ingegaan
    nieuw = _tarief(c, geldig_vanaf="2026-12-09").json()["id"]
    assert c.delete(f"/api/academies/KA/tarieven/{oud}", headers=_h(BEHEERDER)).status_code == 409
    assert c.delete(f"/api/academies/KA/tarieven/{nieuw}", headers=_h(BEHEERDER)).status_code == 200
    assert [t["id"] for t in _academie(c, "KA")["tarieven"]] == [oud]


def test_tarief_van_andere_academie_niet_verwijderen(c):
    tid = _tarief(c, code="KA", geldig_vanaf="2027-01-01").json()["id"]
    assert c.delete(f"/api/academies/SU/tarieven/{tid}", headers=_h(BEHEERDER)).status_code == 404


def test_te_groot_bedrag_geweigerd(c):
    assert _tarief(c, bedrag="1000,01").status_code == 422
    assert _tarief(c, bedrag="1000,00").status_code == 201


def test_geldig_op_per_vorm(engine):
    zet_startdata(engine, "2627")
    with Session(engine) as s:
        s.add_all([
            Tarief(academie_code="KA", soort="speler", vorm="maand", bedrag_cent=1275, afdracht_cent=150,
                   geldig_vanaf=date(2026, 9, 1)),
            Tarief(academie_code="KA", soort="speler", vorm="jaar", bedrag_cent=1150, afdracht_cent=150,
                   geldig_vanaf=date(2026, 9, 1)),
        ])
        s.commit()
        assert Tarief.geldig_op(s, "KA", "speler", VANDAAG).bedrag_cent == 1275
        assert Tarief.geldig_op(s, "KA", "speler", VANDAAG, vorm="jaar").bedrag_cent == 1150
        assert Tarief.geldig_op(s, "KA", "speler", VANDAAG, vorm="los") is None
