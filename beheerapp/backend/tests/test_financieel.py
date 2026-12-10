"""Financieel en afdracht per academie (GRO-123)."""

import copy
import csv
import io
from datetime import date

import pytest
from fastapi.testclient import TestClient
from pydantic import SecretStr

from app import academies
from app.beheer import zet_startdata
from app.financieel import excl_btw
from app.main import maak_app

from .conftest import principal_header
from .test_abonnementen import MOMENTOPNAME, ORDER, WP, WP_SLEUTEL

BEHEERDER = "berry@voorbeeld.nl"
LEZER = "lezer@voorbeeld.nl"


def _opname(woo_id: int, uuid: str, **velden) -> dict:
    opname = copy.deepcopy(MOMENTOPNAME)
    opname.update(woo_abonnement_id=woo_id, kind={"uuid": uuid, "naam": f"Kind {woo_id}"}, betalingen=[])
    opname.update(velden)
    return opname


def _post(c, pad: str, body: dict) -> dict:
    r = c.post(pad, json=body, headers=principal_header(BEHEERDER))
    assert r.status_code in (200, 201), r.text
    return r.json()


@pytest.fixture
def c(instellingen, engine, voeg_gebruiker_toe, monkeypatch) -> TestClient:
    instellingen.wordpress_sleutel = SecretStr(WP_SLEUTEL)
    voeg_gebruiker_toe(BEHEERDER, "beheerder")
    voeg_gebruiker_toe(LEZER, "lezer")
    zet_startdata(engine, "2627")
    # Donderdag 10 december 2026; Schagen traint op woensdag.
    monkeypatch.setattr(academies, "vandaag", lambda: date(2026, 12, 10))
    client = TestClient(maak_app(instellingen, engine=engine))
    r = client.put(
        "/api/academies/SU", json={"trainingsdag": 3, "actief": True}, headers=principal_header(BEHEERDER)
    )
    assert r.status_code == 200, r.text
    for vorm, afdracht in (("maand", "5,00"), ("jaar", "4,00")):
        _post(
            client,
            "/api/academies/SU/tarieven",
            {
                "soort": "speler",
                "vorm": vorm,
                "bedrag": "12,75",
                "afdracht": afdracht,
                "geldig_vanaf": "2026-01-01",
            },
        )

    eerste = copy.deepcopy(MOMENTOPNAME)  # 1835: SU, speler, maand, vanaf 1 december
    eerste["betalingen"][0]["korting_cent"] = 1275
    abonnementen = [
        eerste,
        _opname(1836, "uuid-2", academie_code="KA", status="on-hold"),
        _opname(1837, "uuid-3", vorm="jaar", start_op="2026-11-01"),
        _opname(1838, "uuid-4", soort="keeper", start_op="2026-12-01"),  # geen keeperstarief
    ]
    r = client.post("/api/intern/wordpress/abonnementen", json={"abonnementen": abonnementen}, headers=WP)
    assert r.json()["nieuw"] == 4, r.text
    order = copy.deepcopy(ORDER)
    order.update(besteld_op="2026-12-05T10:00:00Z", betaald_op="2026-12-05T10:01:00Z")
    r = client.post("/api/intern/wordpress/orders", json={"orders": [order]}, headers=WP)
    assert r.status_code == 200, r.text
    # 1835 pauzeert 14 t/m 20 december: de training van 16 december telt niet.
    lijst = client.get("/api/abonnementen", headers=principal_header(LEZER)).json()["abonnementen"]
    abo = next(a["id"] for a in lijst if a["woo_abonnement_id"] == 1835)
    _post(client, f"/api/abonnementen/{abo}/pauze", {"van": "2026-12-14", "weken": 1, "reden": "blessure"})
    return client


def _get(c, pad: str) -> dict:
    r = c.get(pad, headers=principal_header(LEZER))
    assert r.status_code == 200, r.text
    return r.json()


def test_alleen_met_login(c):
    assert c.get("/api/financieel").status_code == 401
    assert c.get("/api/financieel/export").status_code == 401


def test_ontvangen_en_korting_per_maand(c):
    d = _get(c, "/api/financieel")
    assert d["maand"] == "2026-12"
    assert d["ontvangen_cent"] == 3825 + 15000
    assert d["ontvangen_excl_btw_cent"] == excl_btw(18825) == 17271
    assert d["korting_cent"] == 1275
    su = next(r for r in d["per_academie"] if r["code"] == "SU")
    assert (su["abonnementen_cent"], su["los_cent"]) == (3825, 15000)
    assert len(d["per_maand"]) == 12
    assert d["per_maand"][-1]["ontvangen_cent"] == 18825
    assert _get(c, "/api/financieel?maand=2026-11")["ontvangen_cent"] == 0
    assert c.get("/api/financieel?maand=2026-13", headers=principal_header(LEZER)).status_code == 422


def test_afdracht_per_training_volgens_het_tarief(c):
    su = next(r for r in _get(c, "/api/financieel")["per_academie"] if r["code"] == "SU")
    # December: 2 en 9 (berekend, voor de kalender) en 16, 23, 30 (uit de kalender).
    assert su["trainingen"] == 5
    assert su["trainingen_berekend"] is True
    # 1835: 4 trainingen (pauze op de 16e) × € 5; 1837 (jaar): 5 × € 4; 1838 (keeper): geen tarief.
    assert su["afdracht_cent"] == 4 * 500 + 5 * 400
    assert su["abonnees"] == 3
    assert su["trainingen_zonder_tarief"] == 5
    # KA heeft geen trainingsdag en 1836 wacht op betaling: geen afdracht.
    ka = next(r for r in _get(c, "/api/financieel")["per_academie"] if r["code"] == "KA")
    assert ka["afdracht_cent"] == 0

    # November: alleen 1837, op 4, 11, 18 en 25 november.
    nov = next(r for r in _get(c, "/api/financieel?maand=2026-11")["per_academie"] if r["code"] == "SU")
    assert (nov["trainingen"], nov["abonnees"], nov["afdracht_cent"]) == (4, 1, 4 * 400)


def test_uitgevallen_training_telt_niet(c):
    lessen = _get(c, "/api/academies/SU/lessen")["maanden"]
    dec = next(m for m in lessen if m["maand"] == "2026-12")
    les = next(les for les in dec["lessen"] if les["datum"] == "2026-12-23")
    r = c.put(
        f"/api/academies/SU/lessen/{les['id']}",
        json={"uitgevallen": True, "reden": "Veld afgekeurd"},
        headers=principal_header(BEHEERDER),
    )
    assert r.status_code == 200, r.text
    su = next(r for r in _get(c, "/api/financieel")["per_academie"] if r["code"] == "SU")
    assert su["trainingen"] == 4
    assert su["afdracht_cent"] == 3 * 500 + 4 * 400


def test_export_opent_in_excel_met_dezelfde_getallen(c):
    r = c.get("/api/financieel/export?maand=2026-12", headers=principal_header(LEZER))
    assert r.status_code == 200
    assert r.headers["content-type"].startswith("text/csv")
    assert "grovia-financieel-2026-12.csv" in r.headers["content-disposition"]
    tekst = r.content.decode("utf-8")
    assert tekst.startswith("﻿")
    rijen = list(csv.reader(io.StringIO(tekst.lstrip("﻿")), delimiter=";"))
    su = next(rij for rij in rijen if rij and rij[0] == "Schagen United Academie" and len(rij) == 11)
    assert su[1] == "188,25"  # ontvangen
    assert su[5] == "12,75"  # korting en verrekening
    assert su[8] == "40,00"  # afdracht
    totaal = next(rij for rij in rijen if rij and rij[0] == "Totaal")
    assert totaal[1] == "188,25" and totaal[8] == "40,00"
    assert su[9:] == ["40,00", "0,00"]  # abonnementen, cycli (nog geen cyclustarief)
    abonnees = [rij for rij in rijen if len(rij) == 7 and rij[1].startswith("#")]
    assert {rij[1]: rij[6] for rij in abonnees} == {"#1835": "20,00", "#1837": "20,00", "#1838": "0,00"}


def test_afdracht_voor_cycli_teruggerekend_naar_trainingen(c):
    # C2 loopt van november t/m januari; de losse order (cyclus-2, speler, SU) is in december betaald.
    _post(
        c,
        "/api/teamindeling/SU/cycli",
        {"seizoen": "2627", "code": "C2", "van": "2026-11-01", "tot": "2027-01-31"},
    )
    _post(
        c,
        "/api/academies/SU/tarieven",
        {
            "soort": "speler",
            "vorm": "cyclus",
            "bedrag": "150",
            "afdracht": "26,00",
            "geldig_vanaf": "2026-01-01",
        },
    )
    per_maand = {}
    for maand in ("2026-11", "2026-12", "2027-01"):
        su = next(r for r in _get(c, f"/api/financieel?maand={maand}")["per_academie"] if r["code"] == "SU")
        per_maand[maand] = su["afdracht_cycli_cent"]
    # 13 woensdagen in C2 (4 in november, 5 in december, 4 in januari): € 2 per training.
    assert per_maand == {"2026-11": 800, "2026-12": 1000, "2027-01": 800}
    assert sum(per_maand.values()) == 2600

    su = next(r for r in _get(c, "/api/financieel")["per_academie"] if r["code"] == "SU")
    assert su["afdracht_abonnementen_cent"] == 4 * 500 + 5 * 400
    assert su["afdracht_cent"] == 4 * 500 + 5 * 400 + 1000
    assert su["abonnees"] == 4

    r = c.get("/api/financieel/export?maand=2026-12", headers=principal_header(LEZER))
    rijen = list(csv.reader(io.StringIO(r.content.decode("utf-8").lstrip("﻿")), delimiter=";"))
    order = next(rij for rij in rijen if len(rij) == 7 and rij[1] == "order #1500")
    assert order[4:] == ["cyclus C2", "5", "10,00"]
