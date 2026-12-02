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


def _azure_instellingen(**extra) -> Instellingen:
    return Instellingen(
        omgeving="productie",
        sql_server="grovia-beheer-sql.database.windows.net",
        sql_database="grovia-beheer",
        intern_sleutel="s",
        **extra,
    )


def test_database_url_in_azure_bevat_geen_geheimen():
    url = bouw_database_url(_azure_instellingen())
    assert url.startswith("mssql+pyodbc:///?odbc_connect=")
    assert "grovia-beheer-sql.database.windows.net" in url
    for verboden in ("PWD", "Password", "Authentication"):
        assert verboden not in url


def test_azure_verbinding_krijgt_token_van_de_managed_identity(monkeypatch):
    """De driver krijgt een access token mee (SQL_COPT_SS_ACCESS_TOKEN = 1256)."""
    import struct

    from app import database

    gevraagd = {}

    class NepCredential:
        def __init__(self, client_id=None):
            gevraagd["client_id"] = client_id

        def get_token(self, scope):
            gevraagd["scope"] = scope
            return type("Token", (), {"token": "abc"})()

    monkeypatch.setattr(database, "ManagedIdentityCredential", NepCredential)
    engine = database.maak_engine(_azure_instellingen(sql_identiteit_client_id="11111111-aaaa"))
    cparams: dict = {}
    engine.dialect.dispatch.do_connect(engine.dialect, None, [], cparams)

    assert gevraagd == {"client_id": "11111111-aaaa", "scope": "https://database.windows.net/.default"}
    verwacht = "abc".encode("utf-16-le")
    assert cparams["attrs_before"] == {1256: struct.pack(f"<I{len(verwacht)}s", len(verwacht), verwacht)}


def test_meegegeven_token_gaat_voor_de_managed_identity(monkeypatch):
    """Voor beheer vanaf een laptop: een Entra-token van de beheerder in plaats van de MI."""
    from app import database

    class GeenMI:
        def __init__(self, client_id=None):
            raise AssertionError("managed identity hoort niet gebruikt te worden")

    monkeypatch.setattr(database, "ManagedIdentityCredential", GeenMI)
    inst = Instellingen(
        omgeving="ontwikkeling",
        sql_server="grovia-beheer-sql.database.windows.net",
        sql_database="grovia-beheer",
        sql_toegangstoken="xyz",
    )
    engine = database.maak_engine(inst)
    cparams: dict = {}
    engine.dialect.dispatch.do_connect(engine.dialect, None, [], cparams)
    assert cparams["attrs_before"] == {1256: database._token_struct("xyz")}


def test_toegangstoken_mag_niet_in_productie():
    with pytest.raises(ValidationError, match="GROVIA_SQL_TOEGANGSTOKEN"):
        _azure_instellingen(sql_toegangstoken="xyz")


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
