"""Verbinding met de database.

In Azure meldt de app zich aan met zijn managed identity: azure-identity haalt een
token op en geeft dat aan de ODBC-driver (geen wachtwoord in de verbinding). Dat
werkt in Container Apps, waar de driver zelf geen identiteit kan vinden.
Lokaal en in tests komt de volledige URL uit GROVIA_DATABASE_URL.
"""
import struct
from collections.abc import Iterator
from urllib.parse import quote_plus

from azure.identity import ManagedIdentityCredential
from fastapi import Request
from sqlalchemy import Engine, create_engine, event
from sqlalchemy.orm import Session, sessionmaker

from .instellingen import Instellingen


def bouw_database_url(instellingen: Instellingen) -> str:
    if instellingen.database_url:
        return instellingen.database_url
    if instellingen.sql_server and instellingen.sql_database:
        odbc = (
            "Driver={ODBC Driver 18 for SQL Server};"
            f"Server=tcp:{instellingen.sql_server},1433;"
            f"Database={instellingen.sql_database};"
            "Encrypt=yes;TrustServerCertificate=no;Connection Timeout=30"
        )
        return "mssql+pyodbc:///?odbc_connect=" + quote_plus(odbc)
    raise ValueError(
        "geen database ingesteld: zet GROVIA_DATABASE_URL of GROVIA_SQL_SERVER en GROVIA_SQL_DATABASE"
    )


SQL_COPT_SS_ACCESS_TOKEN = 1256
_SQL_SCOPE = "https://database.windows.net/.default"


def _token_struct(token: str) -> bytes:
    """Het formaat dat de ODBC-driver verwacht: lengte, dan het token in UTF-16-LE."""
    gecodeerd = token.encode("utf-16-le")
    return struct.pack(f"<I{len(gecodeerd)}s", len(gecodeerd), gecodeerd)


def maak_engine(instellingen: Instellingen) -> Engine:
    url = bouw_database_url(instellingen)
    opties: dict = {"pool_pre_ping": True}
    if url.startswith("sqlite"):
        opties["connect_args"] = {"check_same_thread": False}
    engine = create_engine(url, **opties)

    if not instellingen.database_url:
        # Azure: bij elke nieuwe verbinding een (door azure-identity gecachet) token meegeven.
        if instellingen.sql_toegangstoken:
            vast_token = instellingen.sql_toegangstoken.get_secret_value()

            def haal_token() -> str:
                return vast_token
        else:
            credential = ManagedIdentityCredential(client_id=instellingen.sql_identiteit_client_id)

            def haal_token() -> str:
                return credential.get_token(_SQL_SCOPE).token

        @event.listens_for(engine, "do_connect")
        def _geef_token(_dialect, _record, _cargs, cparams):
            cparams["attrs_before"] = {SQL_COPT_SS_ACCESS_TOKEN: _token_struct(haal_token())}

    return engine


def haal_sessie(request: Request) -> Iterator[Session]:
    """FastAPI-dependency: één sessie per verzoek, op de engine van de app."""
    fabriek: sessionmaker = request.app.state.sessiefabriek
    with fabriek() as sessie:
        yield sessie
