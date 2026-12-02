"""
Kopie naar de beheerapp (GRO-126).

De Functions ixly-aanmelding, ixly-status en ixly-scores sturen na hun eigen werk een
kopie van de Ixly-data naar /api/intern/ixly/<pad> van de beheerapp. Dat is best effort:
mislukt het, dan logt de Function een waarschuwing en geeft hij hetzelfde antwoord als
zonder kopie. De Sheet blijft voorlopig de bron (ADR-024).

Instellingen (app settings van de Function App):
  BEHEERAPP_URL       bijv. https://intern.grovia.nl (leeg = geen kopie)
  BEHEERAPP_SLEUTEL   dezelfde waarde als het secret grovia-intern-sleutel van de Container App
"""
import logging
import os

import requests

# Kort, zodat een trage of koude beheerapp de Function niet merkbaar ophoudt. Een
# gemiste kopie haalt de volgende statusronde grotendeels in.
TIMEOUT = (3, 10)


def stuur_kopie(pad: str, body: dict) -> bool:
    """
    POST body naar <BEHEERAPP_URL>/api/intern/ixly/<pad>. Geeft True bij een 2xx-antwoord.
    Gooit nooit: elke fout wordt gelogd en geeft False.
    """
    basis = os.environ.get("BEHEERAPP_URL", "").strip().rstrip("/")
    sleutel = os.environ.get("BEHEERAPP_SLEUTEL", "").strip()
    if not basis or not sleutel:
        logging.info("BEHEERAPP_URL/BEHEERAPP_SLEUTEL niet gezet -- geen kopie naar de beheerapp.")
        return False

    try:
        antwoord = requests.post(
            f"{basis}/api/intern/ixly/{pad}",
            json=body,
            headers={"X-Grovia-Sleutel": sleutel, "User-Agent": "GroviaAutomations-Beheerapp/1.0"},
            timeout=TIMEOUT,
        )
        if not 200 <= antwoord.status_code < 300:
            logging.warning(f"Kopie naar beheerapp ({pad}) gaf HTTP {antwoord.status_code}.")
            return False
        return True
    except Exception as e:  # noqa: BLE001 -- best effort, mag de Function nooit breken
        logging.warning(f"Kopie naar beheerapp ({pad}) mislukt: {type(e).__name__}")
        return False
