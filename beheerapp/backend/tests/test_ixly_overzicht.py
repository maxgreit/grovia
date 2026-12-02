"""Ixly-overzicht (GRO-128): alleen zichtbaar voor voorproef-gebruikers."""
import pytest
from fastapi.testclient import TestClient

from app.main import maak_app

from .conftest import principal_header
from .test_ixly import AANMELDING, RIJ, SCORES, SLEUTEL, _status

MAX = "max@voorbeeld.nl"
ANDER = "berry@voorbeeld.nl"


@pytest.fixture
def client_voorproef(instellingen, engine, voeg_gebruiker_toe) -> TestClient:
    voeg_gebruiker_toe(MAX)
    voeg_gebruiker_toe(ANDER)
    instellingen.voorproef_gebruikers = f" {MAX.upper()} , iemand@anders.nl"
    return TestClient(maak_app(instellingen, engine=engine))


def test_voorproef_wordt_gesplitst_en_genormaliseerd(instellingen):
    instellingen.voorproef_gebruikers = " A@x.nl, b@Y.nl ,,"
    assert instellingen.voorproef_emails == {"a@x.nl", "b@y.nl"}


def test_ik_meldt_voorproef(client_voorproef):
    assert client_voorproef.get("/api/ik", headers=principal_header(MAX)).json()["voorproef"] is True
    assert client_voorproef.get("/api/ik", headers=principal_header(ANDER)).json()["voorproef"] is False


def test_overzicht_niet_ingelogd_401(client_voorproef):
    assert client_voorproef.get("/api/ixly/overzicht").status_code == 401


def test_overzicht_zonder_voorproef_404(client_voorproef):
    assert client_voorproef.get("/api/ixly/overzicht", headers=principal_header(ANDER)).status_code == 404


def test_overzicht_leeg(client_voorproef):
    antwoord = client_voorproef.get("/api/ixly/overzicht", headers=principal_header(MAX))
    assert antwoord.status_code == 200
    assert antwoord.json() == {
        "tellingen": {"aanmeldingen": 0, "af": 0, "scores": 0, "scores_per_bron": {}},
        "aanmeldingen": [],
        "scores": [],
    }


def test_overzicht_met_data(client_voorproef):
    c = client_voorproef
    c.post("/api/intern/ixly/aanmelding", json=AANMELDING, headers=SLEUTEL)
    c.post("/api/intern/ixly/status", json=_status(), headers=SLEUTEL)
    c.post("/api/intern/ixly/scores", json=SCORES, headers=SLEUTEL)
    c.post("/api/intern/ixly/scores-import", json={"rijen": [RIJ]}, headers=SLEUTEL)

    data = c.get("/api/ixly/overzicht", headers=principal_header(MAX)).json()
    assert data["tellingen"] == {
        "aanmeldingen": 1, "af": 1, "scores": 2, "scores_per_bron": {"api": 1, "handmatig": 1},
    }
    [aanmelding] = data["aanmeldingen"]
    assert aanmelding["order_id"] == 1345
    assert aanmelding["school_code"] == "KA"
    assert aanmelding["af"] is True
    assert aanmelding["afgerond_op"] == "2026-07-20"
    assert aanmelding["heeft_score"] is True
    assert {t["naam"]: t["status"] for t in aanmelding["taken"]} == {
        "Blocks Game": "completed", "Rally Game": "completed"}

    scores = {s["bron"]: s for s in data["scores"]}
    assert scores["api"]["order_id"] == 1345
    assert scores["api"]["schalen"]["blocks_planning"] == 4.04
    assert scores["handmatig"]["naam_slug"] == "kind-a"
    assert scores["handmatig"]["seizoen"] == "2026-2027"


def test_overzicht_toont_namen(client_voorproef):
    c = client_voorproef
    c.post("/api/intern/ixly/aanmelding", json={**AANMELDING, "naam_kind": "Kind Test"}, headers=SLEUTEL)
    c.post("/api/intern/ixly/scores", json=SCORES, headers=SLEUTEL)
    c.post("/api/intern/ixly/scores-import", json={"rijen": [
        {**RIJ, "naam_kind": "Kind A"},
        {**RIJ, "naam_slug": "nick-v-dalen"},
    ]}, headers=SLEUTEL)

    data = c.get("/api/ixly/overzicht", headers=principal_header(MAX)).json()
    assert data["aanmeldingen"][0]["naam"] == "Kind Test"
    namen = {(s["order_id"], s["naam_slug"]): s["naam"] for s in data["scores"]}
    assert namen[(1345, None)] == "Kind Test"            # API-score: naam van de aanmelding
    assert namen[(None, "kind-a")] == "Kind A"           # import: naam uit de Sheet
    assert namen[(None, "nick-v-dalen")] == "Nick v Dalen"  # geen naam: nette slug


def test_naam_uit_slug():
    from app.ixly import naam_uit_slug

    assert naam_uit_slug("thomas-mulder") == "Thomas Mulder"
    assert naam_uit_slug("julian-van-der-stap") == "Julian van der Stap"
    assert naam_uit_slug("van-dijk") == "Van Dijk"
    assert naam_uit_slug(None) is None
