"""Instellingen uit omgevingsvariabelen (voorvoegsel GROVIA_) of een lokaal .env-bestand."""
from functools import lru_cache
from pathlib import Path
from typing import Literal

from pydantic import SecretStr, model_validator
from pydantic_settings import BaseSettings, SettingsConfigDict

# In de container staat de React-build naast de backend; lokaal in frontend/dist.
_STANDAARD_FRONTEND = Path(__file__).resolve().parents[2] / "frontend" / "dist"


class Instellingen(BaseSettings):
    model_config = SettingsConfigDict(env_prefix="GROVIA_", env_file=".env", extra="ignore")

    omgeving: Literal["ontwikkeling", "test", "productie"] = "ontwikkeling"

    # Lokaal en in tests: een volledige SQLAlchemy-URL.
    database_url: str | None = None
    # In Azure: server en database; aanmelden met de managed identity, zonder wachtwoord.
    sql_server: str | None = None
    sql_database: str | None = None
    # Client-ID van de user-assigned managed identity (leeg = system-assigned).
    sql_identiteit_client_id: str | None = None
    # Alleen voor beheer vanaf een laptop: een Entra-token van de beheerder (az account get-access-token).
    sql_toegangstoken: SecretStr | None = None

    # Sleutel voor machine-naar-machine-aanroepen op /api/intern/*.
    intern_sleutel: SecretStr | None = None
    # Eigen sleutel voor WordPress (GRO-132): geldt alleen voor /api/intern/wordpress.
    wordpress_sleutel: SecretStr | None = None
    # Sleutel van test.grovia.nl (GRO-144): wat daarmee binnenkomt, krijgt de testvlag. Leeg = test is los.
    wordpress_test_sleutel: SecretStr | None = None

    # Staat de ingebouwde login van Container Apps aan? Alleen dan telt de header
    # X-MS-CLIENT-PRINCIPAL; anders kan iedereen hem zelf meesturen.
    login_actief: bool = False

    # Alleen lokaal: doe alsof deze gebruiker is ingelogd.
    dev_gebruiker: str | None = None

    frontend_map: Path = _STANDAARD_FRONTEND

    # Onderdelen die nog niet voor iedereen zichtbaar zijn (bijv. het Ixly-overzicht, GRO-128):
    # komma-gescheiden e-mailadressen die ze wel zien.
    voorproef_gebruikers: str = ""

    @property
    def voorproef_emails(self) -> set[str]:
        return {e.strip().lower() for e in self.voorproef_gebruikers.split(",") if e.strip()}

    # Wie uren boekt, onderdelen bijwerkt, meerwerk aanmaakt en facturen registreert (GRO-130).
    # Los van de rollen: Grovia (beheerder) kijkt en accordeert meerwerk, maar boekt niet.
    projectbeheer: str = ""

    @property
    def projectbeheer_emails(self) -> set[str]:
        return {e.strip().lower() for e in self.projectbeheer.split(",") if e.strip()}

    @model_validator(mode="after")
    def _controleer(self) -> "Instellingen":
        if self.omgeving == "productie":
            if self.dev_gebruiker:
                raise ValueError("GROVIA_DEV_GEBRUIKER mag niet gezet zijn in productie")
            if self.sql_toegangstoken:
                raise ValueError("GROVIA_SQL_TOEGANGSTOKEN mag niet gezet zijn in productie")
            if not (self.sql_server and self.sql_database) and not self.database_url:
                raise ValueError("productie heeft GROVIA_SQL_SERVER en GROVIA_SQL_DATABASE nodig")
            if not self.intern_sleutel or not self.intern_sleutel.get_secret_value():
                raise ValueError("productie heeft GROVIA_INTERN_SLEUTEL nodig")
        return self


@lru_cache
def haal_instellingen() -> Instellingen:
    return Instellingen()
