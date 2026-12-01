"""Gedeelde fixtures: een app met een SQLite-database in het geheugen."""
import base64
import json

import pytest
from fastapi.testclient import TestClient
from sqlalchemy import create_engine
from sqlalchemy.orm import Session
from sqlalchemy.pool import StaticPool

from app.instellingen import Instellingen
from app.main import maak_app
from app.modellen import Base, Gebruiker

INTERNE_SLEUTEL = "test-sleutel-niet-geheim"


@pytest.fixture
def instellingen(tmp_path) -> Instellingen:
    return Instellingen(
        omgeving="test",
        database_url="sqlite://",
        intern_sleutel=INTERNE_SLEUTEL,
        login_actief=True,
        frontend_map=tmp_path / "geen-frontend",
    )


@pytest.fixture
def engine():
    engine = create_engine(
        "sqlite://", connect_args={"check_same_thread": False}, poolclass=StaticPool
    )
    Base.metadata.create_all(engine)
    return engine


@pytest.fixture
def client(instellingen, engine) -> TestClient:
    return TestClient(maak_app(instellingen, engine=engine))


@pytest.fixture
def voeg_gebruiker_toe(engine):
    def _voeg_toe(email: str, rol: str = "beheerder", actief: bool = True) -> None:
        with Session(engine) as sessie:
            sessie.add(Gebruiker(email=email, naam=email.split("@")[0], rol=rol, actief=actief))
            sessie.commit()

    return _voeg_toe


def principal_header(email: str, claim: str = "emails") -> dict:
    """Bouwt de header die de ingebouwde login van Container Apps meestuurt."""
    principal = {
        "auth_typ": "aad",
        "claims": [{"typ": "name", "val": "Iemand"}, {"typ": claim, "val": email}],
        "name_typ": "name",
        "role_typ": "roles",
    }
    waarde = base64.b64encode(json.dumps(principal).encode()).decode()
    return {"X-MS-CLIENT-PRINCIPAL": waarde}
