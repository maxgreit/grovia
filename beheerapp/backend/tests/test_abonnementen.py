"""Abonnementen uit WooCommerce ontvangen (GRO-117)."""

import copy

import pytest
from fastapi.testclient import TestClient
from pydantic import SecretStr
from sqlalchemy import func, select
from sqlalchemy.orm import Session

from app.abonnementen import soort_bij_statuswissel, splits_naam
from app.beheer import zet_startdata
from app.main import maak_app
from app.modellen import Abonnement, AbonnementGebeurtenis, Betaling, Inschrijving, Kind, Ouder, Pauze

WP_SLEUTEL = "wordpress-test-sleutel"
WP = {"X-Grovia-Sleutel": WP_SLEUTEL}
PAD = "/api/intern/wordpress/abonnementen"

MOMENTOPNAME = {
    "woo_abonnement_id": 1835,
    "status": "active",
    "vorm": "maand",
    "academie_code": "SU",
    "soort": "speler",
    "start_op": "2026-12-01",
    "volgende_betaling_op": "2027-01-01",
    "eind_op": "",
    "gewijzigd_op": "2026-12-01T10:00:00+01:00",
    "ouder": {
        "woo_klant_id": 77,
        "voornaam": "Ouder",
        "achternaam": "Test",
        "email": "Ouder@Voorbeeld.nl",
        "telefoon": "",
    },
    "kind": {
        "uuid": "6f1c2a9e-0000-4000-8000-000000000001",
        "naam": "Test van Kind",
        "geboortedatum": "2016-05-04",
        "club": "Schagen United",
        "team": "JO11-1",
    },
    "betalingen": [
        {
            "woo_order_id": 2001,
            "soort": "start",
            "bedrag_cent": 3825,
            "status": "completed",
            "besteld_op": "2026-12-01T09:58:00Z",
            "betaald_op": "2026-12-01T09:59:00Z",
        }
    ],
}


@pytest.fixture
def c(instellingen, engine) -> TestClient:
    instellingen.wordpress_sleutel = SecretStr(WP_SLEUTEL)
    zet_startdata(engine, "2627")
    return TestClient(maak_app(instellingen, engine=engine))


def _opname(**velden) -> dict:
    opname = copy.deepcopy(MOMENTOPNAME)
    opname.update(velden)
    return opname


def _stuur(c, *opnames):
    return c.post(PAD, json={"abonnementen": list(opnames)}, headers=WP)


def _tel(engine, model) -> int:
    with Session(engine) as s:
        return s.scalar(select(func.count()).select_from(model))


def _gebeurtenissen(engine) -> list[str]:
    with Session(engine) as s:
        return list(s.scalars(select(AbonnementGebeurtenis.soort).order_by(AbonnementGebeurtenis.id)))


def test_alleen_met_wordpress_sleutel(c):
    assert c.post(PAD, json={"abonnementen": []}).status_code == 401
    assert c.post(PAD, json={"abonnementen": []}, headers={"X-Grovia-Sleutel": "fout"}).status_code == 401


def test_nieuw_abonnement_met_ouder_kind_en_betaling(c, engine):
    r = _stuur(c, _opname())
    assert r.status_code == 200, r.text
    assert r.json() == {"nieuw": 1, "bijgewerkt": 0, "overgeslagen": 0, "fouten": []}
    with Session(engine) as s:
        abo = s.scalar(select(Abonnement))
        assert (abo.status, abo.academie_code, abo.soort, abo.vorm) == ("active", "SU", "speler", "maand")
        assert abo.eind_op is None
        assert abo.woo_gewijzigd_op.isoformat() == "2026-12-01T09:00:00"  # UTC
        assert abo.ouder.email == "ouder@voorbeeld.nl"
        assert abo.ouder.telefoon is None
        assert (abo.kind.voornaam, abo.kind.achternaam) == ("Test", "van Kind")
        assert abo.kind.ouder_id == abo.ouder_id
        betaling = s.scalar(select(Betaling))
        assert (betaling.bedrag_cent, betaling.korting_cent, betaling.status) == (3825, 0, "completed")
    assert _gebeurtenissen(engine) == ["gestart"]


def test_dezelfde_opname_twee_keer_is_idempotent(c, engine):
    _stuur(c, _opname())
    r = _stuur(c, _opname())
    assert r.json()["bijgewerkt"] == 1
    for model, aantal in ((Ouder, 1), (Kind, 1), (Abonnement, 1), (Betaling, 1)):
        assert _tel(engine, model) == aantal
    assert _gebeurtenissen(engine) == ["gestart"]


def test_oudere_opname_wordt_overgeslagen(c, engine):
    _stuur(c, _opname(status="on-hold", gewijzigd_op="2026-12-05T10:00:00Z"))
    r = _stuur(c, _opname(status="active", gewijzigd_op="2026-12-04T10:00:00Z"))
    assert r.json()["overgeslagen"] == 1
    with Session(engine) as s:
        assert s.scalar(select(Abonnement.status)) == "on-hold"


def test_statuswissels_worden_gebeurtenissen(c, engine):
    _stuur(c, _opname())
    _stuur(c, _opname(status="on-hold", gewijzigd_op="2027-01-01T08:00:00Z"))
    _stuur(c, _opname(status="active", gewijzigd_op="2027-01-03T08:00:00Z"))
    _stuur(c, _opname(status="pending-cancel", gewijzigd_op="2027-01-10T08:00:00Z", eind_op="2027-02-28"))
    assert _gebeurtenissen(engine) == ["gestart", "wacht_op_betaling", "hervat", "opgezegd"]
    with Session(engine) as s:
        laatste = s.scalars(select(AbonnementGebeurtenis).order_by(AbonnementGebeurtenis.id.desc())).first()
        assert (laatste.van_status, laatste.naar_status, laatste.door) == (
            "active",
            "pending-cancel",
            "systeem",
        )


def test_verlenging_betaald_en_mislukt(c, engine):
    _stuur(c, _opname())
    verlenging = {
        "woo_order_id": 2002,
        "soort": "verlenging",
        "bedrag_cent": 5100,
        "korting_cent": 1275,
        "status": "failed",
        "besteld_op": "2027-01-01T05:00:00Z",
    }
    betalingen = [*MOMENTOPNAME["betalingen"], verlenging]
    _stuur(c, _opname(betalingen=betalingen, gewijzigd_op="2027-01-01T05:01:00Z"))
    betaald = {**verlenging, "status": "completed", "betaald_op": "2027-01-04T05:00:00Z"}
    _stuur(c, _opname(betalingen=[*MOMENTOPNAME["betalingen"], betaald], gewijzigd_op="2027-01-04T05:01:00Z"))
    # Nog een keer dezelfde stand: geen tweede "verlengd".
    _stuur(c, _opname(betalingen=[*MOMENTOPNAME["betalingen"], betaald], gewijzigd_op="2027-01-04T05:01:00Z"))
    assert _gebeurtenissen(engine) == ["gestart", "mislukt", "verlengd"]
    with Session(engine) as s:
        b = s.scalar(select(Betaling).where(Betaling.woo_order_id == 2002))
        assert (b.korting_cent, b.status) == (1275, "completed")


def test_bestaande_ouder_zonder_account_op_email(c, engine):
    with Session(engine) as s:
        s.add(Ouder(voornaam="O", achternaam="T", email="ouder@voorbeeld.nl"))
        s.commit()
    _stuur(c, _opname())
    assert _tel(engine, Ouder) == 1
    with Session(engine) as s:
        assert s.scalar(select(Ouder.woo_klant_id)) == 77


def test_twee_abonnementen_zelfde_kind(c, engine):
    _stuur(c, _opname(), _opname(woo_abonnement_id=1836, soort="keeper", betalingen=[]))
    assert _tel(engine, Kind) == 1
    assert _tel(engine, Abonnement) == 2


def test_onbekende_academie_houdt_de_rest_niet_tegen(c, engine):
    r = _stuur(c, _opname(academie_code="XX"), _opname(woo_abonnement_id=1836, betalingen=[]))
    assert r.json()["nieuw"] == 1
    assert r.json()["fouten"] == [{"woo_abonnement_id": 1835, "fout": "academie XX bestaat niet"}]
    assert _tel(engine, Abonnement) == 1


def test_ongeldige_invoer_en_te_grote_portie(c):
    assert _stuur(c, _opname(status="paused")).status_code == 422
    assert _stuur(c, *[_opname(woo_abonnement_id=i) for i in range(1, 52)]).status_code == 422


def test_pauze_wordt_gekoppeld(c, engine):
    from datetime import date

    with Session(engine) as s:
        s.add(
            Pauze(
                woo_abonnement_id=1835,
                academie_code="SU",
                kind_naam="Test van Kind",
                ouder_email="ouder@voorbeeld.nl",
                reden="blessure",
                van=date(2027, 1, 4),
                weken=2,
                tot=date(2027, 1, 17),
                status="aangevraagd",
            )
        )
        s.commit()
    _stuur(c, _opname())
    with Session(engine) as s:
        assert s.scalar(select(Pauze.abonnement_id)) == s.scalar(select(Abonnement.id))


@pytest.mark.parametrize(
    ("van", "naar", "soort"),
    [
        (None, "active", "gestart"),
        (None, "pending", "aangemaakt"),
        ("pending", "active", "gestart"),
        ("on-hold", "active", "hervat"),
        ("pending-cancel", "active", "opzegging_ingetrokken"),
        ("active", "on-hold", "wacht_op_betaling"),
        ("active", "cancelled", "geannuleerd"),
        ("pending-cancel", "expired", "verlopen"),
        ("active", "active", None),
    ],
)
def test_soort_bij_statuswissel(van, naar, soort):
    assert soort_bij_statuswissel(van, naar) == soort


def test_splits_naam():
    assert splits_naam("Jan de Vries") == ("Jan", "de Vries")
    assert splits_naam("Mo") == ("Mo", "")


# --- Losse orders (cyclus, strippenkaart) ---

ORDERS = "/api/intern/wordpress/orders"

ORDER = {
    "woo_order_id": 1500,
    "status": "processing",
    "besteld_op": "2026-09-01T10:00:00Z",
    "betaald_op": "2026-09-01T10:01:00Z",
    "gewijzigd_op": "2026-09-01T10:01:00Z",
    "ouder": MOMENTOPNAME["ouder"],
    "regels": [
        {
            "woo_regel_id": 9001,
            "product": "voetbaltraining-schagen-united",
            "inschrijving": "cyclus-2",
            "academie_code": "SU",
            "soort": "speler",
            "bedrag_cent": 15000,
            "kind": {"naam": "Test van Kind", "geboortedatum": "2016-05-04", "club": "SU", "team": "JO11-1"},
        }
    ],
}


def _order(**velden) -> dict:
    order = copy.deepcopy(ORDER)
    order.update(velden)
    return order


def _stuur_orders(c, *orders):
    return c.post(ORDERS, json={"orders": list(orders)}, headers=WP)


def test_orders_alleen_met_wordpress_sleutel(c):
    assert c.post(ORDERS, json={"orders": []}).status_code == 401


def test_losse_order_wordt_inschrijving(c, engine):
    r = _stuur_orders(c, _order())
    assert r.json() == {"nieuw": 1, "bijgewerkt": 0, "overgeslagen": 0, "fouten": []}
    with Session(engine) as s:
        rij = s.scalar(select(Inschrijving))
        assert (rij.woo_order_id, rij.inschrijving, rij.academie_code, rij.soort) == (
            1500,
            "cyclus-2",
            "SU",
            "speler",
        )
        assert (rij.kind.voornaam, rij.kind.team) == ("Test", "JO11-1")


def test_kind_van_losse_order_krijgt_later_de_uuid(c, engine):
    _stuur_orders(c, _order())
    _stuur(c, _opname())  # abonnement voor hetzelfde kind, nu met uuid uit het profiel
    _stuur_orders(c, _order(woo_order_id=1501, regels=[{**ORDER["regels"][0], "woo_regel_id": 9002}]))
    assert _tel(engine, Kind) == 1
    with Session(engine) as s:
        kind = s.scalar(select(Kind))
        assert kind.wp_uuid == MOMENTOPNAME["kind"]["uuid"]
        assert set(s.scalars(select(Inschrijving.kind_id))) == {kind.id}
        assert s.scalar(select(Abonnement.kind_id)) == kind.id


def test_ander_kind_zelfde_ouder(c, engine):
    ander = {
        **ORDER["regels"][0],
        "woo_regel_id": 9002,
        "kind": {"naam": "Broer van Kind", "geboortedatum": ""},
    }
    _stuur_orders(c, _order(regels=[*ORDER["regels"], ander]))
    assert _tel(engine, Kind) == 2


def test_order_bijwerken_en_regel_verwijderen(c, engine):
    tweede = {**ORDER["regels"][0], "woo_regel_id": 9002, "inschrijving": "cyclus-3"}
    _stuur_orders(c, _order(regels=[*ORDER["regels"], tweede]))
    assert _tel(engine, Inschrijving) == 2
    r = _stuur_orders(c, _order(status="refunded", gewijzigd_op="2026-09-10T10:00:00Z"))
    assert r.json()["bijgewerkt"] == 1
    with Session(engine) as s:
        assert list(s.scalars(select(Inschrijving.status))) == ["refunded"]
    # Oudere stand: overgeslagen.
    assert _stuur_orders(c, _order(gewijzigd_op="2026-09-05T10:00:00Z")).json()["overgeslagen"] == 1


def test_order_zonder_kind_en_academie(c, engine):
    regel = {"woo_regel_id": 9003, "product": "zomerspektakel", "bedrag_cent": 2500}
    assert _stuur_orders(c, _order(regels=[regel])).json()["nieuw"] == 1
    with Session(engine) as s:
        rij = s.scalar(select(Inschrijving))
        assert (rij.kind_id, rij.academie_code, rij.soort) == (None, None, None)


def test_order_met_onbekende_academie(c):
    regel = {**ORDER["regels"][0], "academie_code": "XX"}
    assert _stuur_orders(c, _order(regels=[regel])).json()["fouten"] == [
        {"woo_order_id": 1500, "fout": "academie XX bestaat niet"}
    ]


def test_gast_order_komt_bij_de_ouder_met_account(c, engine):
    _stuur(c, _opname())  # ouder met account 77
    gast = {**MOMENTOPNAME["ouder"], "woo_klant_id": 0, "telefoon": ""}
    assert _stuur_orders(c, _order(ouder=gast)).json()["nieuw"] == 1
    assert _tel(engine, Ouder) == 1
    with Session(engine) as s:
        assert s.scalar(select(Ouder.woo_klant_id)) == 77


def test_abonnement_zonder_uuid(c, engine):
    kind = {k: v for k, v in MOMENTOPNAME["kind"].items() if k != "uuid"}
    assert _stuur(c, _opname(kind=kind)).json()["nieuw"] == 1
    with Session(engine) as s:
        assert s.scalar(select(Kind.wp_uuid)) is None
