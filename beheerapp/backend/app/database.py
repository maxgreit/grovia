"""Verbinding met de database.

In Azure meldt de app zich aan met zijn managed identity (geen wachtwoord in de
verbinding). Lokaal en in tests komt de volledige URL uit GROVIA_DATABASE_URL.
"""
from collections.abc import Iterator
from urllib.parse import quote_plus

from fastapi import Request
from sqlalchemy import Engine, create_engine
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
            "Encrypt=yes;TrustServerCertificate=no;Connection Timeout=30;"
            "Authentication=ActiveDirectoryMsi"
        )
        if instellingen.sql_identiteit_client_id:
            odbc += f";UID={instellingen.sql_identiteit_client_id}"
        return "mssql+pyodbc:///?odbc_connect=" + quote_plus(odbc)
    raise ValueError(
        "geen database ingesteld: zet GROVIA_DATABASE_URL of GROVIA_SQL_SERVER en GROVIA_SQL_DATABASE"
    )


def maak_engine(instellingen: Instellingen) -> Engine:
    url = bouw_database_url(instellingen)
    opties: dict = {"pool_pre_ping": True}
    if url.startswith("sqlite"):
        opties["connect_args"] = {"check_same_thread": False}
    return create_engine(url, **opties)


def haal_sessie(request: Request) -> Iterator[Session]:
    """FastAPI-dependency: één sessie per verzoek, op de engine van de app."""
    fabriek: sessionmaker = request.app.state.sessiefabriek
    with fabriek() as sessie:
        yield sessie
