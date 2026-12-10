"""Dashboard met Aandacht nodig (GRO-119)."""

import copy
from datetime import date

import pytest
from fastapi.testclient import TestClient
from pydantic import SecretStr

from app import academies
from app.beheer import zet_startdata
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


@pytest.fixture
def c(instellingen, engine, voeg_gebruiker_toe, monkeypatch) -> TestClient:
    instellingen.wordpress_sleutel = SecretStr(WP_SLEUTEL)
    voeg_gebruiker_toe(BEHEERDER, "beheerder")
    voeg_gebruiker_toe(LEZER, "lezer")
    zet_startdata(engine, "2627")
    monkeypatch.setattr(academies, "vandaag", lambda: date(2026, 12, 10))
    client = TestClient(maak_app(instellingen, engine=engine))
    abonnementen = [
        MOMENTOPNAME,  # 1835: actief SU, betaald op 1 december
        _opname(1836, "uuid-2", academie_code="KA", status="on-hold"),
        _opname(1837, "uuid-3", volgende_betaling_op=""),  # actief zonder volgende incasso
        _opname(1838, "uuid-4", status="pending-cancel", eind_op="2027-01-01"),
        _opname(
            1839,
            "uuid-5",
            status="cancelled",
            start_op="2026-06-01",
            eind_op="2026-10-15",
            volgende_betaling_op="",
        ),
        _opname(
            1840,
            "uuid-6",
            start_op="2026-11-01",
            betalingen=[
                {
                    "woo_order_id": 2101,
                    "soort": "start",
                    "bedrag_cent": 3825,
                    "status": "completed",
                    "besteld_op": "2026-11-01T09:00:00Z",
                    "betaald_op": "2026-11-01T09:01:00Z",
                },
                {
                    "woo_order_id": 2102,
                    "soort": "verlenging",
                    "bedrag_cent": 3825,
                    "status": "failed",
                    "besteld_op": "2026-12-01T09:00:00Z",
                },
            ],
        ),
    ]
    r = client.post("/api/intern/wordpress/abonnementen", json={"abonnementen": abonnementen}, headers=WP)
    assert r.json()["nieuw"] == 6, r.text
    order = copy.deepcopy(ORDER)
    order.update(besteld_op="2026-12-05T10:00:00Z", betaald_op="2026-12-05T10:01:00Z")
    r = client.post("/api/intern/wordpress/orders", json={"orders": [order]}, headers=WP)
    assert r.status_code == 200, r.text
    return client


def _get(c, pad: str) -> dict:
    r = c.get(pad, headers=principal_header(LEZER))
    assert r.status_code == 200, r.text
    return r.json()


def _id(c, woo_id: int) -> int:
    return next(
        a["id"] for a in _get(c, "/api/abonnementen")["abonnementen"] if a["woo_abonnement_id"] == woo_id
    )


def test_alleen_met_login(c):
    assert c.get("/api/dashboard").status_code == 401


def test_tegels_volgen_de_statussen_uit_woocommerce(c):
    d = _get(c, "/api/dashboard")
    t = d["tegels"]
    assert d["maand"] == "2026-12"
    assert t["actief"] == 3  # 1835, 1837, 1840
    assert t["actief_per_academie"] == {"SU": 3}
    assert t["wacht_op_betaling"] == 1
    assert t["loopt_af"] == 1
    assert t["beeindigd"] == 1
    assert t["gepauzeerd"] == 0
    # December: de startbetaling van 1835 plus de losse order; de mislukte verlenging telt niet.
    assert t["ontvangen"] == {"totaal_cent": 3825 + 15000, "abonnementen_cent": 3825, "los_cent": 15000}
    assert _get(c, "/api/dashboard?maand=2026-11")["tegels"]["ontvangen"]["totaal_cent"] == 3825
    assert _get(c, "/api/dashboard?academie=KA")["tegels"]["actief"] == 0
    assert c.get("/api/dashboard?maand=2026-13", headers=principal_header(LEZER)).status_code == 422


def test_abonnementen_per_maand(c):
    reeks = _get(c, "/api/dashboard")["per_maand"]
    assert len(reeks) == 12
    assert reeks[-1]["maand"] == "2026-12"
    per = {m["maand"]: m for m in reeks}
    assert per["2026-06"] == {"maand": "2026-06", "actief": 1, "nieuw": 1, "gestopt": 0}
    assert per["2026-10"]["gestopt"] == 1
    assert per["2026-10"]["actief"] == 0
    assert per["2026-11"]["actief"] == 1
    # December: 1835, 1836, 1837, 1838 nieuw; 1840 liep al.
    assert per["2026-12"] == {"maand": "2026-12", "actief": 5, "nieuw": 4, "gestopt": 0}


def test_aandacht_nodig_linkt_naar_het_abonnement(c):
    # Een pauze die binnen twee weken afloopt, en een open aanvraag van een ouder.
    r = c.post(
        f"/api/abonnementen/{_id(c, 1835)}/pauze",
        json={"van": "2026-12-10", "weken": 1, "reden": "blessure"},
        headers=principal_header(BEHEERDER),
    )
    assert r.status_code == 201, r.text
    r = c.post(
        "/api/lesvrij",
        json={"van": "2026-12-19", "tot": "2027-01-03", "omschrijving": "Kerstvakantie"},
        headers=principal_header(BEHEERDER),
    )
    assert r.status_code in (200, 201), r.text

    d = _get(c, "/api/dashboard")
    assert d["tegels"]["gepauzeerd"] == 1
    items = {(i["soort"], i["woo_abonnement_id"]) for i in d["aandacht"]["items"]}
    assert items == {
        ("incasso", 1836),  # wacht op betaling
        ("incasso", 1840),  # laatste incasso mislukt
        ("pauze", 1835),
        ("geen_incasso", 1837),
    }
    for item in d["aandacht"]["items"]:
        assert (
            _get(c, f"/api/abonnementen/{item['abonnement_id']}")["woo_abonnement_id"]
            == item["woo_abonnement_id"]
        )
    assert [v["omschrijving"] for v in d["aandacht"]["vakanties"]] == ["Kerstvakantie"]
    assert d["aandacht"]["pauzeaanvragen"] == 0

    # Per academie: alleen wat bij die academie hoort.
    ka = _get(c, "/api/dashboard?academie=KA")["aandacht"]["items"]
    assert [(i["soort"], i["woo_abonnement_id"]) for i in ka] == [("incasso", 1836)]
