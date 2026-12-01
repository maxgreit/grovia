"""Alembic-omgeving: gebruikt dezelfde verbinding als de app (managed identity in Azure)."""
from logging.config import fileConfig

from alembic import context

from app.database import maak_engine
from app.instellingen import Instellingen
from app.modellen import Base

if context.config.config_file_name:
    fileConfig(context.config.config_file_name)

doel_metadata = Base.metadata


def _engine():
    # Een test kan een eigen URL meegeven via config.attributes["database_url"].
    url = context.config.attributes.get("database_url")
    instellingen = Instellingen(database_url=url) if url else Instellingen()
    return maak_engine(instellingen)


def draai_online() -> None:
    with _engine().connect() as verbinding:
        context.configure(connection=verbinding, target_metadata=doel_metadata, compare_type=True)
        with context.begin_transaction():
            context.run_migrations()


if context.is_offline_mode():
    raise SystemExit("offline migraties worden niet gebruikt")
draai_online()
