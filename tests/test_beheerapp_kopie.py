"""
Tests voor grovia_shared.beheerapp (GRO-126): de Functions sturen een kopie van de
Ixly-data naar de beheerapp. Best effort: een fout mag het antwoord nooit veranderen.
"""
import json
import os
import sys
from unittest.mock import MagicMock, patch

import requests

sys.path.insert(0, os.path.join(os.path.dirname(__file__), '..'))
from conftest import laad_function_module  # noqa: E402
from grovia_shared import beheerapp  # noqa: E402

AAN = {"BEHEERAPP_URL": "https://beheer.voorbeeld", "BEHEERAPP_SLEUTEL": "test-sleutel"}


# --- de helper ---------------------------------------------------------------

@patch.dict(os.environ, AAN)
@patch("grovia_shared.beheerapp.requests.post")
def test_stuurt_post_met_sleutel(mock_post):
    mock_post.return_value = MagicMock(status_code=200)
    assert beheerapp.stuur_kopie("status", {"orders": []}) is True
    url = mock_post.call_args.args[0]
    kwargs = mock_post.call_args.kwargs
    assert url == "https://beheer.voorbeeld/api/intern/ixly/status"
    assert kwargs["headers"]["X-Grovia-Sleutel"] == "test-sleutel"
    assert kwargs["json"] == {"orders": []}
    assert kwargs["timeout"]


@patch.dict(os.environ, {**AAN, "BEHEERAPP_URL": "https://beheer.voorbeeld/"})
@patch("grovia_shared.beheerapp.requests.post")
def test_slash_aan_het_eind_van_de_url(mock_post):
    mock_post.return_value = MagicMock(status_code=200)
    beheerapp.stuur_kopie("scores", {})
    assert mock_post.call_args.args[0] == "https://beheer.voorbeeld/api/intern/ixly/scores"


@patch.dict(os.environ, {"BEHEERAPP_URL": "", "BEHEERAPP_SLEUTEL": ""})
@patch("grovia_shared.beheerapp.requests.post")
def test_niet_ingesteld_doet_niets(mock_post):
    assert beheerapp.stuur_kopie("status", {}) is False
    mock_post.assert_not_called()


@patch.dict(os.environ, AAN)
@patch("grovia_shared.beheerapp.requests.post", side_effect=requests.ConnectionError("weg"))
def test_verbindingsfout_wordt_ingeslikt(_mock_post):
    assert beheerapp.stuur_kopie("status", {}) is False


@patch.dict(os.environ, AAN)
@patch("grovia_shared.beheerapp.requests.post")
def test_foutstatus_geeft_false(mock_post):
    mock_post.return_value = MagicMock(status_code=500)
    assert beheerapp.stuur_kopie("status", {}) is False


@patch.dict(os.environ, AAN)
@patch("grovia_shared.beheerapp.requests.post", side_effect=ValueError("onverwacht"))
def test_elke_fout_wordt_ingeslikt(_mock_post):
    assert beheerapp.stuur_kopie("status", {}) is False


# --- de Functions roepen hem aan, en hun antwoord verandert niet ---------------

status = laad_function_module('ixly-status')
scores = laad_function_module('ixly-scores')
aanmelding = laad_function_module('ixly-aanmelding')


def _verzoek(body: dict) -> MagicMock:
    verzoek = MagicMock()
    verzoek.get_json.return_value = body
    return verzoek


REFS = [
    {"naam": "Blocks Game", "assignment_uuid": "a-blocks"},
    {"naam": "Rally Game", "assignment_uuid": "a-rally"},
]
DETAILS = [
    {"naam": "Blocks Game", "login_url": "", "state": "completed", "completed_at": "2026-07-19T10:00:00Z"},
    {"naam": "Rally Game", "login_url": "", "state": "completed", "completed_at": "2026-07-20T10:00:00Z"},
]


@patch.object(status.ixly_api, "haal_taken_details", return_value=DETAILS)
@patch.object(status.ixly_api, "haal_alle_tokens", return_value=["t"])
@patch.object(status.beheerapp, "stuur_kopie", side_effect=RuntimeError("stuk"))
def test_status_antwoord_gelijk_als_kopie_faalt(mock_kopie, _tokens, _details):
    antwoord = status.main(_verzoek({"orders": [{"order_id": "1195", "taken": REFS}]}))
    assert antwoord.status_code == 200
    resultaat = json.loads(antwoord.get_body())["resultaten"]["1195"]
    assert resultaat["af"] is True
    assert "assignment_uuid" not in resultaat["taken"][0]
    mock_kopie.assert_called_once()


@patch.object(status.ixly_api, "haal_taken_details", return_value=DETAILS)
@patch.object(status.ixly_api, "haal_alle_tokens", return_value=["t"])
@patch.object(status.beheerapp, "stuur_kopie", return_value=True)
def test_status_kopie_bevat_assignment_uuids(mock_kopie, _tokens, _details):
    status.main(_verzoek({"orders": [{"order_id": "1195", "taken": REFS}]}))
    pad, body = mock_kopie.call_args.args
    assert pad == "status"
    [order] = body["orders"]
    assert order["order_id"] == "1195"
    assert order["af"] is True
    assert [t["assignment_uuid"] for t in order["taken"]] == ["a-blocks", "a-rally"]
    assert order["taken"][1]["state"] == "completed"


@patch.object(scores, "_verzamel_scores", return_value={
    "blocks": {"planning": 4.0}, "rally": {}, "levels_voltooid": 18, "levels_perfect": 9})
@patch.object(scores.ixly_api, "haal_alle_tokens", return_value=["t"])
@patch.object(scores.beheerapp, "stuur_kopie", side_effect=RuntimeError("stuk"))
def test_scores_antwoord_gelijk_als_kopie_faalt(mock_kopie, _tokens, _verzamel):
    antwoord = scores.main(_verzoek({"deelnemers": [{"order_id": "1345", "taken": REFS}]}))
    assert antwoord.status_code == 200
    body = json.loads(antwoord.get_body())
    assert body["resultaten"]["1345"]["levels_voltooid"] == 18
    pad, kopie = mock_kopie.call_args.args
    assert pad == "scores"
    assert kopie == body


AANMELD_BODY = {
    "voornaam": "Ouder", "achternaam": "Test", "email": "ouder@voorbeeld.nl",
    "wc_klant_id": "7", "naam_kind": "Kind Test", "order_id": 1345, "school_code": "MM",
}
ASSIGNMENTS = [{"naam": "Blocks Game", "assignment_uuid": "a-blocks", "login_url": "https://x"}]


@patch.object(aanmelding, "_bewaar_ixly_taken")
@patch.object(aanmelding, "_maak_assignments_aan_met_guard", return_value=ASSIGNMENTS)
@patch.object(aanmelding, "_candidate_upsert", return_value=({"id": "cand-1"}, False))
@patch.object(aanmelding, "_haal_user_token_op", return_value="t")
@patch.object(aanmelding.beheerapp, "stuur_kopie", side_effect=RuntimeError("stuk"))
def test_aanmelding_antwoord_gelijk_als_kopie_faalt(mock_kopie, *_):
    antwoord = aanmelding.main(_verzoek(AANMELD_BODY))
    assert antwoord.status_code == 200
    assert json.loads(antwoord.get_body())["candidate_uuid"] == "cand-1"
    pad, kopie = mock_kopie.call_args.args
    assert pad == "aanmelding"
    assert kopie == {
        "order_id": 1345,
        "candidate_uuid": "cand-1",
        "school_code": "MM",
        "naam_kind": "Kind Test",
        "taken": [{"naam": "Blocks Game", "assignment_uuid": "a-blocks"}],
    }
