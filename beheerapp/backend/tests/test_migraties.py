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
    command.downgrade(config, "base")
    over = set(inspect(create_engine(url)).get_table_names()) - {"alembic_version"}
    assert over == set()


def test_schema_klopt_met_modellen(url):
    command.upgrade(_config(url), "head")
    with create_engine(url).connect() as verbinding:
        verschillen = compare_metadata(MigrationContext.configure(verbinding), Base.metadata)
    assert verschillen == []
    command.downgrade(_config(url), "base")
