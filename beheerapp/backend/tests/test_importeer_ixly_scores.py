"""Het importscript voor de CSV-export van "Ixly Scores" (GRO-126). Alleen met verzonnen data."""
import importlib.util
from pathlib import Path

import pytest

SCRIPT = Path(__file__).resolve().parents[2] / "scripts" / "importeer_ixly_scores.py"
spec = importlib.util.spec_from_file_location("importeer_ixly_scores", SCRIPT)
imp = importlib.util.module_from_spec(spec)
spec.loader.exec_module(imp)

KOP = (
    "seizoen,naam_slug,naam_kind,blocks_planning,blocks_flexibiliteit,rally_prestatie,rally_kwaliteit,"
    "rally_reactiesnelheid,rally_consistentie,rally_volgehouden_aandacht,rally_respons_inhibitie,"
    "rally_reactie_op_fouten,levels_voltooid,levels_perfect,bron,opgehaald_op"
)


def _csv(tmp_path, *regels: str, kop: str = KOP) -> Path:
    pad = tmp_path / "export.csv"
    pad.write_text("\n".join([kop, *regels]) + "\n", encoding="utf-8")
    return pad


def test_leest_rijen_met_naam_kind(tmp_path):
    pad = _csv(tmp_path, '2026-2027,kind-a,Kind A,"4,5",,6,,,,,,,12,,api,2026-08-01')
    [rij] = imp.lees_rijen(pad)
    assert rij["naam_kind"] == "Kind A"
    assert rij["seizoen"] == "2026-2027"
    assert rij["naam_slug"] == "kind-a"
    assert rij["blocks_planning"] == "4,5"
    assert rij["bron"] == "api"


def test_slaat_rijen_zonder_seizoen_of_slug_over(tmp_path):
    pad = _csv(tmp_path, ",kind-a,X,1,,,,,,,,,,,api,", "2026-2027,,X,1,,,,,,,,,,,api,", ",,,,,,,,,,,,,,,")
    assert imp.lees_rijen(pad) == []


def test_puntkomma_als_scheidingsteken(tmp_path):
    pad = _csv(tmp_path, "2026-2027;kind-a;X;4,5;;;;;;;;;;;handmatig;", kop=KOP.replace(",", ";"))
    [rij] = imp.lees_rijen(pad)
    assert rij["blocks_planning"] == "4,5"
    assert rij["bron"] == "handmatig"


def test_ontbrekende_kolom_geeft_duidelijke_fout(tmp_path):
    pad = _csv(tmp_path, "kind-a,1", kop="naam_slug,blocks_planning")
    with pytest.raises(SystemExit, match="seizoen"):
        imp.lees_rijen(pad)


def test_verstuurt_in_batches_en_telt_op(monkeypatch):
    verstuurd = []

    def nep_post(url, sleutel, body):
        verstuurd.append(len(body["rijen"]))
        return {"nieuw": len(body["rijen"]), "bijgewerkt": 0}

    monkeypatch.setattr(imp, "_post", nep_post)
    rijen = [{"seizoen": "s", "naam_slug": f"k{i}"} for i in range(450)]
    totaal = imp.importeer(rijen, "https://beheer.voorbeeld", "sleutel")
    assert verstuurd == [200, 200, 50]
    assert totaal == {"nieuw": 450, "bijgewerkt": 0}


def test_slaat_rijen_zonder_enige_score_over(tmp_path):
    pad = _csv(tmp_path, "2627,kind-a,X,,,,,,,,,,,,,", "2627,kind-b,X,5,,,,,,,,,,,handmatig,")
    assert [r["naam_slug"] for r in imp.lees_rijen(pad)] == ["kind-b"]
