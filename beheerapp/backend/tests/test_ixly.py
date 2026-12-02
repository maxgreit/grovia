"""Ixly spiegelen (GRO-126): de Functions sturen een kopie, de endpoints upserten."""
from datetime import date, datetime

from sqlalchemy import select
from sqlalchemy.orm import Session

from app.modellen import IxlyKandidaat, IxlyScore, IxlyTaak

from .conftest import INTERNE_SLEUTEL

SLEUTEL = {"X-Grovia-Sleutel": INTERNE_SLEUTEL}

AANMELDING = {
    "order_id": "1345",
    "candidate_uuid": "cand-1",
    "school_code": "KA",
    "taken": [
        {"naam": "Blocks Game", "assignment_uuid": "as-blocks"},
        {"naam": "Rally Game", "assignment_uuid": "as-rally"},
    ],
}


def _alles(engine, model):
    with Session(engine) as sessie:
        return list(sessie.scalars(select(model)))


# --- toegang -----------------------------------------------------------------


def test_zonder_sleutel_geweigerd(client):
    for pad in ("aanmelding", "status", "scores", "scores-import"):
        assert client.post(f"/api/intern/ixly/{pad}", json={}).status_code == 401


def test_foute_invoer_geeft_422(client):
    antwoord = client.post("/api/intern/ixly/aanmelding", json={"order_id": "abc"}, headers=SLEUTEL)
    assert antwoord.status_code == 422


# --- aanmelding --------------------------------------------------------------


def test_aanmelding_maakt_kandidaat_en_taken(client, engine):
    antwoord = client.post("/api/intern/ixly/aanmelding", json=AANMELDING, headers=SLEUTEL)
    assert antwoord.status_code == 200
    assert antwoord.json() == {"kandidaten": 1, "taken": 2}

    [kandidaat] = _alles(engine, IxlyKandidaat)
    assert (kandidaat.order_id, kandidaat.candidate_uuid, kandidaat.school_code) == (1345, "cand-1", "KA")
    assert kandidaat.af is False
    taken = {t.assignment_uuid: t for t in _alles(engine, IxlyTaak)}
    assert set(taken) == {"as-blocks", "as-rally"}
    assert taken["as-rally"].naam == "Rally Game"
    assert taken["as-rally"].order_id == 1345


def test_aanmelding_zonder_school_code(client, engine):
    body = {**AANMELDING, "school_code": ""}
    assert client.post("/api/intern/ixly/aanmelding", json=body, headers=SLEUTEL).status_code == 200
    [kandidaat] = _alles(engine, IxlyKandidaat)
    assert kandidaat.school_code is None


def test_aanmelding_is_idempotent(client, engine):
    client.post("/api/intern/ixly/aanmelding", json=AANMELDING, headers=SLEUTEL)
    tweede = {**AANMELDING, "school_code": "SU"}
    assert client.post("/api/intern/ixly/aanmelding", json=tweede, headers=SLEUTEL).status_code == 200

    [kandidaat] = _alles(engine, IxlyKandidaat)
    assert kandidaat.school_code == "SU"
    assert len(_alles(engine, IxlyTaak)) == 2


# --- status ------------------------------------------------------------------


def _status(af: bool = True, fout: str | None = None) -> dict:
    order = {
        "order_id": "1345",
        "af": af,
        "completed_at": "2026-07-20" if af else "",
        "taken": [
            {"naam": "Blocks Game", "assignment_uuid": "as-blocks", "state": "completed",
             "completed_at": "2026-07-19T10:00:00+00:00"},
            {"naam": "Rally Game", "assignment_uuid": "as-rally", "state": "completed" if af else "invited",
             "completed_at": "2026-07-20T09:30:00+00:00" if af else ""},
        ],
    }
    if fout:
        order["fout"] = fout
    return {"orders": [order]}


def test_status_werkt_kandidaat_en_taken_bij(client, engine):
    client.post("/api/intern/ixly/aanmelding", json=AANMELDING, headers=SLEUTEL)
    antwoord = client.post("/api/intern/ixly/status", json=_status(), headers=SLEUTEL)
    assert antwoord.status_code == 200
    assert antwoord.json() == {"kandidaten": 1, "taken": 2, "overgeslagen": 0}

    [kandidaat] = _alles(engine, IxlyKandidaat)
    assert kandidaat.af is True
    assert kandidaat.afgerond_op == date(2026, 7, 20)
    taken = {t.assignment_uuid: t for t in _alles(engine, IxlyTaak)}
    assert taken["as-rally"].status == "completed"
    assert taken["as-rally"].afgerond_op == datetime(2026, 7, 20, 9, 30)


def test_status_zonder_eerdere_aanmelding_maakt_rijen(client, engine):
    """Oude orders van vóór het spiegelen komen zo alsnog in de database."""
    client.post("/api/intern/ixly/status", json=_status(af=False), headers=SLEUTEL)
    [kandidaat] = _alles(engine, IxlyKandidaat)
    assert kandidaat.candidate_uuid is None
    assert kandidaat.af is False
    assert kandidaat.afgerond_op is None
    taken = {t.assignment_uuid: t for t in _alles(engine, IxlyTaak)}
    assert taken["as-rally"].afgerond_op is None


def test_status_met_fout_wordt_overgeslagen(client, engine):
    client.post("/api/intern/ixly/aanmelding", json=AANMELDING, headers=SLEUTEL)
    client.post("/api/intern/ixly/status", json=_status(), headers=SLEUTEL)
    leeg = {"orders": [
        {"order_id": "1345", "af": False, "completed_at": "", "taken": [], "fout": "Ixly-fout 502"}
    ]}
    antwoord = client.post("/api/intern/ixly/status", json=leeg, headers=SLEUTEL)
    assert antwoord.json()["overgeslagen"] == 1
    [kandidaat] = _alles(engine, IxlyKandidaat)
    assert kandidaat.af is True  # een storing bij Ixly zet niets terug


# --- scores ------------------------------------------------------------------

SCORES = {
    "resultaten": {
        "1345": {
            "blocks": {"planning": 4.04, "flexibility": 5.89},
            "rally": {"performance": 3.59, "quality": 6.1, "reaction_time": 7.0, "consistence": 5.5,
                      "sustained_attention": 4.4, "response_inhibition": 6.6, "response_to_mistakes": 2.2,
                      "onbekend": 9.9},
            "levels_voltooid": 18,
            "levels_perfect": 9,
        },
        "941": {"blocks": {}, "rally": {}, "levels_voltooid": None, "levels_perfect": None,
                "fout": "Ixly-fout 502"},
    }
}


def test_scores_vertaalt_ixly_sleutels(client, engine):
    antwoord = client.post("/api/intern/ixly/scores", json=SCORES, headers=SLEUTEL)
    assert antwoord.status_code == 200
    assert antwoord.json() == {"scores": 1, "overgeslagen": 1}

    [score] = _alles(engine, IxlyScore)
    assert score.order_id == 1345
    assert score.bron == "api"
    assert score.blocks_planning == 4.04
    assert score.blocks_flexibiliteit == 5.89
    assert score.rally_prestatie == 3.59
    assert score.rally_reactie_op_fouten == 2.2
    assert (score.levels_voltooid, score.levels_perfect) == (18, 9)
    assert score.seizoen is None and score.naam_slug is None
    assert score.opgehaald_op is not None


def test_scores_is_idempotent_per_order(client, engine):
    client.post("/api/intern/ixly/scores", json=SCORES, headers=SLEUTEL)
    nieuw = {"resultaten": {"1345": {"blocks": {"planning": 5.0}, "rally": {},
                                     "levels_voltooid": 20, "levels_perfect": 10}}}
    client.post("/api/intern/ixly/scores", json=nieuw, headers=SLEUTEL)
    [score] = _alles(engine, IxlyScore)
    assert score.blocks_planning == 5.0
    assert score.levels_voltooid == 20


def test_scores_zonder_enige_waarde_wordt_overgeslagen(client, engine):
    leeg = {"resultaten": {
        "1345": {"blocks": {}, "rally": {}, "levels_voltooid": None, "levels_perfect": None}
    }}
    assert client.post("/api/intern/ixly/scores", json=leeg, headers=SLEUTEL).json() == {
        "scores": 0, "overgeslagen": 1}
    assert _alles(engine, IxlyScore) == []


# --- import uit de Sheet -----------------------------------------------------

RIJ = {
    "seizoen": "2026-2027",
    "naam_slug": "kind-a",
    "blocks_planning": "4,5",
    "blocks_flexibiliteit": "",
    "rally_prestatie": 6,
    "levels_voltooid": "12",
    "levels_perfect": "",
    "bron": "handmatig",
    "opgehaald_op": "2026-08-01",
}


def test_import_upsert_op_seizoen_en_slug(client, engine):
    antwoord = client.post("/api/intern/ixly/scores-import", json={"rijen": [RIJ]}, headers=SLEUTEL)
    assert antwoord.status_code == 200
    assert antwoord.json() == {"nieuw": 1, "bijgewerkt": 0}

    tweede = {**RIJ, "blocks_planning": "5.5"}
    antwoord = client.post("/api/intern/ixly/scores-import", json={"rijen": [tweede]}, headers=SLEUTEL)
    assert antwoord.json() == {"nieuw": 0, "bijgewerkt": 1}

    [score] = _alles(engine, IxlyScore)
    assert score.blocks_planning == 5.5
    assert score.blocks_flexibiliteit is None
    assert score.rally_prestatie == 6.0
    assert score.levels_voltooid == 12
    assert score.levels_perfect is None
    assert score.bron == "handmatig"
    assert score.opgehaald_op == datetime(2026, 8, 1)
    assert score.order_id is None


def test_import_onbekende_bron_wordt_import(client, engine):
    client.post("/api/intern/ixly/scores-import", json={"rijen": [{**RIJ, "bron": ""}]}, headers=SLEUTEL)
    [score] = _alles(engine, IxlyScore)
    assert score.bron == "import"


def test_import_zonder_seizoen_of_slug_geweigerd(client):
    antwoord = client.post(
        "/api/intern/ixly/scores-import", json={"rijen": [{**RIJ, "naam_slug": " "}]}, headers=SLEUTEL
    )
    assert antwoord.status_code == 422


def test_import_maximaal_500_rijen(client):
    rijen = [{**RIJ, "naam_slug": f"kind-{i}"} for i in range(501)]
    antwoord = client.post("/api/intern/ixly/scores-import", json={"rijen": rijen}, headers=SLEUTEL)
    assert antwoord.status_code == 422


# --- robuustheid (review) ----------------------------------------------------


def test_een_ongeldige_order_houdt_de_rest_niet_tegen(client, engine):
    body = _status()
    body["orders"].append({"order_id": "geen-getal", "af": True, "taken": []})
    antwoord = client.post("/api/intern/ixly/status", json=body, headers=SLEUTEL)
    assert antwoord.status_code == 200
    assert antwoord.json() == {"kandidaten": 1, "taken": 2, "overgeslagen": 1}


def test_een_ongeldig_scoreresultaat_houdt_de_rest_niet_tegen(client, engine):
    body = {"resultaten": {**SCORES["resultaten"], "x": {"blocks": {"planning": 1}}}}
    antwoord = client.post("/api/intern/ixly/scores", json=body, headers=SLEUTEL)
    assert antwoord.json() == {"scores": 1, "overgeslagen": 2}


def test_onleesbare_tijd_wordt_none(client, engine):
    body = _status()
    body["orders"][0]["taken"][0]["completed_at"] = "gisteren"
    assert client.post("/api/intern/ixly/status", json=body, headers=SLEUTEL).status_code == 200
    taken = {t.assignment_uuid: t for t in _alles(engine, IxlyTaak)}
    assert taken["as-blocks"].afgerond_op is None


def test_afgerond_blijft_afgerond(client, engine):
    client.post("/api/intern/ixly/status", json=_status(), headers=SLEUTEL)
    leeg = _status(af=False)
    for taak in leeg["orders"][0]["taken"]:
        taak["state"], taak["completed_at"] = "", ""
    client.post("/api/intern/ixly/status", json=leeg, headers=SLEUTEL)
    [kandidaat] = _alles(engine, IxlyKandidaat)
    assert kandidaat.af is True
    assert kandidaat.afgerond_op == date(2026, 7, 20)
    taken = {t.assignment_uuid: t for t in _alles(engine, IxlyTaak)}
    assert taken["as-rally"].status == "completed"


def test_import_met_nederlandse_datum(client, engine):
    rij = {**RIJ, "opgehaald_op": "1-8-2026"}
    antwoord = client.post("/api/intern/ixly/scores-import", json={"rijen": [rij]}, headers=SLEUTEL)
    assert antwoord.status_code == 200
    [score] = _alles(engine, IxlyScore)
    assert score.opgehaald_op == datetime(2026, 8, 1)


def test_gelijktijdige_invoer_gaat_niet_verloren(instellingen, tmp_path, monkeypatch):
    """Een tweede schrijver voegt dezelfde order in tussen opzoeken en invoegen."""
    from fastapi.testclient import TestClient
    from sqlalchemy import create_engine

    import app.ixly as ixly
    from app.main import maak_app
    from app.modellen import Base

    engine = create_engine(f"sqlite:///{tmp_path / 'race.sqlite'}")
    Base.metadata.create_all(engine)
    origineel = ixly._kandidaat
    aanroepen = []

    def met_concurrent(sessie, order_id):
        kandidaat = origineel(sessie, order_id)  # opgezocht: bestaat nog niet
        if not aanroepen:
            with engine.begin() as ander:
                ander.execute(IxlyKandidaat.__table__.insert().values(order_id=order_id, af=False))
        aanroepen.append(order_id)
        return kandidaat

    monkeypatch.setattr(ixly, "_kandidaat", met_concurrent)
    client = TestClient(maak_app(instellingen, engine=engine))
    antwoord = client.post("/api/intern/ixly/aanmelding", json=AANMELDING, headers=SLEUTEL)
    assert antwoord.status_code == 200
    assert len(aanroepen) == 2  # één herkansing
    [kandidaat] = _alles(engine, IxlyKandidaat)
    assert (kandidaat.candidate_uuid, kandidaat.school_code) == ("cand-1", "KA")


# --- namen (GRO-128): tijdelijk bij de Ixly-rijen, tot er een kind-tabel is (GRO-127) ---


def test_aanmelding_bewaart_naam_kind(client, engine):
    body = {**AANMELDING, "naam_kind": " Kind Test "}
    client.post("/api/intern/ixly/aanmelding", json=body, headers=SLEUTEL)
    [kandidaat] = _alles(engine, IxlyKandidaat)
    assert kandidaat.naam_kind == "Kind Test"


def test_aanmelding_zonder_naam_wist_bestaande_naam_niet(client, engine):
    client.post("/api/intern/ixly/aanmelding", json={**AANMELDING, "naam_kind": "Kind Test"}, headers=SLEUTEL)
    client.post("/api/intern/ixly/aanmelding", json=AANMELDING, headers=SLEUTEL)
    [kandidaat] = _alles(engine, IxlyKandidaat)
    assert kandidaat.naam_kind == "Kind Test"


def test_import_bewaart_naam_kind(client, engine):
    body = {"rijen": [{**RIJ, "naam_kind": "Kind A"}]}
    client.post("/api/intern/ixly/scores-import", json=body, headers=SLEUTEL)
    [score] = _alles(engine, IxlyScore)
    assert score.naam_kind == "Kind A"
