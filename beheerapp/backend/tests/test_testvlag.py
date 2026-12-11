"""Testvlag: gegevens van test.grovia.nl apart houden (GRO-144, ADR-039)."""

import copy
from datetime import date

import pytest
from fastapi.testclient import TestClient
from pydantic import SecretStr
from sqlalchemy import func, select
from sqlalchemy.orm import Session

from app import academies
from app.beheer import main, verwijder_testdata, zet_startdata
from app.main import maak_app
from app.modellen import (
    Abonnement,
    AbonnementGebeurtenis,
    Betaling,
    IndelingGroep,
    Inschrijving,
    Kind,
    Ouder,
    Pauze,
)
from app.teamindeling import deelnemers_op

from .conftest import principal_header
from .test_abonnementen import MOMENTOPNAME, ORDER

LIVE_SLEUTEL = "wordpress-live-sleutel"
TEST_SLEUTEL = "wordpress-testsite-sleutel"
LIVE = {"X-Grovia-Sleutel": LIVE_SLEUTEL}
TEST = {"X-Grovia-Sleutel": TEST_SLEUTEL}
BEHEERDER = "berry@voorbeeld.nl"
B = principal_header(BEHEERDER)
ABOS = "/api/intern/wordpress/abonnementen"
ORDERS = "/api/intern/wordpress/orders"


@pytest.fixture
def c(instellingen, engine, voeg_gebruiker_toe, monkeypatch) -> TestClient:
    instellingen.wordpress_sleutel = SecretStr(LIVE_SLEUTEL)
    instellingen.wordpress_test_sleutel = SecretStr(TEST_SLEUTEL)
    voeg_gebruiker_toe(BEHEERDER, "beheerder")
    zet_startdata(engine, "2627")
    monkeypatch.setattr(academies, "vandaag", lambda: date(2026, 12, 10))
    return TestClient(maak_app(instellingen, engine=engine))


def _opname(**velden) -> dict:
    opname = copy.deepcopy(MOMENTOPNAME)
    opname.update(velden)
    return opname


def _order(**velden) -> dict:
    order = copy.deepcopy(ORDER)
    order.update(besteld_op="2026-12-05T10:00:00Z", betaald_op="2026-12-05T10:01:00Z", **velden)
    return order


def _stuur(c, sleutel, *opnames):
    r = c.post(ABOS, json={"abonnementen": list(opnames)}, headers=sleutel)
    assert r.status_code == 200 and not r.json()["fouten"], r.text
    return r.json()


def _stuur_order(c, sleutel, order):
    r = c.post(ORDERS, json={"orders": [order]}, headers=sleutel)
    assert r.status_code == 200 and not r.json()["fouten"], r.text


def _vlaggen(engine, model) -> list[bool]:
    with Session(engine) as s:
        return sorted(s.scalars(select(model.test)))


# --- Ontvangen ---------------------------------------------------------------------------------------


def test_testsleutel_zet_de_testvlag(c, engine):
    _stuur(c, TEST, _opname())
    _stuur_order(c, TEST, _order())
    for model in (Ouder, Kind, Abonnement, Betaling, Inschrijving):
        assert _vlaggen(engine, model) == [True], model.__name__


def test_livesleutel_zet_geen_testvlag(c, engine):
    _stuur(c, LIVE, _opname())
    for model in (Ouder, Kind, Abonnement, Betaling):
        assert _vlaggen(engine, model) == [False], model.__name__


def test_zelfde_nummers_op_test_en_live_blijven_apart(c, engine):
    """test.grovia.nl is een kopie van live: zelfde klant, kind-uuid, abonnement- en ordernummer."""
    _stuur(c, LIVE, _opname())
    _stuur(c, TEST, _opname(status="cancelled", gewijzigd_op="2026-12-05T10:00:00+01:00"))
    _stuur_order(c, LIVE, _order())
    _stuur_order(c, TEST, _order(status="cancelled"))
    for model in (Ouder, Kind, Abonnement, Betaling, Inschrijving):
        assert _vlaggen(engine, model) == [False, True], model.__name__
    with Session(engine) as s:
        echt = s.scalar(select(Abonnement).where(Abonnement.test == False))  # noqa: E712
        assert echt.status == "active"  # de opname van test raakte het echte abonnement niet
        assert echt.ouder.test is False and echt.kind.test is False
        echte_order = select(Inschrijving.status).where(Inschrijving.test == False)  # noqa: E712
        assert s.scalar(echte_order) == "processing"


def test_testsleutel_niet_ingesteld_dan_401(instellingen, engine):
    instellingen.wordpress_sleutel = SecretStr(LIVE_SLEUTEL)
    c = TestClient(maak_app(instellingen, engine=engine))
    assert c.post(ABOS, json={"abonnementen": []}, headers=TEST).status_code == 401
    assert c.get("/api/intern/wordpress", headers=TEST).status_code == 401
    assert c.get("/api/intern/wordpress", headers=LIVE).status_code == 200


def test_testsleutel_opent_geen_andere_interne_endpoints(c):
    assert c.get("/api/intern/ping", headers=TEST).status_code == 401


def _pauze(c, sleutel):
    body = {
        "woo_abonnement_id": 1835,
        "academie_code": "SU",
        "kind_naam": "Test Kind",
        "ouder_email": "ouder@voorbeeld.nl",
        "reden": "blessure",
        "van": "2026-12-21",
        "weken": 4,
    }
    return c.post("/api/intern/wordpress/pauze", json=body, headers=sleutel)


def test_pauzes_per_site(c, engine):
    assert _pauze(c, TEST).status_code == 201
    # Zelfde abonnementnummer op live overlapt niet met de testpauze.
    assert _pauze(c, LIVE).status_code == 201
    assert _vlaggen(engine, Pauze) == [False, True]
    live = c.get("/api/intern/wordpress", headers=LIVE).json()["pauzes"]
    test = c.get("/api/intern/wordpress", headers=TEST).json()["pauzes"]
    assert len(live) == 1 and len(test) == 1 and live[0]["id"] != test[0]["id"]


# --- Schermen: standaard alleen echt, met ?test=true alleen test ---------------------------------------


@pytest.fixture
def gemengd(c):
    _stuur(c, LIVE, _opname())
    _stuur(
        c,
        TEST,
        _opname(woo_abonnement_id=1900, kind={"uuid": "uuid-test", "naam": "Testkind Een"},
                academie_code="KA"),
        _opname(woo_abonnement_id=1901, kind={"uuid": "uuid-test-2", "naam": "Testkind Twee"},
                academie_code="KA", betalingen=[]),
    )
    _stuur_order(c, TEST, _order())
    assert _pauze(c, TEST).status_code == 201
    return c


def test_dashboard_telt_standaard_alleen_echt(gemengd):
    echt = gemengd.get("/api/dashboard?maand=2026-12", headers=B).json()
    assert echt["tegels"]["actief"] == 1
    assert echt["tegels"]["actief_per_academie"] == {"SU": 1}
    assert echt["tegels"]["ontvangen"]["totaal_cent"] == 3825  # niet de testorder van € 150
    assert echt["aandacht"]["pauzeaanvragen"] == 0
    test = gemengd.get("/api/dashboard?maand=2026-12&test=true", headers=B).json()
    assert test["tegels"]["actief"] == 2
    assert test["tegels"]["ontvangen"]["totaal_cent"] == 3825 + 15000
    assert test["aandacht"]["pauzeaanvragen"] == 1


def test_financieel_telt_standaard_alleen_echt(gemengd):
    echt = gemengd.get("/api/financieel?maand=2026-12", headers=B).json()
    assert echt["ontvangen_cent"] == 3825
    test = gemengd.get("/api/financieel?maand=2026-12&test=true", headers=B).json()
    assert test["ontvangen_cent"] == 3825 + 15000
    export = gemengd.get("/api/financieel/export?maand=2026-12", headers=B).text
    assert "150,00" not in export


def test_abonnementen_deelnemers_en_pauzes_standaard_alleen_echt(gemengd):
    lijst = gemengd.get("/api/abonnementen", headers=B).json()
    assert [a["woo_abonnement_id"] for a in lijst["abonnementen"]] == [1835]
    test = gemengd.get("/api/abonnementen?test=true", headers=B).json()
    assert sorted(a["woo_abonnement_id"] for a in test["abonnementen"]) == [1900, 1901]
    assert [d["kind"] for d in gemengd.get("/api/deelnemers", headers=B).json()["deelnemers"]] == [
        "Test van Kind"
    ]
    test = gemengd.get("/api/deelnemers?test=true", headers=B).json()["deelnemers"]
    test_kinderen = {d["kind"] for d in test}
    assert test_kinderen == {"Testkind Een", "Testkind Twee", "Test van Kind"}  # laatste: van de testorder
    assert gemengd.get("/api/pauzes", headers=B).json()["open"] == []
    assert len(gemengd.get("/api/pauzes?test=true", headers=B).json()["open"]) == 1


def test_teamindeling_telt_standaard_alleen_echt(gemengd, engine):
    with Session(engine) as s:
        echt = deelnemers_op(s, date(2026, 12, 9), "KA")
        test = deelnemers_op(s, date(2026, 12, 9), "KA", test=True)
    assert echt.deelnemers == []
    assert len(test.deelnemers) == 2


# --- Opruimen -----------------------------------------------------------------------------------------


def test_verwijder_testdata_telt_eerst_en_verwijdert_alleen_test(gemengd, engine):
    with Session(engine) as s:
        testkind = s.scalar(select(Kind.id).where(Kind.test == True))  # noqa: E712
        s.add(IndelingGroep(academie_code="KA", seizoen="2627", kind_id=testkind, groep="#1"))
        s.commit()

    aantallen = verwijder_testdata(engine, uitvoeren=False)
    assert aantallen["abonnement"] == 2
    assert aantallen["betaling"] == 1
    assert aantallen["inschrijving"] == 1
    assert aantallen["pauze"] == 1
    assert aantallen["indeling_groep"] == 1
    assert aantallen["ouder"] == 1
    assert aantallen["abonnement_gebeurtenis"] >= 2
    assert verwijder_testdata(engine, uitvoeren=False) == aantallen  # tellen verwijdert niets

    assert verwijder_testdata(engine, uitvoeren=True) == aantallen
    assert all(n == 0 for n in verwijder_testdata(engine, uitvoeren=False).values())
    with Session(engine) as s:
        for model in (Ouder, Kind, Abonnement, Betaling):
            assert s.scalar(select(func.count()).select_from(model)) == 1, model.__name__
        assert s.scalar(select(func.count()).select_from(AbonnementGebeurtenis)) >= 1
        assert s.scalar(select(func.count()).select_from(Inschrijving)) == 0
    assert gemengd.get("/api/dashboard?maand=2026-12", headers=B).json()["tegels"]["actief"] == 1


def test_verwijder_testdata_commando(gemengd, engine, monkeypatch, capsys):
    monkeypatch.setattr("app.beheer.maak_engine", lambda _i: engine)
    monkeypatch.setattr("app.beheer.haal_instellingen", lambda: None)
    assert main(["verwijder-testdata"]) == 0
    uit = capsys.readouterr().out
    assert "abonnement: 2" in uit and "niets verwijderd" in uit
    assert _vlaggen(engine, Abonnement) == [False, True, True]
    assert main(["verwijder-testdata", "--ja"]) == 0
    assert "verwijderd:" in capsys.readouterr().out
    assert _vlaggen(engine, Abonnement) == [False]
