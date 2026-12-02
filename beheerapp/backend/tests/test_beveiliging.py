"""Login via de header van Container Apps, rollen en de interne sleutel."""
import pytest
from fastapi import Depends
from fastapi.testclient import TestClient

from app.beveiliging import email_uit_principal, vereis_rol
from app.main import maak_app

from .conftest import INTERNE_SLEUTEL, principal_header


@pytest.mark.parametrize(
    "claim",
    ["emails", "email", "preferred_username",
     "http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress"],
)
def test_email_uit_verschillende_claims(claim):
    header = principal_header("Jeffry@Voorbeeld.nl", claim)["X-MS-CLIENT-PRINCIPAL"]
    assert email_uit_principal(header) == "jeffry@voorbeeld.nl"


def test_kapotte_principal_geeft_geen_email():
    assert email_uit_principal("geen-base64!!") is None


def test_header_telt_niet_zolang_de_ingebouwde_login_uit_staat(instellingen, engine, voeg_gebruiker_toe):
    voeg_gebruiker_toe("max@voorbeeld.nl", "beheerder")
    inst = instellingen.model_copy(update={"login_actief": False})
    antwoord = TestClient(maak_app(inst, engine=engine)).get(
        "/api/ik", headers=principal_header("max@voorbeeld.nl")
    )
    assert antwoord.status_code == 401


@pytest.mark.parametrize("payload", [b"[1, 2]", b'"tekst"', b'{"claims": [{"typ": "emails", "val": 5}]}'])
def test_vreemde_principal_geeft_geen_email(payload):
    import base64
    assert email_uit_principal(base64.b64encode(payload).decode()) is None


def test_onbekende_rol_in_vereis_rol_faalt_meteen():
    with pytest.raises(ValueError, match="onbekende rol"):
        vereis_rol("beheer")


def test_zonder_header_401(client):
    assert client.get("/api/ik").status_code == 401


def test_bekende_gebruiker_ziet_zichzelf(client, voeg_gebruiker_toe):
    voeg_gebruiker_toe("max@voorbeeld.nl", "beheerder")
    antwoord = client.get("/api/ik", headers=principal_header("max@voorbeeld.nl"))
    assert antwoord.status_code == 200
    assert antwoord.json() == {
        "email": "max@voorbeeld.nl", "naam": "max", "rol": "beheerder", "voorproef": False,
    }


def test_onbekende_gebruiker_403(client):
    assert client.get("/api/ik", headers=principal_header("vreemd@voorbeeld.nl")).status_code == 403


def test_inactieve_gebruiker_403(client, voeg_gebruiker_toe):
    voeg_gebruiker_toe("oud@voorbeeld.nl", "beheerder", actief=False)
    assert client.get("/api/ik", headers=principal_header("oud@voorbeeld.nl")).status_code == 403


def test_lezer_mag_geen_beheerdersactie(instellingen, engine, voeg_gebruiker_toe):
    app = maak_app(instellingen, engine=engine)

    @app.post("/api/proef-wijzigen")
    def proef(_=Depends(vereis_rol("beheerder"))):
        return {"ok": True}

    client = TestClient(app)
    voeg_gebruiker_toe("lezer@voorbeeld.nl", "lezer")
    voeg_gebruiker_toe("baas@voorbeeld.nl", "beheerder")
    lezer = client.post("/api/proef-wijzigen", headers=principal_header("lezer@voorbeeld.nl"))
    baas = client.post("/api/proef-wijzigen", headers=principal_header("baas@voorbeeld.nl"))
    assert lezer.status_code == 403
    assert baas.status_code == 200


def test_dev_gebruiker_vervangt_header(instellingen, engine, voeg_gebruiker_toe):
    voeg_gebruiker_toe("dev@voorbeeld.nl", "lezer")
    inst = instellingen.model_copy(update={"dev_gebruiker": "dev@voorbeeld.nl"})
    antwoord = TestClient(maak_app(inst, engine=engine)).get("/api/ik")
    assert antwoord.status_code == 200
    assert antwoord.json()["rol"] == "lezer"


@pytest.mark.parametrize(
    "headers, verwacht",
    [({}, 401), ({"X-Grovia-Sleutel": "fout"}, 401), ({"X-Grovia-Sleutel": INTERNE_SLEUTEL}, 200)],
)
def test_interne_sleutel(client, headers, verwacht):
    assert client.get("/api/intern/ping", headers=headers).status_code == verwacht


def test_interne_route_zonder_ingestelde_sleutel_is_dicht(instellingen, engine):
    inst = instellingen.model_copy(update={"intern_sleutel": None})
    client = TestClient(maak_app(inst, engine=engine))
    assert client.get("/api/intern/ping", headers={"X-Grovia-Sleutel": ""}).status_code == 401
