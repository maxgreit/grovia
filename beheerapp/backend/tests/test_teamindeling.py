"""Teamindeling: wie kan er bij een training zijn (GRO-114)."""
from datetime import date, datetime

import pytest
from sqlalchemy.orm import Session

from app.modellen import (
    Abonnement,
    Academie,
    Betaling,
    Cyclus,
    IndelingGrens,
    IndelingSegment,
    IndelingWeging,
    Inschrijving,
    IxlyScore,
    Kind,
    Les,
    Ouder,
    Pauze,
    Periode,
)
from app.teamindeling import (
    GEWOGEN_KOLOMMEN,
    SEIZOENKAART,
    aantal_groepen,
    bereken_indeling,
    bewaar_groep,
    cyclus_van_inschrijving,
    deel_in,
    deelnemers_op,
    dekt_inschrijving,
    eerstvolgende_training,
    groepsnamen,
    leeftijdsgroep,
    rangschik,
    teamseizoen,
    totaalscore,
    verdeel_groottes,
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


# --- rekenregel (GRO-136), zoals Teams.gs ---------------------------------------------

GELIJK = {kolom: 1.0 for kolom in GEWOGEN_KOLOMMEN[:9]} | {"levels_voltooid": 0.0, "levels_perfect": 0.0}


def _scores(waarde: float, **anders) -> dict:
    return {kolom: waarde for kolom in GEWOGEN_KOLOMMEN} | anders


@pytest.mark.parametrize("datum, seizoen", [
    (date(2026, 12, 9), "2627"), (date(2027, 4, 30), "2627"),
    (date(2027, 5, 1), "2728"), (date(2099, 1, 1), "9899"), (date(2099, 5, 1), "9900"),
])
def test_teamseizoen_met_de_meigrens(datum, seizoen):
    assert teamseizoen(datum) == seizoen


def test_totaalscore_gewogen_en_afgerond():
    assert totaalscore(_scores(6.0, levels_voltooid=40), GELIJK) == 6.0
    wegingen = {"blocks_planning": 1.0, "rally_consistentie": 0.5}
    assert totaalscore(_scores(0, blocks_planning=8, rally_consistentie=5), wegingen) == 7.0


def test_totaalscore_zonder_gewogen_schaal_of_gewicht():
    assert totaalscore(_scores(6.0, rally_kwaliteit=None), GELIJK) is None
    assert totaalscore(_scores(6.0, levels_perfect=None), GELIJK) == 6.0  # weegt niet mee
    assert totaalscore(_scores(6.0), {}) is None


def test_leeftijdsgroep_academie_gaat_voor_algemeen():
    grenzen = {(None, "speler"): 2015, ("KA", "speler"): 2016}
    assert leeftijdsgroep(date(2015, 6, 1), "speler", "SU", grenzen) == "jong"
    assert leeftijdsgroep(date(2015, 6, 1), "speler", "KA", grenzen) == "oud"
    assert leeftijdsgroep(date(2015, 6, 1), "keeper", "KA", grenzen) == ""
    assert leeftijdsgroep(None, "speler", "KA", grenzen) == ""


def test_rangschik_gelijke_score_gelijke_ranking():
    rijen = [{"kind_id": i, "naam": n, "totaalscore": t} for i, (n, t) in enumerate(
        [("Bram", 7.0), ("Anna", 8.0), ("Cas", 7.0), ("Daan", 6.0)])]
    uit = rangschik(rijen)
    assert [(r["naam"], r["ranking"]) for r in uit] == [("Anna", 1), ("Bram", 2), ("Cas", 2), ("Daan", 4)]


def test_verdeling_rest_naar_de_bovenste_groepen():
    assert verdeel_groottes(7, 3) == [3, 2, 2]
    rijen = [{"n": i} for i in range(5)]
    deel_in(rijen, ["#1", "#2"])
    assert [r["voorstel"] for r in rijen] == ["#1", "#1", "#1", "#2", "#2"]
    deel_in(rijen, [])
    assert {r["voorstel"] for r in rijen} == {""}


def test_groepen_genummerd_van_sterk_naar_zwak():
    assert groepsnamen(3) == ["#1", "#2", "#3"]
    aantallen = {(None, "jong", "speler"): 2, ("KA", "jong", "speler"): 4}
    assert aantal_groepen(aantallen, "KA", "jong", "speler") == 4
    assert aantal_groepen(aantallen, "SU", "jong", "speler") == 2
    assert aantal_groepen(aantallen, "SU", "oud", "keeper") == 3  # standaard


@pytest.fixture
def ingericht(s):
    for kolom, gewicht in GELIJK.items():
        s.add(IndelingWeging(kolom=kolom, gewicht=gewicht))
    s.add_all([IndelingGrens(soort="speler", geboortejaar=2016),
               IndelingGrens(soort="keeper", geboortejaar=2014)])
    s.add(IndelingSegment(academie_code=None, leeftijd="jong", soort="speler", aantal=2))
    for nummer, jaar in [(1, 2017), (2, 2017), (3, 2013), (4, None), (5, 2017), (6, 2017)]:
        s.get(Kind, nummer).geboortedatum = date(jaar, 3, 1) if jaar else None
    s.get(Kind, 6).naam_slug = "kind6-t"
    s.flush()
    return s


def _score(s, waarde, **velden):
    bron = velden.pop("bron", "api")
    sleutels = {k: velden.pop(k) for k in ("order_id", "seizoen", "naam_slug") if k in velden}
    s.add(IxlyScore(bron=bron, **sleutels, **_scores(waarde, **velden)))
    s.flush()


def test_indeling_per_segment_met_scores_uit_orders_en_import(ingericht):
    s = ingericht
    _inschrijving(s, 1, "cyclus-2", woo_order_id=501, woo_regel_id=501, soort="speler")
    _score(s, 8.0, order_id=501)
    abonnement = _abonnement(s, 2)
    s.add(Betaling(abonnement_id=abonnement.id, woo_order_id=502, soort="start", bedrag_cent=100,
                   status="completed", besteld_op=datetime(2026, 10, 1)))
    _score(s, 6.0, order_id=502)
    _abonnement(s, 3)
    _inschrijving(s, 3, "cyclus-2", woo_order_id=503, woo_regel_id=503, soort="speler")
    _score(s, 7.0, order_id=503)
    _abonnement(s, 6)
    _score(s, 9.0, seizoen="2627", naam_slug="kind6-t", bron="import")

    indeling = bereken_indeling(s, "KA", TRAINING)

    assert indeling.seizoen == "2627"
    jong = indeling.segmenten["jong|speler"]
    assert [(r["kind_id"], r["ranking"], r["voorstel"]) for r in jong] == [
        (6, 1, "#1"), (1, 2, "#1"), (2, 3, "#2")]
    assert [r["kind_id"] for r in indeling.segmenten["oud|speler"]] == [3]
    assert indeling.zonder_indeling == []


def test_score_van_een_ander_seizoen_telt_niet(ingericht):
    s = ingericht
    _abonnement(s, 1)
    _inschrijving(s, 1, "cyclus-1", woo_order_id=601, woo_regel_id=601, besteld_op=datetime(2026, 3, 1),
                  status="completed")
    _score(s, 8.0, order_id=601)
    _score(s, 8.0, seizoen="2526", naam_slug="kind1-t", bron="import")
    indeling = bereken_indeling(s, "KA", TRAINING)
    assert [(r["kind_id"], r["reden"]) for r in indeling.zonder_indeling] == [(1, "nog geen score bekend")]


def test_redenen_in_zonder_indeling(ingericht):
    s = ingericht
    for kind_id, order in [(1, 701), (4, 704), (5, 705)]:
        _inschrijving(s, kind_id, "cyclus-2", woo_order_id=order, woo_regel_id=order, soort="speler")
    _score(s, 8.0, order_id=701, rally_kwaliteit=None)
    _score(s, 8.0, order_id=704)
    _score(s, 8.0, order_id=705)
    s.query(IndelingGrens).filter_by(soort="speler").delete()
    s.add(IndelingGrens(soort="speler", academie_code="SU", geboortejaar=2016))
    s.get(Kind, 4).geboortedatum = None
    s.flush()
    redenen = {r["kind_id"]: r["reden"] for r in bereken_indeling(s, "KA", TRAINING).zonder_indeling}
    assert redenen == {1: "onvolledige score", 4: "geen geboortejaargrens voor speler",
                       5: "geen geboortejaargrens voor speler"}


def test_handmatige_groep_blijft_staan(ingericht):
    s = ingericht
    _inschrijving(s, 1, "cyclus-2", woo_order_id=801, woo_regel_id=801, soort="speler")
    _score(s, 8.0, order_id=801)
    bewaar_groep(s, "KA", "2627", 1, " #2 ", "berry@voorbeeld.nl")
    s.flush()
    rij = bereken_indeling(s, "KA", TRAINING).segmenten["jong|speler"][0]
    assert (rij["voorstel"], rij["groep"]) == ("#1", "#2")
    # Een nieuw kind erbij verandert de handmatige groep niet.
    _inschrijving(s, 2, "cyclus-2", woo_order_id=802, woo_regel_id=802, soort="speler")
    _score(s, 9.0, order_id=802)
    groepen = {r["kind_id"]: r["groep"] for r in bereken_indeling(s, "KA", TRAINING).segmenten["jong|speler"]}
    assert groepen == {1: "#2", 2: ""}
    bewaar_groep(s, "KA", "2627", 1, "", "berry@voorbeeld.nl")
    s.flush()
    assert bereken_indeling(s, "KA", TRAINING).segmenten["jong|speler"][1]["groep"] == ""


def test_meldingen_zonder_cycli_en_wegingen(s):
    s.query(Cyclus).delete()
    s.flush()
    meldingen = bereken_indeling(s, "KA", TRAINING).meldingen
    assert len(meldingen) == 2
