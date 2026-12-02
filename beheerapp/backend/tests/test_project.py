"""Projectpagina (GRO-130): voortgang, uren, meerwerk en facturen."""
import pytest
from fastapi.testclient import TestClient
from sqlalchemy.orm import Session

from app.beheer import zet_projectdata
from app.main import maak_app
from app.modellen import Project

from .conftest import principal_header
from .test_ixly import SLEUTEL

MAX = "max@voorbeeld.nl"
BERRY = "berry@voorbeeld.nl"
LEZER = "lezer@voorbeeld.nl"


@pytest.fixture
def c(instellingen, engine, voeg_gebruiker_toe) -> TestClient:
    voeg_gebruiker_toe(MAX, "beheerder")
    voeg_gebruiker_toe(BERRY, "beheerder")
    voeg_gebruiker_toe(LEZER, "lezer")
    instellingen.projectbeheer = MAX
    zet_projectdata(engine)
    return TestClient(maak_app(instellingen, engine=engine))


def _h(email):
    return principal_header(email)


def _project(c, nummer: int) -> dict:
    data = c.get("/api/project", headers=_h(LEZER)).json()
    return next(p for p in data["projecten"] if p["nummer"] == nummer)


def _boek(c, project_id, minuten, **extra):
    body = {"project_id": project_id, "datum": "2026-12-02", "minuten": minuten,
            "omschrijving": "werk", **extra}
    return c.post("/api/project/uren", json=body, headers=_h(MAX))


# --- startdata ----------------------------------------------------------------


def test_projectdata_zet_projecten_en_onderdelen(engine):
    assert zet_projectdata(engine) == {"projecten": 3, "onderdelen": 23}
    assert zet_projectdata(engine) == {"projecten": 0, "onderdelen": 0}
    with Session(engine) as s:
        p3 = s.query(Project).filter_by(nummer=3).one()
        assert p3.zichtbaar is False
        assert p3.basis_minuten == 0
        p2 = s.query(Project).filter_by(nummer=2).one()
        assert p2.zichtbaar is True
        assert p2.basis_minuten == 39 * 60
        assert p2.uurtarief_cent == 7000
        assert [o.code for o in p2.onderdelen][:2] == ["2.1", "2.2"]


# --- rechten --------------------------------------------------------------------


def test_iedereen_met_rol_ziet_het_overzicht(c):
    data = c.get("/api/project", headers=_h(LEZER)).json()
    assert [p["nummer"] for p in data["projecten"]] == [1, 2]
    assert data["rechten"] == {"projectbeheer": False, "akkoorderen": False}
    assert c.get("/api/project", headers=_h(BERRY)).json()["rechten"] == {
        "projectbeheer": False, "akkoorderen": True}
    assert c.get("/api/project", headers=_h(MAX)).json()["rechten"] == {
        "projectbeheer": True, "akkoorderen": False}


def test_alleen_projectbeheer_boekt_en_wijzigt(c):
    p1 = _project(c, 1)
    body = {"project_id": p1["id"], "datum": "2026-12-02", "minuten": 60, "omschrijving": "x"}
    for email in (BERRY, LEZER):
        assert c.post("/api/project/uren", json=body, headers=_h(email)).status_code == 403
        onderdeel = p1["onderdelen"][0]["id"]
        assert c.put(f"/api/project/onderdelen/{onderdeel}", json={"status": "klaar"},
                     headers=_h(email)).status_code == 403
        assert c.post("/api/project/facturen", json={"nummer": "F1", "datum": "2026-12-01",
                      "bedrag": "750", "minuten": 600}, headers=_h(email)).status_code == 403
    assert _boek(c, p1["id"], 60).status_code == 200


def test_uren_in_kwartieren(c):
    p1 = _project(c, 1)
    assert _boek(c, p1["id"], 50).status_code == 422
    assert _boek(c, p1["id"], 0).status_code == 422
    assert _boek(c, p1["id"], 135).status_code == 200


def test_onderdeel_status(c):
    onderdeel = _project(c, 2)["onderdelen"][2]
    assert c.put(f"/api/project/onderdelen/{onderdeel['id']}", json={"status": "klaar"},
                 headers=_h(MAX)).status_code == 200
    assert _project(c, 2)["onderdelen"][2]["status"] == "klaar"
    assert c.put(f"/api/project/onderdelen/{onderdeel['id']}", json={"status": "weg"},
                 headers=_h(MAX)).status_code == 422


# --- meerwerk ---------------------------------------------------------------------


def _meerwerk(c, project_id, geschat=240):
    antwoord = c.post("/api/project/meerwerk", json={
        "project_id": project_id, "titel": "Academies en tarieven", "omschrijving": "GRO-129",
        "geschat_minuten": geschat}, headers=_h(MAX))
    assert antwoord.status_code == 200
    return antwoord.json()["id"]


def test_geaccordeerd_meerwerk_verhoogt_het_maximum(c):
    p2 = _project(c, 2)
    mw = _meerwerk(c, p2["id"])
    assert _project(c, 2)["maximum_minuten"] == 39 * 60
    assert c.post(f"/api/project/meerwerk/{mw}/besluit", json={"akkoord": True},
                  headers=_h(BERRY)).status_code == 200
    p2 = _project(c, 2)
    assert p2["maximum_minuten"] == 39 * 60 + 240
    [meerwerk] = p2["meerwerk"]
    assert meerwerk["status"] == "akkoord"
    assert meerwerk["besloten_door"] == BERRY
    assert meerwerk["besloten_op"] is not None


def test_afgewezen_meerwerk_telt_niet_en_besluit_is_eenmalig(c):
    p2 = _project(c, 2)
    mw = _meerwerk(c, p2["id"])
    c.post(f"/api/project/meerwerk/{mw}/besluit", json={"akkoord": False}, headers=_h(BERRY))
    assert _project(c, 2)["maximum_minuten"] == 39 * 60
    assert c.post(f"/api/project/meerwerk/{mw}/besluit", json={"akkoord": True},
                  headers=_h(BERRY)).status_code == 409


def test_eigen_meerwerk_niet_zelf_akkoorderen(c):
    mw = _meerwerk(c, _project(c, 2)["id"])
    for email in (MAX, LEZER):
        assert c.post(f"/api/project/meerwerk/{mw}/besluit", json={"akkoord": True},
                      headers=_h(email)).status_code == 403


def test_uren_op_meerwerk_wachten_op_akkoord(c):
    p2 = _project(c, 2)
    mw = _meerwerk(c, p2["id"])
    c.post(f"/api/project/meerwerk/{mw}/besluit", json={"akkoord": True}, headers=_h(BERRY))
    regel = _boek(c, p2["id"], 120, meerwerk_id=mw).json()["id"]
    p2 = _project(c, 2)
    assert p2["ter_akkoord_minuten"] == 120
    assert p2["geboekt_minuten"] == 0
    assert c.post(f"/api/project/uren/{regel}/besluit", json={"akkoord": True},
                  headers=_h(BERRY)).status_code == 200
    p2 = _project(c, 2)
    assert p2["ter_akkoord_minuten"] == 0
    assert p2["geboekt_minuten"] == 120


def test_uren_op_voorgesteld_meerwerk_wachten_op_akkoord(c):
    p2 = _project(c, 2)
    mw = _meerwerk(c, p2["id"])
    assert _boek(c, p2["id"], 60, meerwerk_id=mw).status_code == 200
    p2 = _project(c, 2)
    assert (p2["geboekt_minuten"], p2["ter_akkoord_minuten"]) == (0, 60)
    c.post(f"/api/project/meerwerk/{mw}/besluit", json={"akkoord": False}, headers=_h(BERRY))
    assert _boek(c, p2["id"], 60, meerwerk_id=mw).status_code == 409


def test_scope_uren_hebben_geen_akkoord_nodig(c):
    p1 = _project(c, 1)
    regel = _boek(c, p1["id"], 60).json()["id"]
    assert _project(c, 1)["geboekt_minuten"] == 60
    assert c.post(f"/api/project/uren/{regel}/besluit", json={"akkoord": True},
                  headers=_h(BERRY)).status_code == 409


def test_uren_verwijderen(c):
    p1 = _project(c, 1)
    regel = _boek(c, p1["id"], 60).json()["id"]
    assert c.delete(f"/api/project/uren/{regel}", headers=_h(BERRY)).status_code == 403
    assert c.delete(f"/api/project/uren/{regel}", headers=_h(MAX)).status_code == 200
    assert _project(c, 1)["geboekt_minuten"] == 0


# --- bedragen en facturen -----------------------------------------------------------


def test_factureerbaar_wordt_afgetopt_op_het_maximum(c):
    p1 = _project(c, 1)
    _boek(c, p1["id"], 40 * 60)
    p1 = _project(c, 1)
    assert p1["geboekt_minuten"] == 40 * 60
    assert p1["factureerbaar_minuten"] == 36 * 60
    assert p1["boven_maximum_minuten"] == 4 * 60
    assert p1["resterend_minuten"] == 0
    assert p1["factureerbaar_cent"] == 36 * 7000


def test_totalen_met_facturen(c):
    p1, p2 = _project(c, 1), _project(c, 2)
    _boek(c, p1["id"], 10 * 60)
    _boek(c, p2["id"], 5 * 60 + 30)
    for nummer in ("2026-001", "2026-002"):
        assert c.post("/api/project/facturen", json={"nummer": nummer, "datum": "2026-12-01",
                      "bedrag": "350,00", "minuten": 300}, headers=_h(MAX)).status_code == 200
    totaal = c.get("/api/project", headers=_h(LEZER)).json()["totaal"]
    assert totaal["maximum_minuten"] == 75 * 60
    assert totaal["geboekt_minuten"] == 15 * 60 + 30
    assert totaal["factureerbaar_cent"] == 1085_00
    assert totaal["gefactureerd_cent"] == 700_00
    assert totaal["gefactureerd_minuten"] == 600
    assert totaal["nog_te_factureren_cent"] == 385_00
    assert totaal["resterend_minuten"] == 75 * 60 - (15 * 60 + 30)


def test_factuurnummer_uniek_en_bedrag_niet_negatief(c):
    body = {"nummer": "2026-001", "datum": "2026-12-01", "bedrag": "750", "minuten": 600}
    assert c.post("/api/project/facturen", json=body, headers=_h(MAX)).status_code == 200
    assert c.post("/api/project/facturen", json=body, headers=_h(MAX)).status_code == 409
    assert c.post("/api/project/facturen", json={**body, "nummer": "X", "bedrag": "-5"},
                  headers=_h(MAX)).status_code == 422


def test_uurtarief_wijzigen(c):
    p1 = _project(c, 1)
    pad = f"/api/project/{p1['id']}"
    assert c.put(pad, json={"uurtarief": "75,00"}, headers=_h(BERRY)).status_code == 403
    assert c.put(pad, json={"uurtarief": "75,00"}, headers=_h(MAX)).status_code == 200
    assert _project(c, 1)["uurtarief_cent"] == 7500


# --- interne aanroep (agent boekt na akkoord van Max) ------------------------------


def test_intern_uren_boeken(c):
    p2 = _project(c, 2)
    body = {"project_nummer": 2, "datum": "2026-12-02", "minuten": 90,
            "omschrijving": "GRO-130 projectpagina", "ticket": "GRO-130"}
    assert c.post("/api/intern/uren", json=body).status_code == 401
    antwoord = c.post("/api/intern/uren", json=body, headers=SLEUTEL)
    assert antwoord.status_code == 200
    p2 = _project(c, 2)
    assert p2["geboekt_minuten"] == 90
    data = c.get("/api/project", headers=_h(LEZER)).json()
    assert data["urenregels"][0]["ticket"] == "GRO-130"


def test_lege_optionele_velden_zoals_de_frontend_ze_stuurt(c):
    p2 = _project(c, 2)
    assert _boek(c, p2["id"], 60, ticket=None, meerwerk_id=None).status_code == 200
    antwoord = c.post("/api/project/meerwerk", json={"project_id": p2["id"], "titel": "X",
                      "omschrijving": None, "geschat_minuten": 60}, headers=_h(MAX))
    assert antwoord.status_code == 200


# --- wijzigen (vervolg GRO-130) ---------------------------------------------------


def test_urenregel_wijzigen(c):
    p1 = _project(c, 1)
    regel = _boek(c, p1["id"], 60).json()["id"]
    body = {"datum": "2026-12-03", "minuten": 90, "omschrijving": "anders", "ticket": "GRO-101"}
    assert c.put(f"/api/project/uren/{regel}", json=body, headers=_h(BERRY)).status_code == 403
    assert c.put(f"/api/project/uren/{regel}", json=body, headers=_h(MAX)).status_code == 200
    [r] = c.get("/api/project", headers=_h(LEZER)).json()["urenregels"]
    assert (r["datum"], r["minuten"], r["omschrijving"]) == ("2026-12-03", 90, "anders")
    assert r["ticket"] == "GRO-101"
    fout = {**body, "minuten": 50}
    assert c.put(f"/api/project/uren/{regel}", json=fout, headers=_h(MAX)).status_code == 422


def test_geaccordeerde_uren_niet_wijzigen(c):
    p2 = _project(c, 2)
    mw = _meerwerk(c, p2["id"])
    c.post(f"/api/project/meerwerk/{mw}/besluit", json={"akkoord": True}, headers=_h(BERRY))
    regel = _boek(c, p2["id"], 60, meerwerk_id=mw).json()["id"]
    c.post(f"/api/project/uren/{regel}/besluit", json={"akkoord": True}, headers=_h(BERRY))
    body = {"datum": "2026-12-03", "minuten": 120, "omschrijving": "meer"}
    assert c.put(f"/api/project/uren/{regel}", json=body, headers=_h(MAX)).status_code == 409


def test_meerwerk_wijzigen_alleen_zolang_voorgesteld(c):
    mw = _meerwerk(c, _project(c, 2)["id"])
    body = {"titel": "Nieuwe titel", "omschrijving": "uitleg", "geschat_minuten": 300}
    assert c.put(f"/api/project/meerwerk/{mw}", json=body, headers=_h(BERRY)).status_code == 403
    assert c.put(f"/api/project/meerwerk/{mw}", json=body, headers=_h(MAX)).status_code == 200
    [m] = _project(c, 2)["meerwerk"]
    assert (m["titel"], m["geschat_minuten"]) == ("Nieuwe titel", 300)
    c.post(f"/api/project/meerwerk/{mw}/besluit", json={"akkoord": True}, headers=_h(BERRY))
    assert c.put(f"/api/project/meerwerk/{mw}", json=body, headers=_h(MAX)).status_code == 409


def test_intern_meerwerk_voorstellen_en_uren_lezen_en_wijzigen(c):
    body = {"project_nummer": 2, "titel": "Academies", "omschrijving": "GRO-129", "geschat_minuten": 240}
    assert c.post("/api/intern/meerwerk", json=body).status_code == 401
    assert c.post("/api/intern/meerwerk", json=body, headers=SLEUTEL).status_code == 200
    [m] = _project(c, 2)["meerwerk"]
    assert m["status"] == "voorgesteld"

    c.post("/api/intern/uren", json={"project_nummer": 1, "datum": "2026-12-02", "minuten": 60,
                                      "omschrijving": "x", "ticket": "GRO-101"}, headers=SLEUTEL)
    assert c.get("/api/intern/uren").status_code == 401
    [regel] = c.get("/api/intern/uren", headers=SLEUTEL).json()["urenregels"]
    assert (regel["project_nummer"], regel["ticket"], regel["minuten"]) == (1, "GRO-101", 60)
    wijziging = {"datum": "2026-12-02", "minuten": 75, "omschrijving": "x en review", "ticket": "GRO-101"}
    assert c.put(f"/api/intern/uren/{regel['id']}", json=wijziging, headers=SLEUTEL).status_code == 200
    assert _project(c, 1)["geboekt_minuten"] == 75



# --- verborgen projecten en uren verplaatsen ----------------------------------------


def _alle_projecten(c, email):
    return {p["nummer"]: p for p in c.get("/api/project", headers=_h(email)).json()["projecten"]}


def test_verborgen_project_alleen_voor_projectbeheer(c):
    assert set(_alle_projecten(c, LEZER)) == {1, 2}
    assert set(_alle_projecten(c, BERRY)) == {1, 2}
    alle = _alle_projecten(c, MAX)
    assert set(alle) == {1, 2, 3}
    assert alle[3]["zichtbaar"] is False


def test_uren_op_verborgen_project_onzichtbaar_en_buiten_totalen(c):
    p3 = _alle_projecten(c, MAX)[3]
    _boek(c, p3["id"], 120, ticket="GRO-126")
    lezer = c.get("/api/project", headers=_h(LEZER)).json()
    assert lezer["urenregels"] == []
    assert lezer["totaal"]["geboekt_minuten"] == 0
    assert lezer["totaal"]["maximum_minuten"] == 75 * 60
    eigen = c.get("/api/project", headers=_h(MAX)).json()
    assert [r["ticket"] for r in eigen["urenregels"]] == ["GRO-126"]
    assert eigen["totaal"]["geboekt_minuten"] == 0  # totalen = wat Grovia ziet


def test_urenregel_naar_ander_project_verplaatsen(c):
    p2, p3 = _project(c, 2), _alle_projecten(c, MAX)[3]
    regel = _boek(c, p2["id"], 210, ticket="GRO-126").json()["id"]
    body = {"datum": "2026-12-02", "minuten": 210, "omschrijving": "Ixly", "ticket": "GRO-126",
            "project_id": p3["id"]}
    assert c.put(f"/api/project/uren/{regel}", json=body, headers=_h(MAX)).status_code == 200
    assert _project(c, 2)["geboekt_minuten"] == 0
    assert _alle_projecten(c, MAX)[3]["geboekt_minuten"] == 210


def test_urenregel_naar_meerwerk_verplaatsen(c):
    p1 = _project(c, 1)
    regel = _boek(c, p1["id"], 135, ticket="GRO-101").json()["id"]
    mw = _meerwerk(c, p1["id"], geschat=315)
    body = {"datum": "2026-12-01", "minuten": 135, "omschrijving": "Testomgeving", "ticket": "GRO-101",
            "meerwerk_id": mw}
    assert c.put(f"/api/project/uren/{regel}", json=body, headers=_h(MAX)).status_code == 200
    p1 = _project(c, 1)
    assert (p1["geboekt_minuten"], p1["ter_akkoord_minuten"]) == (0, 135)
    # terug naar binnen de scope
    assert c.put(f"/api/project/uren/{regel}", json={**body, "meerwerk_id": None},
                 headers=_h(MAX)).status_code == 200
    assert _project(c, 1)["geboekt_minuten"] == 135


def test_meerwerk_van_ander_project_geweigerd(c):
    p1, p2 = _project(c, 1), _project(c, 2)
    regel = _boek(c, p1["id"], 60).json()["id"]
    mw = _meerwerk(c, p2["id"])
    body = {"datum": "2026-12-01", "minuten": 60, "omschrijving": "x", "meerwerk_id": mw}
    assert c.put(f"/api/project/uren/{regel}", json=body, headers=_h(MAX)).status_code == 422


def test_intern_verplaatsen_op_projectnummer(c):
    c.post("/api/intern/uren", json={"project_nummer": 2, "datum": "2026-12-02", "minuten": 210,
                                      "omschrijving": "Ixly", "ticket": "GRO-126"}, headers=SLEUTEL)
    [regel] = c.get("/api/intern/uren", headers=SLEUTEL).json()["urenregels"]
    body = {"datum": "2026-12-02", "minuten": 210, "omschrijving": "Ixly", "ticket": "GRO-126",
            "project_nummer": 3}
    assert c.put(f"/api/intern/uren/{regel['id']}", json=body, headers=SLEUTEL).status_code == 200
    [regel] = c.get("/api/intern/uren", headers=SLEUTEL).json()["urenregels"]
    assert regel["project_nummer"] == 3
