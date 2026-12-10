"""Scherm Abonnementen en deelnemers (GRO-120)."""

import copy
from datetime import date

import pytest
from fastapi.testclient import TestClient
from pydantic import SecretStr
from sqlalchemy import select
from sqlalchemy.orm import Session

from app import academies
from app.beheer import zet_startdata
from app.main import maak_app
from app.modellen import Pauze

from .conftest import principal_header
from .test_abonnementen import MOMENTOPNAME, ORDER, WP, WP_SLEUTEL

BEHEERDER = "berry@voorbeeld.nl"
LEZER = "lezer@voorbeeld.nl"


@pytest.fixture
def c(instellingen, engine, voeg_gebruiker_toe, monkeypatch) -> TestClient:
    instellingen.wordpress_sleutel = SecretStr(WP_SLEUTEL)
    voeg_gebruiker_toe(BEHEERDER, "beheerder")
    voeg_gebruiker_toe(LEZER, "lezer")
    zet_startdata(engine, "2627")
    monkeypatch.setattr(academies, "vandaag", lambda: date(2026, 12, 10))
    client = TestClient(maak_app(instellingen, engine=engine))
    tweede = copy.deepcopy(MOMENTOPNAME)
    tweede.update(
        woo_abonnement_id=1836,
        academie_code="KA",
        soort="keeper",
        status="on-hold",
        kind={"uuid": "uuid-2", "naam": "Zus van Kind", "geboortedatum": "2014-01-01"},
        betalingen=[],
    )
    andere_ouder = copy.deepcopy(MOMENTOPNAME)
    andere_ouder.update(
        woo_abonnement_id=1837,
        ouder={"woo_klant_id": 88, "voornaam": "Anna", "achternaam": "Andere", "email": "anna@voorbeeld.nl"},
        kind={"uuid": "uuid-3", "naam": "Bob Andere"},
        betalingen=[],
    )
    r = client.post(
        "/api/intern/wordpress/abonnementen",
        json={"abonnementen": [MOMENTOPNAME, tweede, andere_ouder]},
        headers=WP,
    )
    assert r.json()["nieuw"] == 3, r.text
    return client


def _get(c, pad, wie=LEZER):
    r = c.get(pad, headers=principal_header(wie))
    assert r.status_code == 200, r.text
    return r.json()


def _id(c, woo_id: int) -> int:
    return next(
        a["id"] for a in _get(c, "/api/abonnementen")["abonnementen"] if a["woo_abonnement_id"] == woo_id
    )


def test_alleen_met_login(c):
    assert c.get("/api/abonnementen").status_code == 401


def test_lijst_met_tellers_en_filters(c):
    data = _get(c, "/api/abonnementen")
    assert data["tellers"]["alle"] == 3
    assert data["tellers"]["active"] == 2
    assert data["tellers"]["on-hold"] == 1
    eerste = next(a for a in data["abonnementen"] if a["woo_abonnement_id"] == 1835)
    assert eerste["kind"] == "Test van Kind"
    assert eerste["kinderen_op_account"] == 2
    assert eerste["laatste_bedrag_cent"] == 3825

    assert [a["woo_abonnement_id"] for a in _get(c, "/api/abonnementen?academie=KA")["abonnementen"]] == [
        1836
    ]
    assert [a["woo_abonnement_id"] for a in _get(c, "/api/abonnementen?status=on-hold")["abonnementen"]] == [
        1836
    ]
    # Tellers volgen academie en zoekterm, niet de gekozen status.
    assert _get(c, "/api/abonnementen?status=on-hold")["tellers"]["alle"] == 3
    assert _get(c, "/api/abonnementen?academie=SU")["tellers"]["alle"] == 2


def test_zoeken(c):
    assert [a["kind"] for a in _get(c, "/api/abonnementen?q=anna")["abonnementen"]] == ["Bob Andere"]
    assert [a["woo_abonnement_id"] for a in _get(c, "/api/abonnementen?q=%231836")["abonnementen"]] == [1836]
    assert _get(c, "/api/abonnementen?q=zus")["tellers"]["alle"] == 1
    assert c.get("/api/abonnementen?status=raar", headers=principal_header(LEZER)).status_code == 422


def test_detail_met_tijdlijn_en_account(c):
    d = _get(c, f"/api/abonnementen/{_id(c, 1835)}")
    assert d["kind"]["club"] == "Schagen United"
    assert d["ouder"]["email"] == "ouder@voorbeeld.nl"
    assert [b["kind"] for b in d["ook_op_account"]] == ["Zus van Kind"]
    assert [r["soort"] for r in d["tijdlijn"]] == ["betaling", "gebeurtenis"]
    assert d["rechten"] == {"pauzeren": False, "hervatten": False}  # lezer
    assert _get(c, f"/api/abonnementen/{_id(c, 1835)}", BEHEERDER)["rechten"]["pauzeren"] is True
    assert c.get("/api/abonnementen/9999", headers=principal_header(LEZER)).status_code == 404


def test_pauzeren_en_hervatten(c, engine):
    abo = _id(c, 1835)
    pad = f"/api/abonnementen/{abo}"
    body = {"van": "2026-12-14", "weken": 2, "reden": "blessure"}
    assert c.post(f"{pad}/pauze", json=body, headers=principal_header(LEZER)).status_code == 403
    r = c.post(f"{pad}/pauze", json=body, headers=principal_header(BEHEERDER))
    assert r.status_code == 201, r.text
    assert r.json()["pauze"]["gepland"] == {
        "id": r.json()["pauze"]["gepland"]["id"],
        "van": "2026-12-14",
        "tot": "2026-12-27",
    }
    assert r.json()["rechten"] == {"pauzeren": False, "hervatten": True}
    # Dezelfde periode nog eens: overlap.
    assert c.post(f"{pad}/pauze", json=body, headers=principal_header(BEHEERDER)).status_code == 409
    with Session(engine) as s:
        p = s.scalar(select(Pauze))
        assert (p.status, p.besloten_door, p.abonnement_id) == ("goedgekeurd", BEHEERDER, abo)
    # Nog niet begonnen: hervatten trekt de pauze in.
    r = c.post(f"{pad}/hervat", headers=principal_header(BEHEERDER))
    assert r.status_code == 200, r.text
    with Session(engine) as s:
        assert s.scalar(select(Pauze.status)) == "afgewezen"
    assert c.post(f"{pad}/hervat", headers=principal_header(BEHEERDER)).status_code == 409


def test_lopende_pauze_eerder_hervatten(c, engine, monkeypatch):
    abo = _id(c, 1835)
    pad = f"/api/abonnementen/{abo}"
    c.post(
        f"{pad}/pauze",
        json={"van": "2026-12-10", "weken": 4, "reden": "anders"},
        headers=principal_header(BEHEERDER),
    )
    assert (
        next(a for a in _get(c, "/api/abonnementen")["abonnementen"] if a["id"] == abo)["gepauzeerd_tot"]
        == "2027-01-06"
    )
    monkeypatch.setattr(academies, "vandaag", lambda: date(2026, 12, 21))
    r = c.post(f"{pad}/hervat", headers=principal_header(BEHEERDER))
    assert r.status_code == 200, r.text
    with Session(engine) as s:
        p = s.scalar(select(Pauze))
        assert (p.status, p.tot, p.weken) == ("goedgekeurd", date(2026, 12, 20), 2)
    soorten = [r["titel"] for r in r.json()["tijdlijn"] if r["soort"] == "gebeurtenis"]
    assert "Weer actief" in soorten and "Gepauzeerd" in soorten


def test_pauze_niet_in_het_verleden_of_bij_opgezegd(c):
    pad = f"/api/abonnementen/{_id(c, 1835)}/pauze"
    oud = {"van": "2026-12-01", "weken": 2, "reden": "blessure"}
    assert c.post(pad, json=oud, headers=principal_header(BEHEERDER)).status_code == 422
    on_hold = f"/api/abonnementen/{_id(c, 1836)}/pauze"
    nieuw = {"van": "2026-12-14", "weken": 2, "reden": "blessure"}
    assert c.post(on_hold, json=nieuw, headers=principal_header(BEHEERDER)).status_code == 409


def test_deelnemers_met_abonnement_en_losse_inschrijving(c):
    order = copy.deepcopy(ORDER)
    order["ouder"] = {
        "woo_klant_id": 99,
        "voornaam": "Cor",
        "achternaam": "Cyclus",
        "email": "cor@voorbeeld.nl",
    }
    order["regels"][0]["kind"] = {"naam": "Cas Cyclus", "geboortedatum": "2015-03-03"}
    c.post("/api/intern/wordpress/orders", json={"orders": [order]}, headers=WP)
    data = _get(c, "/api/deelnemers")["deelnemers"]
    assert [d["kind"] for d in data] == ["Bob Andere", "Cas Cyclus", "Test van Kind", "Zus van Kind"]
    cas = data[1]
    assert cas["abonnementen"] == [] and cas["laatste_inschrijving"]["inschrijving"] == "cyclus-2"
    assert cas["geboortejaar"] == 2015
    assert [d["kind"] for d in _get(c, "/api/deelnemers?academie=KA")["deelnemers"]] == ["Zus van Kind"]
    assert [d["kind"] for d in _get(c, "/api/deelnemers?q=cor")["deelnemers"]] == ["Cas Cyclus"]
