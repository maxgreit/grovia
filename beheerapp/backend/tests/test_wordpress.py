"""Lessen en tarieven voor WordPress (GRO-132): eigen sleutel, alleen wat doorgaat."""
from datetime import date

import pytest
from fastapi.testclient import TestClient
from pydantic import SecretStr

from app import academies
from app.beheer import zet_startdata
from app.main import maak_app

from .conftest import INTERNE_SLEUTEL, principal_header

WP_SLEUTEL = "wordpress-test-sleutel"
BEHEERDER = "berry@voorbeeld.nl"
VANDAAG = date(2026, 12, 8)


@pytest.fixture
def c(instellingen, engine, voeg_gebruiker_toe, monkeypatch) -> TestClient:
    instellingen.wordpress_sleutel = SecretStr(WP_SLEUTEL)
    voeg_gebruiker_toe(BEHEERDER, "beheerder")
    zet_startdata(engine, "2627")
    monkeypatch.setattr(academies, "vandaag", lambda: VANDAAG)
    client = TestClient(maak_app(instellingen, engine=engine))
    h = principal_header(BEHEERDER)
    client.put("/api/academies/KA", headers=h,
               json={"trainingsdag": 3, "trainingstijd": "18:00", "locatie": None, "actief": True})
    for soort, vorm, bedrag in (("speler", "maand", "12,75"), ("keeper", "maand", "14,75"),
                                ("speler", "jaar", "11,50"), ("speler", "maand", "13,25")):
        vanaf = "2027-08-01" if bedrag == "13,25" else "2026-12-01"
        r = client.post("/api/academies/KA/tarieven", headers=h, json={
            "soort": soort, "vorm": vorm, "bedrag": bedrag, "afdracht": "1,50", "geldig_vanaf": vanaf})
        assert r.status_code == 201, r.text
    return client


def _haal(c, sleutel=WP_SLEUTEL):
    return c.get("/api/intern/wordpress", headers={"X-Grovia-Sleutel": sleutel} if sleutel else {})


def test_sleutel_verplicht_en_alleen_de_wordpress_sleutel(c):
    assert _haal(c, None).status_code == 401
    assert _haal(c, "fout").status_code == 401
    assert _haal(c, INTERNE_SLEUTEL).status_code == 401  # de sleutel van de Functions telt hier niet
    assert _haal(c).status_code == 200


def test_zonder_ingestelde_sleutel_geen_toegang(instellingen, engine):
    instellingen.wordpress_sleutel = None
    client = TestClient(maak_app(instellingen, engine=engine))
    assert client.get("/api/intern/wordpress", headers={"X-Grovia-Sleutel": ""}).status_code == 401


def test_wordpress_sleutel_opent_geen_andere_interne_endpoints(c):
    assert c.get("/api/intern/ping", headers={"X-Grovia-Sleutel": WP_SLEUTEL}).status_code == 401


def test_lessen_die_doorgaan(c):
    lessen = _haal(c).json()["lessen"]
    assert lessen["KA"][:4] == ["2026-12-09", "2026-12-16", "2026-12-23", "2026-12-30"]
    assert not any(d.startswith("2027-07") for d in lessen["KA"])  # zomerstop
    assert "SU" not in lessen or lessen["SU"] == []  # geen trainingsdag: geen lessen


def test_vervallen_les_en_lesvrij_niet_mee(c):
    h = principal_header(BEHEERDER)
    les = next(les for m in c.get("/api/academies/KA/lessen", headers=h).json()["maanden"]
               for les in m["lessen"] if les["datum"] == "2027-02-03")
    c.put(f"/api/academies/KA/lessen/{les['id']}", headers=h, json={"uitgevallen": True, "reden": "x"})
    c.post("/api/lesvrij", headers=h, json={"academie_code": None, "van": "2026-12-19", "tot": "2027-01-03",
                                             "omschrijving": "Kerst"})
    lessen = _haal(c).json()["lessen"]["KA"]
    assert "2027-02-03" not in lessen
    assert "2026-12-23" not in lessen and "2026-12-16" in lessen


def test_tarieven_van_vandaag_per_soort_en_vorm(c):
    data = _haal(c).json()
    assert data["tarieven"]["KA"] == {"speler": 1275, "keeper": 1475}  # 13,25 gaat pas in augustus in
    assert data["jaartarieven"]["KA"] == {"speler": 1150}
    assert "SU" not in data["tarieven"]  # nog geen tarief: WordPress houdt daar zijn startwaarde
    assert data["gemaakt_op"].startswith("20")


def test_uitgevallen_lessen_met_reden(c):
    h = principal_header(BEHEERDER)
    les = next(les for m in c.get("/api/academies/KA/lessen", headers=h).json()["maanden"]
               for les in m["lessen"] if les["datum"] == "2026-12-16")
    c.put(f"/api/academies/KA/lessen/{les['id']}", headers=h,
          json={"uitgevallen": True, "reden": "Veld afgekeurd"})
    data = _haal(c).json()
    assert data["uitgevallen"]["KA"] == {"2026-12-16": "Veld afgekeurd"}
    assert "2026-12-16" not in data["lessen"]["KA"]
