"""Wie is er ingelogd, en mag die dit?

De ingebouwde login van Container Apps (Entra External ID) zit vóór de app en
stuurt de gebruiker mee in de header X-MS-CLIENT-PRINCIPAL. De app vertrouwt
die header alleen omdat er in Azure geen andere weg naar binnen is; de rol komt
uit de eigen tabel `gebruiker`.
"""
import base64
import binascii
import hmac
import json

from fastapi import Depends, Header, HTTPException, Request, status
from pydantic import SecretStr
from sqlalchemy import select
from sqlalchemy.orm import Session

from .database import haal_sessie
from .modellen import Gebruiker

_EMAIL_CLAIMS = (
    "emails",
    "email",
    "http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress",
    "preferred_username",
)
_RANG = {"lezer": 1, "beheerder": 2}


def email_uit_principal(waarde: str) -> str | None:
    """Haalt het e-mailadres uit de base64-JSON van Container Apps."""
    try:
        principal = json.loads(base64.b64decode(waarde, validate=False))
    except (binascii.Error, ValueError, UnicodeDecodeError):
        return None
    if not isinstance(principal, dict) or not isinstance(principal.get("claims"), list):
        return None
    claims = {c.get("typ"): c.get("val") for c in principal["claims"] if isinstance(c, dict)}
    for naam in _EMAIL_CLAIMS:
        waarde = claims.get(naam)
        if isinstance(waarde, str) and "@" in waarde:
            return waarde.strip().lower()
    return None


def huidige_gebruiker(
    request: Request,
    sessie: Session = Depends(haal_sessie),
    x_ms_client_principal: str | None = Header(default=None),
) -> Gebruiker:
    instellingen = request.app.state.instellingen
    if instellingen.dev_gebruiker:
        email = instellingen.dev_gebruiker.strip().lower()
    elif x_ms_client_principal and instellingen.login_actief:
        email = email_uit_principal(x_ms_client_principal)
    else:
        email = None
    if not email:
        raise HTTPException(status.HTTP_401_UNAUTHORIZED, "niet ingelogd")

    gebruiker = sessie.scalar(select(Gebruiker).where(Gebruiker.email == email))
    if gebruiker is None or not gebruiker.actief:
        raise HTTPException(status.HTTP_403_FORBIDDEN, "geen toegang tot de beheerapp")
    return gebruiker


def heeft_voorproef(request: Request, gebruiker: Gebruiker) -> bool:
    return gebruiker.email in request.app.state.instellingen.voorproef_emails


def vereis_voorproef(request: Request, gebruiker: Gebruiker = Depends(huidige_gebruiker)) -> Gebruiker:
    """Voor onderdelen in voorproef: wie er niet op de lijst staat, krijgt 404 (het bestaat niet)."""
    if not heeft_voorproef(request, gebruiker):
        raise HTTPException(status.HTTP_404_NOT_FOUND, "Not Found")
    return gebruiker


def vereis_rol(minimaal: str):
    """Dependency-fabriek: de gebruiker moet minstens deze rol hebben."""
    if minimaal not in _RANG:
        raise ValueError(f"onbekende rol {minimaal!r}")

    def _controleer(gebruiker: Gebruiker = Depends(huidige_gebruiker)) -> Gebruiker:
        if _RANG.get(gebruiker.rol, 0) < _RANG[minimaal]:
            raise HTTPException(status.HTTP_403_FORBIDDEN, f"rol '{minimaal}' nodig")
        return gebruiker

    return _controleer


def _controleer_sleutel(verwacht: SecretStr | None, gekregen: str | None) -> None:
    if (
        verwacht is None
        or not verwacht.get_secret_value()
        or not gekregen
        or not hmac.compare_digest(gekregen.encode(), verwacht.get_secret_value().encode())
    ):
        raise HTTPException(status.HTTP_401_UNAUTHORIZED, "ongeldige sleutel")


def vereis_interne_sleutel(
    request: Request, x_grovia_sleutel: str | None = Header(default=None)
) -> None:
    """Voor /api/intern/*: aanroepen van de Azure Functions, met een gedeelde sleutel."""
    _controleer_sleutel(request.app.state.instellingen.intern_sleutel, x_grovia_sleutel)


def wordpress_is_test(
    request: Request, x_grovia_sleutel: str | None = Header(default=None)
) -> bool:
    """Voor /api/intern/wordpress (GRO-132): alleen een WordPress-sleutel, niet die van de Functions.

    De sleutel zegt ook welke site het is (GRO-144, ADR-039): test.grovia.nl heeft een eigen sleutel.
    True = test, False = live. De koppeling met test verbreken = GROVIA_WORDPRESS_TEST_SLEUTEL weghalen.
    """
    instellingen = request.app.state.instellingen
    try:
        _controleer_sleutel(instellingen.wordpress_sleutel, x_grovia_sleutel)
        return False
    except HTTPException:
        _controleer_sleutel(instellingen.wordpress_test_sleutel, x_grovia_sleutel)
        return True


def vereis_wordpress_sleutel(is_test: bool = Depends(wordpress_is_test)) -> None:
    """Live of test, maakt niet uit (bijv. lessen en tarieven)."""
