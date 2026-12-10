"""Teamindeling: wie kan er bij een training zijn (GRO-114)."""
from datetime import date, datetime

import pytest
from sqlalchemy.orm import Session

from app.modellen import Abonnement, Academie, Cyclus, Inschrijving, Kind, Les, Ouder, Pauze, Periode
from app.teamindeling import (
    SEIZOENKAART,
    cyclus_van_inschrijving,
    deelnemers_op,
    dekt_inschrijving,
    eerstvolgende_training,
)
from app.teamindeling import (
    Periode as CyclusPeriode,
)

CYCLI = [
    CyclusPeriode("2627", "C1", date(2026, 9, 1), date(2026, 11, 30)),
    CyclusPeriode("2627", "C2", date(2026, 12, 1), date(2027, 2, 28)),
    CyclusPeriode("2627", "C3", date(2027, 3, 1), date(2027, 5, 31)),
    CyclusPeriode("2728", "C1", date(2027, 9, 1), date(2027, 11, 30)),
]
TRAINING = date(2026, 12, 9)  # in C2 van 2627


# --- rekendeel -------------------------------------------------------------------


@pytest.mark.parametrize("slug, code", [
    ("cyclus-1", "C1"), ("cyclus-2", "C2"), ("Cyclus-3", "C3"), ("cyclus-4", "C4"),
    ("seizoenkaart-inclusief-tenue", SEIZOENKAART), ("seizoenkaart", SEIZOENKAART),
    ("cyclus-9", None), ("strippenkaart-4", None), ("proeftraining", None), ("", None), (None, None),
])
def test_cyclus_van_inschrijving(slug, code):
    assert cyclus_van_inschrijving(slug) == code


def test_cyclusproduct_dekt_alleen_de_eigen_cyclus():
    assert dekt_inschrijving("cyclus-2", date(2026, 11, 15), TRAINING, CYCLI)
    assert not dekt_inschrijving("cyclus-1", date(2026, 8, 15), TRAINING, CYCLI)
    assert not dekt_inschrijving("cyclus-3", date(2026, 11, 15), TRAINING, CYCLI)


def test_cyclusproduct_in_de_zomer_geldt_voor_het_nieuwe_seizoen():
    # C1 van 2627 is op 1 juni 2027 voorbij: de koop hoort bij C1 van 2728.
    assert dekt_inschrijving("cyclus-1", date(2027, 6, 1), date(2027, 9, 8), CYCLI)
    assert not dekt_inschrijving("cyclus-1", date(2027, 6, 1), date(2026, 9, 9), CYCLI)


def test_cyclusproduct_zonder_ingevulde_cyclus_dekt_niets():
    assert not dekt_inschrijving("cyclus-2", date(2027, 6, 1), date(2027, 12, 8), CYCLI)


def test_seizoenkaart_dekt_het_hele_seizoen():
    assert dekt_inschrijving("seizoenkaart", date(2026, 7, 1), date(2026, 9, 2), CYCLI)
    assert dekt_inschrijving("seizoenkaart", date(2026, 7, 1), TRAINING, CYCLI)
    assert dekt_inschrijving("seizoenkaart", date(2026, 7, 1), date(2027, 5, 26), CYCLI)
    assert not dekt_inschrijving("seizoenkaart", date(2026, 7, 1), date(2027, 9, 8), CYCLI)


def test_strippenkaart_en_proeftraining_dekken_niets():
    assert not dekt_inschrijving("strippenkaart-4", date(2026, 11, 15), TRAINING, CYCLI)
    assert not dekt_inschrijving(None, date(2026, 11, 15), TRAINING, CYCLI)


# --- met de database --------------------------------------------------------------


@pytest.fixture
def s(engine):
    with Session(engine) as sessie:
        sessie.add_all([Academie(code="KA", naam="Kolping"), Academie(code="SU", naam="Schagen")])
        ouder = Ouder(voornaam="O", achternaam="T", email="ouder@voorbeeld.nl")
        sessie.add(ouder)
        sessie.flush()
        for nummer in range(1, 7):
            sessie.add(Kind(id=nummer, ouder_id=ouder.id, voornaam=f"Kind{nummer}", achternaam="T"))
        for c in CYCLI:
            sessie.add(Cyclus(academie_code="KA", seizoen=c.seizoen, code=c.code, van=c.van, tot=c.tot))
        sessie.flush()
        yield sessie


_volgnummer = iter(range(1000, 10_000))


def _abonnement(s, kind_id, **velden):
    waarden = dict(kind_id=kind_id, ouder_id=1, academie_code="KA", soort="speler", vorm="maand",
                   status="active", start_op=date(2026, 10, 1), woo_abonnement_id=next(_volgnummer))
    waarden.update(velden)
    abonnement = Abonnement(**waarden)
    s.add(abonnement)
    s.flush()
    return abonnement


def _inschrijving(s, kind_id, slug, **velden):
    nummer = next(_volgnummer)
    waarden = dict(woo_order_id=nummer, woo_regel_id=nummer, ouder_id=1, kind_id=kind_id,
                   academie_code="KA", product="voetbaltraining", inschrijving=slug, soort="keeper",
                   bedrag_cent=10000, status="completed", besteld_op=datetime(2026, 11, 15, 12, 0))
    waarden.update(velden)
    s.add(Inschrijving(**waarden))
    s.flush()


def _kinderen(selectie) -> list[int]:
    return [d.kind_id for d in selectie.deelnemers]


def test_lopend_abonnement_telt_mee(s):
    _abonnement(s, 1)
    _abonnement(s, 2, vorm="jaar", status="pending-cancel", eind_op=date(2026, 12, 31))
    assert _kinderen(deelnemers_op(s, TRAINING, "KA")) == [1, 2]


@pytest.mark.parametrize("velden", [
    {"status": "on-hold"},
    {"status": "cancelled"},
    {"status": "pending"},
    {"status": "pending-cancel", "eind_op": date(2026, 12, 8)},
    {"start_op": date(2026, 12, 10)},
    {"academie_code": "SU"},
])
def test_abonnement_dat_niet_loopt_telt_niet(s, velden):
    _abonnement(s, 1, **velden)
    assert _kinderen(deelnemers_op(s, TRAINING, "KA")) == []


def test_goedgekeurde_pauze_over_de_datum_telt_niet(s):
    gepauzeerd = _abonnement(s, 1)
    oud = _abonnement(s, 2)  # pauze van vóór de koppeling: alleen het WooCommerce-nummer
    afgewezen = _abonnement(s, 3)
    voorbij = _abonnement(s, 4)
    pauze = dict(academie_code="KA", kind_naam="x", ouder_email="o@v.nl", reden="blessure", weken=2)
    s.add_all([
        Pauze(woo_abonnement_id=gepauzeerd.woo_abonnement_id, abonnement_id=gepauzeerd.id,
              status="goedgekeurd", van=date(2026, 12, 1), tot=date(2026, 12, 14), **pauze),
        Pauze(woo_abonnement_id=oud.woo_abonnement_id, status="goedgekeurd",
              van=date(2026, 12, 9), tot=date(2026, 12, 9), **pauze),
        Pauze(woo_abonnement_id=afgewezen.woo_abonnement_id, abonnement_id=afgewezen.id, status="afgewezen",
              van=date(2026, 12, 1), tot=date(2026, 12, 14), **pauze),
        Pauze(woo_abonnement_id=voorbij.woo_abonnement_id, abonnement_id=voorbij.id, status="goedgekeurd",
              van=date(2026, 11, 1), tot=date(2026, 12, 8), **pauze),
    ])
    s.flush()
    assert _kinderen(deelnemers_op(s, TRAINING, "KA")) == [3, 4]


def test_cyclusproducten_en_seizoenkaart(s):
    _inschrijving(s, 1, "cyclus-2")
    _inschrijving(s, 2, "cyclus-1", besteld_op=datetime(2026, 8, 1))
    _inschrijving(s, 3, "seizoenkaart-inclusief-tenue", besteld_op=datetime(2026, 7, 1))
    _inschrijving(s, 4, "cyclus-2", status="pending")
    _inschrijving(s, 5, "cyclus-2", status="refunded")
    _inschrijving(s, 6, "strippenkaart-4")
    assert _kinderen(deelnemers_op(s, TRAINING, "KA")) == [1, 3]


def test_kind_met_abonnement_en_cyclusproduct_staat_er_een_keer(s):
    _abonnement(s, 1)
    _inschrijving(s, 1, "cyclus-2")
    selectie = deelnemers_op(s, TRAINING, "KA")
    assert _kinderen(selectie) == [1]
    assert selectie.deelnemers[0].soort == "speler"  # het abonnement wint
    assert selectie.deelnemers[0].bronnen == ["abonnement:maand", "inschrijving:cyclus-2"]


def test_betaalde_inschrijving_zonder_kind_komt_apart_terug(s):
    _inschrijving(s, None, "cyclus-2", woo_order_id=4242, woo_regel_id=4242)
    selectie = deelnemers_op(s, TRAINING, "KA")
    assert selectie.deelnemers == []
    assert selectie.zonder_kind == [4242]


def test_inactief_kind_telt_niet(s):
    s.get(Kind, 1).actief = False
    _abonnement(s, 1)
    assert _kinderen(deelnemers_op(s, TRAINING, "KA")) == []


def test_eerstvolgende_training_slaat_uitval_over(s):
    periode = Periode(seizoen="2627", maand=date(2026, 12, 1))
    s.add(periode)
    s.flush()
    s.add_all([
        Les(academie_code="KA", datum=date(2026, 12, 2), status="gegeven", periode_id=periode.id),
        Les(academie_code="KA", datum=date(2026, 12, 9), status="uitgevallen", periode_id=periode.id),
        Les(academie_code="KA", datum=date(2026, 12, 16), status="gepland", periode_id=periode.id),
    ])
    s.flush()
    assert eerstvolgende_training(s, "KA", date(2026, 12, 8)) == date(2026, 12, 16)
    assert eerstvolgende_training(s, "KA", date(2026, 12, 17)) is None
    assert eerstvolgende_training(s, "SU", date(2026, 12, 8)) is None
