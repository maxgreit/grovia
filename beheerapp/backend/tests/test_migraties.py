"""Migraties: upgrade en downgrade schoon, en het schema klopt met de modellen."""
import os
from pathlib import Path

import pytest
from alembic import command
from alembic.autogenerate import compare_metadata
from alembic.config import Config
from alembic.migration import MigrationContext
from sqlalchemy import create_engine, inspect

from app.modellen import Base

BACKEND = Path(__file__).resolve().parents[1]
# In CI zet de workflow een SQL Server-URL; anders een tijdelijk SQLite-bestand.
TEST_URL = os.environ.get("GROVIA_TEST_DATABASE_URL")


@pytest.fixture
def url(tmp_path) -> str:
    return TEST_URL or f"sqlite:///{tmp_path / 'migratie.sqlite'}"


def _config(url: str) -> Config:
    config = Config(str(BACKEND / "alembic.ini"))
    config.set_main_option("script_location", str(BACKEND / "migraties"))
    config.attributes["database_url"] = url
    return config


def test_upgrade_en_downgrade(url):
    config = _config(url)
    command.upgrade(config, "head")
    tabellen = set(inspect(create_engine(url)).get_table_names())
    assert {"gebruiker", "ixly_kandidaat", "ixly_taak", "ixly_score"} <= tabellen
    assert {"ouder", "kind", "academie", "tarief", "periode", "les"} <= tabellen
    assert {"project", "project_onderdeel", "meerwerk", "urenregel", "factuur"} <= tabellen
    assert {"abonnement", "abonnement_gebeurtenis", "betaling"} <= tabellen
    assert {"cyclus", "indeling_weging", "indeling_grens", "indeling_segment", "indeling_groep"} <= tabellen
    assert "indeling_groepsnaam" not in tabellen
    command.downgrade(config, "base")
    over = set(inspect(create_engine(url)).get_table_names()) - {"alembic_version"}
    assert over == set()


def test_schema_klopt_met_modellen(url):
    command.upgrade(_config(url), "head")
    with create_engine(url).connect() as verbinding:
        verschillen = compare_metadata(MigrationContext.configure(verbinding), Base.metadata)
    assert verschillen == []
    command.downgrade(_config(url), "base")


def test_downgrade_0007_met_maand_en_jaar_op_dezelfde_datum(url):
    """Terugdraaien mag niet vastlopen op de oude unieke sleutel (alleen maandtarieven blijven)."""
    from sqlalchemy import text

    config = _config(url)
    command.upgrade(config, "head")
    with create_engine(url).begin() as v:
        v.execute(text("INSERT INTO academie (code, naam, actief) VALUES ('KA', 'Kolping', 1)"))
        for vorm in ("maand", "jaar"):
            v.execute(text("INSERT INTO tarief (academie_code, soort, vorm, bedrag_cent, afdracht_cent, "
                           "geldig_vanaf) VALUES ('KA', 'speler', :vorm, 1275, 150, '2026-12-01')"),
                      {"vorm": vorm})
    command.downgrade(config, "0006")
    with create_engine(url).connect() as v:
        assert v.execute(text("SELECT COUNT(*) FROM tarief")).scalar() == 1
    command.downgrade(config, "base")


def test_0015_markeert_bestaande_gegevens_als_test(url):
    """Alles van vóór de testvlag kwam van test.grovia.nl (GRO-144); live stuurde nog niets."""
    from sqlalchemy import text

    config = _config(url)
    command.upgrade(config, "0014")
    with create_engine(url).begin() as v:
        v.execute(text("INSERT INTO ouder (woo_klant_id, voornaam, achternaam, email) "
                       "VALUES (77, 'O', 'T', 'o@voorbeeld.nl')"))
    command.upgrade(config, "head")
    with create_engine(url).begin() as v:
        assert v.execute(text("SELECT test FROM ouder")).scalar() in (1, True)
        # Zelfde klantnummer van live mag er nu naast staan.
        v.execute(text("INSERT INTO ouder (woo_klant_id, voornaam, achternaam, email, test) "
                       "VALUES (77, 'O', 'T', 'o@voorbeeld.nl', 0)"))
        v.execute(text("DELETE FROM ouder WHERE test = 0"))
    command.downgrade(config, "base")
