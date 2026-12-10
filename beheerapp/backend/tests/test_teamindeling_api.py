"""Pagina Teamindeling: API (GRO-137)."""
from datetime import date, datetime

import pytest
from fastapi.testclient import TestClient
from sqlalchemy.orm import Session

from app import academies
from app.beheer import zet_startdata
from app.main import maak_app
from app.modellen import Inschrijving, IxlyScore, Kind, Les, Ouder, Periode
from app.teamindeling import GEWOGEN_KOLOMMEN

from .conftest import principal_header

BEHEERDER = "berry@voorbeeld.nl"
LEZER = "lezer@voorbeeld.nl"
B = principal_header(BEHEERDER)
L = principal_header(LEZER)


@pytest.fixture
def c(instellingen, engine, voeg_gebruiker_toe, monkeypatch) -> TestClient:
    voeg_gebruiker_toe(BEHEERDER, "beheerder")
    voeg_gebruiker_toe(LEZER, "lezer")
    zet_startdata(engine, "2627")
    monkeypatch.setattr(academies, "vandaag", lambda: date(2026, 12, 8))
    with Session(engine) as s:
        ouder = Ouder(voornaam="O", achternaam="T", email="ouder@voorbeeld.nl")
        s.add(ouder)
        s.flush()
        s.add(Kind(id=1, ouder_id=ouder.id, voornaam="Anna", achternaam="T", geboortedatum=date(2017, 3, 1),
                   club="VV Vooruit", team="JO10-1"))
        s.add(Kind(id=2, ouder_id=ouder.id, voornaam="Bram", achternaam="T"))
        for kind_id, order in [(1, 901), (2, 902)]:
            s.add(Inschrijving(woo_order_id=order, woo_regel_id=order, ouder_id=ouder.id, kind_id=kind_id,
                               academie_code="KA", product="voetbaltraining", inschrijving="cyclus-2",
                               soort="speler", bedrag_cent=10000, status="completed",
                               besteld_op=datetime(2026, 11, 15)))
        s.add(IxlyScore(order_id=901, bron="api", **{k: 7.0 for k in GEWOGEN_KOLOMMEN}))
        periode = s.query(Periode).filter_by(maand=date(2026, 12, 1)).one()
        s.add(Les(academie_code="KA", datum=date(2026, 12, 9), status="gepland", periode_id=periode.id))
        s.commit()
    return TestClient(maak_app(instellingen, engine=engine))


def _richt_in(c):
    instellingen = c.get("/api/teamindeling/instellingen", headers=L).json()
    instellingen["grenzen"] = [{"academie_code": None, "soort": "speler", "geboortejaar": 2016}]
    instellingen["groepsnamen"] = ["C3", "C2"]
    instellingen["wegingen"] = {k: 1.0 for k in GEWOGEN_KOLOMMEN[:9]}
    assert c.put("/api/teamindeling/instellingen", json=instellingen, headers=B).status_code == 200
    a = c.post("/api/teamindeling/KA/cycli", headers=B,
               json={"seizoen": "2627", "code": "C2", "van": "2026-12-01", "tot": "2027-02-28"})
    assert a.status_code == 201


def test_instellingen_tonen_alle_kolommen(c):
    data = c.get("/api/teamindeling/instellingen", headers=L).json()
    assert set(data["wegingen"]) == set(GEWOGEN_KOLOMMEN)


def test_zonder_cycli_een_melding_en_niemand(c):
    data = c.get("/api/teamindeling/KA", headers=L).json()
    assert data["datum"] == "2026-12-09" and data["eerstvolgende"] is True
    assert data["rechten"] == {"wijzigen": False}
    assert any("cyclusperiodes" in m for m in data["meldingen"])
    assert all(not s["rijen"] for s in data["segmenten"])


def test_indeling_voor_de_eerstvolgende_training(c):
    _richt_in(c)
    data = c.get("/api/teamindeling/KA", headers=B).json()
    jong = next(s for s in data["segmenten"] if s["sleutel"] == "jong|speler")
    assert [(r["naam"], r["ranking"], r["voorstel"]) for r in jong["rijen"]] == [("Anna T", 1, "C3")]
    assert [(r["naam"], r["reden"]) for r in data["zonder_indeling"]] == [("Bram T", "nog geen score bekend")]
    assert data["rechten"] == {"wijzigen": True}


def test_andere_datum_en_geen_training(c):
    _richt_in(c)
    assert c.get("/api/teamindeling/KA?datum=2027-03-03", headers=L).json()["datum"] == "2027-03-03"
    assert c.get("/api/teamindeling/SU", headers=L).status_code == 404
    assert c.get("/api/teamindeling/XX", headers=L).status_code == 404


def test_groep_aanpassen_alleen_beheerder(c):
    _richt_in(c)
    body = {"seizoen": "2627", "kind_id": 1, "groep": "C2"}
    assert c.put("/api/teamindeling/KA/groep", json=body, headers=L).status_code == 403
    assert c.put("/api/teamindeling/KA/groep", json=body, headers=B).status_code == 200
    rij = c.get("/api/teamindeling/KA", headers=L).json()["segmenten"][0]["rijen"][0]
    assert (rij["voorstel"], rij["groep"]) == ("C3", "C2")
    assert c.put("/api/teamindeling/KA/groep", json={**body, "kind_id": 99}, headers=B).status_code == 404


def test_export_zonder_ouder_gegevens(c):
    _richt_in(c)
    a = c.get("/api/teamindeling/KA/export", headers=L)
    assert a.status_code == 200 and a.headers["content-type"].startswith("text/csv")
    tekst = a.text
    assert "Anna T" in tekst and "VV Vooruit" in tekst and "Zonder indeling" in tekst
    assert "ouder@voorbeeld.nl" not in tekst and "10000" not in tekst


def test_cycli_beheren(c):
    _richt_in(c)
    url = "/api/teamindeling/KA/cycli"
    overlap = {"seizoen": "2627", "code": "C3", "van": "2027-02-01", "tot": "2027-05-31"}
    assert c.post(url, json=overlap, headers=B).status_code == 409
    dubbel = {"seizoen": "2627", "code": "C2", "van": "2027-06-01", "tot": "2027-06-30"}
    assert c.post(url, json=dubbel, headers=B).status_code == 409
    omgekeerd = {"seizoen": "2627", "code": "C3", "van": "2027-05-31", "tot": "2027-03-01"}
    assert c.post(url, json=omgekeerd, headers=B).status_code == 422
    assert c.post(url, json={**overlap, "van": "2027-03-01"}, headers=L).status_code == 403
    lijst = c.post(url, json={**overlap, "van": "2027-03-01"}, headers=B).json()
    assert [x["code"] for x in lijst] == ["C2", "C3"]
    assert c.delete(f"{url}/{lijst[0]['id']}", headers=B).json()[0]["code"] == "C3"


def test_instellingen_controleren(c):
    data = c.get("/api/teamindeling/instellingen", headers=L).json()
    assert c.put("/api/teamindeling/instellingen", json=data, headers=L).status_code == 403
    fout = {**data, "wegingen": {"Blocks planning": 1}}
    assert c.put("/api/teamindeling/instellingen", json=fout, headers=B).status_code == 422
    dubbel = {**data, "grenzen": [{"soort": "speler", "geboortejaar": 2016, "academie_code": "KA"}] * 2}
    assert c.put("/api/teamindeling/instellingen", json=dubbel, headers=B).status_code == 409
    segment = {**data, "segmenten": [{"academie_code": "KA", "leeftijd": "jong", "soort": "speler",
                                      "namen": "C2a,C2b"}]}
    opgeslagen = c.put("/api/teamindeling/instellingen", json=segment, headers=B).json()
    assert opgeslagen["segmenten"][0]["namen"] == "C2a,C2b"
