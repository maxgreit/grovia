#!/usr/bin/env python3
"""
Importeert de historie van het tabblad "Ixly Scores" in de beheerapp (GRO-126).

Gebruik (alleen de standaardbibliotheek, geen venv nodig):

    1. Download in Google Sheets het tabblad "Ixly Scores" als CSV (Bestand > Downloaden).
    2. export BEHEERAPP_URL=https://intern.grovia.nl
       (de sleutel vraagt het script, of zet BEHEERAPP_SLEUTEL; zelfde waarde als het
       Container Apps-secret grovia-intern-sleutel)
    3. python3 beheerapp/scripts/importeer_ixly_scores.py ~/Downloads/<export>.csv
    4. Verwijder de CSV daarna.

Het script stuurt seizoen, naam-slug, naam, scores, bron en datum.
Rijen zonder enige score (plaatshouders) slaat het over.
Het toont alleen aantallen. Nogmaals draaien kan: rijen worden bijgewerkt op seizoen en
naam-slug, niet dubbel aangemaakt.
"""
import csv
import getpass
import json
import os
import sys
import urllib.error
import urllib.request
from pathlib import Path

KOLOMMEN = (
    "seizoen",
    "naam_slug",
    "naam_kind",
    "blocks_planning",
    "blocks_flexibiliteit",
    "rally_prestatie",
    "rally_kwaliteit",
    "rally_reactiesnelheid",
    "rally_consistentie",
    "rally_volgehouden_aandacht",
    "rally_respons_inhibitie",
    "rally_reactie_op_fouten",
    "levels_voltooid",
    "levels_perfect",
    "bron",
    "opgehaald_op",
)
VERPLICHT = ("seizoen", "naam_slug")
BATCH = 200


def lees_rijen(pad: Path) -> list[dict]:
    """Leest de export; houdt alleen de bekende kolommen en slaat rijen zonder sleutel over."""
    with open(pad, newline="", encoding="utf-8-sig") as bestand:
        kop = bestand.readline()
        bestand.seek(0)
        scheiding = ";" if kop.count(";") > kop.count(",") else ","
        lezer = csv.DictReader(bestand, delimiter=scheiding)
        ontbreekt = [k for k in VERPLICHT if k not in (lezer.fieldnames or [])]
        if ontbreekt:
            raise SystemExit(f"Kolom(men) ontbreken in de export: {', '.join(ontbreekt)}")
        rijen = []
        for ruw in lezer:
            rij = {k: (ruw.get(k) or "").strip() for k in KOLOMMEN if k in ruw}
            niet_score = (*VERPLICHT, "naam_kind", "bron", "opgehaald_op")
            heeft_score = any(rij.get(k) for k in KOLOMMEN if k not in niet_score)
            # Een rij zonder enige score is een plaatshouder in de Sheet; die importeren we niet.
            if all(rij.get(k) for k in VERPLICHT) and heeft_score:
                rijen.append(rij)
        return rijen


def _post(url: str, sleutel: str, body: dict) -> dict:
    verzoek = urllib.request.Request(
        url,
        data=json.dumps(body).encode(),
        headers={
            "Content-Type": "application/json",
            "X-Grovia-Sleutel": sleutel,
            "User-Agent": "GroviaBeheer-Import/1.0",
        },
        method="POST",
    )
    with urllib.request.urlopen(verzoek, timeout=60) as antwoord:  # noqa: S310 -- vaste https-URL
        return json.loads(antwoord.read())


def importeer(rijen: list[dict], basis: str, sleutel: str) -> dict:
    url = f"{basis.rstrip('/')}/api/intern/ixly/scores-import"
    totaal = {"nieuw": 0, "bijgewerkt": 0}
    for start in range(0, len(rijen), BATCH):
        resultaat = _post(url, sleutel, {"rijen": rijen[start : start + BATCH]})
        for sleutelnaam in totaal:
            totaal[sleutelnaam] += resultaat.get(sleutelnaam, 0)
    return totaal


def main() -> None:
    if len(sys.argv) != 2:
        raise SystemExit("Gebruik: importeer_ixly_scores.py <export.csv>")
    basis = os.environ.get("BEHEERAPP_URL", "").strip()
    if not basis.startswith("https://") and not basis.startswith("http://localhost"):
        raise SystemExit("Zet BEHEERAPP_URL (https://...).")
    sleutel = os.environ.get("BEHEERAPP_SLEUTEL") or getpass.getpass("Interne sleutel: ")

    rijen = lees_rijen(Path(sys.argv[1]))
    print(f"{len(rijen)} rijen gelezen.")
    try:
        totaal = importeer(rijen, basis, sleutel)
    except urllib.error.HTTPError as fout:
        raise SystemExit(f"De beheerapp gaf HTTP {fout.code}; niets meer verstuurd.") from None
    print(f"Klaar: {totaal['nieuw']} nieuw, {totaal['bijgewerkt']} bijgewerkt.")


if __name__ == "__main__":
    main()
