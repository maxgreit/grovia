"""Pauzeaanvragen (GRO-112): WordPress meldt aan, Grovia beslist in de beheerapp."""

from datetime import date

import pytest
from fastapi.testclient import TestClient
from pydantic import SecretStr

from app import academies
from app.beheer import zet_startdata
from app.main import maak_app

from .conftest import principal_header

WP_SLEUTEL = "wordpress-test-sleutel"
BEHEERDER = "berry@voorbeeld.nl"
LEZER = "lezer@voorbeeld.nl"


@pytest.fixture
def c(instellingen, engine, voeg_gebruiker_toe, monkeypatch) -> TestClient:
    instellingen.wordpress_sleutel = SecretStr(WP_SLEUTEL)
    voeg_gebruiker_toe(BEHEERDER, "beheerder")
    voeg_gebruiker_toe(LEZER, "lezer")
    zet_startdata(engine, "2627")
    monkeypatch.setattr(academies, "vandaag", lambda: date(2026, 12, 8))
    return TestClient(maak_app(instellingen, engine=engine))


WP = {"X-Grovia-Sleutel": WP_SLEUTEL}


def _aanvraag(c, **velden):
    body = {
        "woo_abonnement_id": 1835,
        "academie_code": "SU",
        "kind_naam": "Test Kind",
        "ouder_email": "ouder@voorbeeld.nl",
        "reden": "blessure",
        "toelichting": "Gebroken pols",
        "van": "2026-12-21",
        "weken": 4,
        **velden,
    }
    return c.post("/api/intern/wordpress/pauze", json=body, headers=WP)


def test_aanvraag_vanuit_wordpress(c):
    r = _aanvraag(c)
    assert r.status_code == 201, r.text
    assert r.json()["status"] == "aangevraagd"
    assert r.json()["tot"] == "2027-01-17"
    # Zichtbaar voor Grovia als open aanvraag.
    data = c.get("/api/pauzes", headers=principal_header(LEZER)).json()
    assert [p["kind_naam"] for p in data["open"]] == ["Test Kind"]
    assert data["rechten"] == {"beslissen": False}


def test_aanvraag_alleen_met_wordpress_sleutel(c):
    assert (
        c.post("/api/intern/wordpress/pauze", json={}, headers={"X-Grovia-Sleutel": "fout"}).status_code
        == 401
    )


@pytest.mark.parametrize("weken", [0, 14])
def test_hoogstens_13_weken(c, weken):
    assert _aanvraag(c, weken=weken).status_code == 422


def test_onbekende_reden_of_academie(c):
    assert _aanvraag(c, reden="vakantie").status_code == 422
    assert _aanvraag(c, academie_code="XX").status_code == 404


def test_geen_overlappende_aanvraag(c):
    assert _aanvraag(c).status_code == 201
    assert _aanvraag(c, van="2027-01-04", weken=2).status_code == 409  # valt in de eerste
    assert _aanvraag(c, woo_abonnement_id=9999, van="2027-01-04").status_code == 201  # ander abonnement mag


def test_goedkeuren_met_aangepaste_periode(c):
    pid = _aanvraag(c).json()["id"]
    r = c.put(
        f"/api/pauzes/{pid}",
        headers=principal_header(BEHEERDER),
        json={"besluit": "goedgekeurd", "van": "2026-12-28", "weken": 3, "toelichting": "Beterschap"},
    )
    assert r.status_code == 200, r.text
    assert (r.json()["status"], r.json()["van"], r.json()["tot"]) == (
        "goedgekeurd",
        "2026-12-28",
        "2027-01-17",
    )
    # WordPress krijgt het besluit mee bij de synchronisatie.
    pauzes = c.get("/api/intern/wordpress", headers=WP).json()["pauzes"]
    assert pauzes == [
        {
            "id": pid,
            "woo_abonnement_id": 1835,
            "van": "2026-12-28",
            "tot": "2027-01-17",
            "status": "goedgekeurd",
            "toelichting": "Beterschap",
        }
    ]


def test_afwijzen_en_niet_twee_keer_beslissen(c):
    pid = _aanvraag(c).json()["id"]
    h = principal_header(BEHEERDER)
    assert (
        c.put(
            f"/api/pauzes/{pid}",
            headers=h,
            json={"besluit": "afgewezen", "toelichting": "Te kort van tevoren"},
        ).status_code
        == 200
    )
    assert c.put(f"/api/pauzes/{pid}", headers=h, json={"besluit": "goedgekeurd"}).status_code == 409
    data = c.get("/api/pauzes", headers=h).json()
    assert data["open"] == [] and data["besloten"][0]["status"] == "afgewezen"


def test_lezer_mag_niet_beslissen(c):
    pid = _aanvraag(c).json()["id"]
    assert (
        c.put(
            f"/api/pauzes/{pid}", headers=principal_header(LEZER), json={"besluit": "goedgekeurd"}
        ).status_code
        == 403
    )


def test_goedkeuren_niet_in_het_verleden(c):
    pid = _aanvraag(c).json()["id"]
    r = c.put(
        f"/api/pauzes/{pid}",
        headers=principal_header(BEHEERDER),
        json={"besluit": "goedgekeurd", "van": "2026-11-02"},
    )
    assert r.status_code == 422
