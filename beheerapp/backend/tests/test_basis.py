"""Instellingen, health, database en de SPA-terugval."""
import pytest
from fastapi.testclient import TestClient
from pydantic import ValidationError
from sqlalchemy import create_engine
from sqlalchemy.exc import IntegrityError
from sqlalchemy.orm import Session

from app.database import bouw_database_url
from app.instellingen import Instellingen
from app.main import maak_app
from app.modellen import Base, Gebruiker


def test_dev_gebruiker_mag_niet_in_productie():
    with pytest.raises(ValidationError, match="GROVIA_DEV_GEBRUIKER"):
        Instellingen(
            omgeving="productie",
            sql_server="x.database.windows.net",
            sql_database="db",
            intern_sleutel="s",
            dev_gebruiker="max@voorbeeld.nl",
        )


def test_productie_heeft_database_en_sleutel_nodig():
    with pytest.raises(ValidationError):
        Instellingen(omgeving="productie")


def test_database_url_in_azure_gebruikt_managed_identity():
    inst = Instellingen(
        omgeving="productie",
        sql_server="grovia-beheer-sql.database.windows.net",
        sql_database="grovia-beheer",
        intern_sleutel="s",
    )
    url = bouw_database_url(inst)
    assert url.startswith("mssql+pyodbc:///?odbc_connect=")
    assert "ActiveDirectoryMsi" in url
    assert "Password" not in url and "PWD" not in url


def test_database_url_met_user_assigned_identity():
    inst = Instellingen(
        omgeving="productie",
        sql_server="grovia-beheer-sql.database.windows.net",
        sql_database="grovia-beheer",
        sql_identiteit_client_id="11111111-2222-3333-4444-555555555555",
        intern_sleutel="s",
    )
    assert "UID%3D11111111-2222-3333-4444-555555555555" in bouw_database_url(inst)


def test_health_meldt_database_ok(client):
    antwoord = client.get("/api/health")
    assert antwoord.status_code == 200
    assert antwoord.json() == {"status": "ok", "database": "ok"}


def test_health_meldt_database_fout_zonder_te_crashen(instellingen):
    kapot = create_engine("sqlite:////map/die/niet/bestaat/db.sqlite")
    antwoord = TestClient(maak_app(instellingen, engine=kapot)).get("/api/health")
    assert antwoord.status_code == 200
    assert antwoord.json()["database"] == "fout"


def test_leeft_zonder_database(instellingen):
    kapot = create_engine("sqlite:////map/die/niet/bestaat/db.sqlite")
    antwoord = TestClient(maak_app(instellingen, engine=kapot)).get("/api/leeft")
    assert antwoord.status_code == 200
    assert antwoord.json() == {"status": "ok"}


def test_email_wordt_genormaliseerd_en_is_uniek(engine):
    with Session(engine) as sessie:
        sessie.add(Gebruiker(email="  Berry@Voorbeeld.NL ", naam="Berry", rol="beheerder"))
        sessie.commit()
        assert sessie.query(Gebruiker).one().email == "berry@voorbeeld.nl"
        sessie.add(Gebruiker(email="berry@voorbeeld.nl", naam="Dubbel", rol="lezer"))
        with pytest.raises(IntegrityError):
            sessie.commit()


def test_onbekende_rol_wordt_geweigerd(engine):
    with Session(engine) as sessie:
        sessie.add(Gebruiker(email="x@voorbeeld.nl", naam="X", rol="baas"))
        with pytest.raises(IntegrityError):
            sessie.commit()


def test_spa_terugval_en_api_404(instellingen, engine, tmp_path):
    dist = tmp_path / "dist"
    (dist / "assets").mkdir(parents=True)
    (dist / "index.html").write_text("<html>beheer</html>")
    (dist / "assets" / "app.js").write_text("console.log(1)")
    inst = instellingen.model_copy(update={"frontend_map": dist})
    client = TestClient(maak_app(inst, engine=engine))

    assert client.get("/").text == "<html>beheer</html>"
    assert client.get("/abonnementen/123").text == "<html>beheer</html>"
    assert client.get("/assets/app.js").text == "console.log(1)"
    onbekend = client.get("/api/bestaat-niet")
    assert onbekend.status_code == 404
    assert onbekend.headers["content-type"].startswith("application/json")


def test_metadata_bevat_gebruiker():
    assert "gebruiker" in Base.metadata.tables
