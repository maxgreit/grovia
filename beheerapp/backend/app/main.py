"""De beheerapp: FastAPI levert /api en serveert de gebouwde React-app."""
import logging
from pathlib import Path

from fastapi import APIRouter, Depends, FastAPI, HTTPException, Request
from fastapi.responses import FileResponse
from sqlalchemy import Engine, text
from sqlalchemy.orm import sessionmaker

from .abonnementen import maak_wordpress_abonnementen_router
from .abonnementen_beheer import maak_abonnementen_router
from .academies import maak_academies_router, maak_lesvrij_router
from .beveiliging import heeft_voorproef, huidige_gebruiker, vereis_interne_sleutel
from .dashboard import maak_dashboard_router
from .database import maak_engine
from .financieel import maak_financieel_router
from .instellingen import Instellingen, haal_instellingen
from .ixly import maak_ixly_overzicht_router, maak_ixly_router
from .modellen import Gebruiker
from .pauzes import maak_pauzes_router, maak_wordpress_pauze_router
from .project import maak_intern_uren_router, maak_project_router
from .teamindeling_api import maak_teamindeling_router
from .wordpress import maak_wordpress_router

log = logging.getLogger("grovia.beheerapp")


def _api_router() -> APIRouter:
    api = APIRouter(prefix="/api")

    @api.get("/leeft")
    def leeft() -> dict:
        """Voor de liveness-probe: zegt alleen dat het proces draait, zonder database."""
        return {"status": "ok"}

    @api.get("/health")
    def health(request: Request) -> dict:
        try:
            with request.app.state.engine.connect() as verbinding:
                verbinding.execute(text("SELECT 1"))
            database = "ok"
        except Exception:  # noqa: BLE001 — health mag nooit crashen
            log.exception("databasecontrole mislukt")
            database = "fout"
        return {"status": "ok", "database": database}

    @api.get("/ik")
    def ik(request: Request, gebruiker: Gebruiker = Depends(huidige_gebruiker)) -> dict:
        return {
            "email": gebruiker.email,
            "naam": gebruiker.naam,
            "rol": gebruiker.rol,
            "voorproef": heeft_voorproef(request, gebruiker),
        }

    @api.get("/intern/ping", dependencies=[Depends(vereis_interne_sleutel)])
    def intern_ping() -> dict:
        return {"status": "ok"}

    api.include_router(maak_ixly_router())
    api.include_router(maak_ixly_overzicht_router())
    api.include_router(maak_project_router())
    api.include_router(maak_intern_uren_router())
    api.include_router(maak_academies_router())
    api.include_router(maak_lesvrij_router())
    api.include_router(maak_wordpress_router())
    api.include_router(maak_wordpress_pauze_router())
    api.include_router(maak_wordpress_abonnementen_router())
    api.include_router(maak_pauzes_router())
    api.include_router(maak_abonnementen_router())
    api.include_router(maak_dashboard_router())
    api.include_router(maak_financieel_router())
    api.include_router(maak_teamindeling_router())
    return api


def _spa_router(frontend_map: Path) -> APIRouter:
    """Onbekende paden geven index.html (React regelt de route); /api blijft 404."""
    spa = APIRouter()
    index = frontend_map / "index.html"

    @spa.get("/{pad:path}", include_in_schema=False)
    def spa_bestand(pad: str):
        if pad == "api" or pad.startswith("api/"):
            raise HTTPException(404, "Not Found")
        bestand = (frontend_map / pad).resolve()
        if pad and bestand.is_file() and frontend_map.resolve() in bestand.parents:
            return FileResponse(bestand)
        if index.is_file():
            return FileResponse(index)
        raise HTTPException(404, "Not Found")

    return spa


def maak_app(instellingen: Instellingen | None = None, engine: Engine | None = None) -> FastAPI:
    instellingen = instellingen or haal_instellingen()
    engine = engine or maak_engine(instellingen)

    app = FastAPI(title="Grovia beheer", docs_url=None, redoc_url=None, openapi_url=None)
    app.state.instellingen = instellingen
    app.state.engine = engine
    app.state.sessiefabriek = sessionmaker(engine, expire_on_commit=False)

    app.include_router(_api_router())
    app.include_router(_spa_router(instellingen.frontend_map))
    return app
