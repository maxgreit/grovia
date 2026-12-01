# Beheerapp basis — implementatieplan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Een draaiende, beveiligde beheerapp op `intern.grovia.nl` met database, migraties, login met MFA en rollen, en automatische uitrol — klaar om domeintabellen en schermen aan toe te voegen. Daarna (GRO-126) de Ixly-data gespiegeld in de database.

**Architecture:** Eén container op Azure Container Apps: FastAPI (`/api`) serveert ook de React-build. Azure SQL Basic via managed identity; Alembic-migraties bij het starten. Login via Entra External ID met de ingebouwde login van Container Apps; rollen in de tabel `gebruiker`. Infra in Bicep, uitrol via GitHub Actions naar ACR.

**Tech Stack:** Python 3.12, FastAPI, SQLAlchemy 2, Alembic, pyodbc + ODBC Driver 18, pydantic-settings, pytest · React 18, Vite, TypeScript · Docker · Bicep · GitHub Actions.

**Spec:** `docs/superpowers/specs/2026-12-01-beheerapp-basis-design.md` · **ADR:** ADR-024

## Global Constraints

- Alles van de app staat onder `beheerapp/` (`backend/`, `frontend/`, `infra/`, `scripts/`, `Dockerfile`, `README.md`). De bestaande Functions-code blijft waar hij is.
- Code, docs en commits in het Nederlands (CLAUDE.md). Tabel- en kolomnamen ook: `gebruiker`, `ixly_kandidaat`, enz.
- Nooit secrets in de repo. Lokaal `.env` (staat in `.gitignore`), in Azure secrets van de Container App, in CI GitHub Secrets.
- Typen in modellen die zowel op SQL Server als op SQLite werken (unit-tests op SQLite, migratietests op SQL Server in CI).
- `GROVIA_DEV_GEBRUIKER` mag alleen lokaal: de app weigert te starten als die gezet is én `GROVIA_OMGEVING=productie`.
- Endpoints onder `/api/intern/*` vereisen `X-Grovia-Sleutel` en zijn uitgezonderd van de ingebouwde login; alle andere `/api/*` vereisen een ingelogde gebruiker met een rol.
- Resourcegroep `grovia-beheer`, regio `westeurope`, namen `grovia-beheer-*`.

## Review Focus

- Een ingelogde gebruiker zonder rij in `gebruiker` (of met `actief = false`) krijgt 403, niet 200 → test in Task 4.
- `/api/intern/*` zonder of met een verkeerde sleutel: 401; vergelijking in constante tijd → test in Task 4.
- `GROVIA_DEV_GEBRUIKER` in productie: de app start niet → test in Task 2.
- Een mislukte migratie mag de draaiende revisie niet vervangen (entrypoint stopt met een foutcode) → Task 6.
- De deploy-workflow van de Functions mag niet afgaan op wijzigingen in `beheerapp/**` → Task 8.
- SPA-terugval: onbekende paden geven `index.html`, maar onbekende `/api/*`-paden geven 404 JSON → test in Task 5.

---

### Task 1: ADR, docs en mappen

- [ ] ADR-024 in `docs/DECISIONS.md` (gedaan bij het ontwerp).
- [ ] `beheerapp/README.md`: doel, mappen, lokaal draaien, testen, uitrollen, secrets (namen, geen waarden).
- [ ] `.gitignore`: `beheerapp/frontend/node_modules/`, `beheerapp/frontend/dist/`, `beheerapp/backend/.venv/`, `.env`.
- [ ] DOC-SIGNALS: ARCHITECTURE krijgt een onderdeel "Beheerapp" en de sectie Infrastructuur.

### Task 2: Backend-skelet met instellingen en health

**Files:** `beheerapp/backend/pyproject.toml` (of `requirements.txt` + `requirements-dev.txt`), `app/main.py`, `app/instellingen.py`, `tests/test_health.py`, `tests/test_instellingen.py`

- [ ] Test eerst: `GET /api/health` geeft `{"status": "ok", "database": "ok"|"fout"}` en status 200; database-check via `SELECT 1`, met een korte time-out.
- [ ] Test eerst: instellingen met `GROVIA_DEV_GEBRUIKER` en `GROVIA_OMGEVING=productie` geven een fout bij het laden.
- [ ] `instellingen.py` met pydantic-settings: `GROVIA_OMGEVING`, `GROVIA_DATABASE_URL` (lokaal) of `GROVIA_SQL_SERVER` + `GROVIA_SQL_DATABASE` (Azure, MI), `GROVIA_INTERN_SLEUTEL`, `GROVIA_DEV_GEBRUIKER`.
- [ ] `pytest` groen; `ruff` schoon.

### Task 3: Database-laag en eerste migratie

**Files:** `app/database.py`, `app/modellen.py`, `alembic.ini`, `migraties/env.py`, `migraties/versions/0001_gebruiker.py`, `tests/test_database.py`

- [ ] Engine-fabriek: in Azure `mssql+pyodbc` met `Driver={ODBC Driver 18 for SQL Server};Authentication=ActiveDirectoryMsi;Encrypt=yes`; lokaal de URL uit `.env`; in tests SQLite in het geheugen.
- [ ] Model `gebruiker`: `id` (int, PK), `email` (uniek, kleine letters), `naam`, `rol` (`beheerder`/`lezer`, check-constraint), `actief` (bool), `aangemaakt_op`.
- [ ] Alembic: `0001_gebruiker`; `env.py` leest dezelfde engine-fabriek.
- [ ] Test: `alembic upgrade head` en `downgrade base` op SQLite; e-mail wordt genormaliseerd.

### Task 4: Login, rollen en interne sleutel

**Files:** `app/beveiliging.py`, `tests/test_beveiliging.py`

- [ ] Test eerst: header `X-MS-CLIENT-PRINCIPAL` (base64-JSON van Container Apps) → e-mail uit de claims (`emails`, `email` of `preferred_username`).
- [ ] Test eerst: gebruiker met rol → 200 op `GET /api/ik`; onbekend of inactief → 403; geen header → 401.
- [ ] Test eerst: `require_rol("beheerder")` weigert een `lezer`.
- [ ] Test eerst: `/api/intern/ping` zonder/met verkeerde/met goede `X-Grovia-Sleutel` → 401/401/200 (`hmac.compare_digest`).
- [ ] Lokaal: `GROVIA_DEV_GEBRUIKER` vervangt de header.

### Task 5: Frontend-skelet

**Files:** `beheerapp/frontend/` (Vite React TS), `app/main.py` (statische bestanden)

- [ ] Vite + React + TypeScript; stijl uit de mock-up (`docs/mockups-abonnementen/beheer.html`): donkere zijbalk, licht werkvlak, Figtree, Grovia-oranje.
- [ ] Startpagina: zijbalk met de toekomstige onderdelen (uitgegrijsd), kaart "Ingelogd als … (rol)" via `GET /api/ik`, kaart "Database: ok" via `/api/health`, uitlogknop naar `/.auth/logout`.
- [ ] FastAPI serveert `frontend/dist` met SPA-terugval; test: `/onbekend` → `index.html`, `/api/onbekend` → 404 JSON.
- [ ] `npm run build` en `npm run lint` schoon.

### Task 6: Container en lokaal draaien

**Files:** `beheerapp/Dockerfile`, `beheerapp/docker-compose.yml`, `beheerapp/entrypoint.sh`, `beheerapp/.env.example`

- [ ] Meertraps-Dockerfile: Node bouwt de frontend; `python:3.12-slim` met `msodbcsql18`, backend en `dist`. Draait als niet-root-gebruiker.
- [ ] `entrypoint.sh`: `set -e`, `alembic upgrade head`, daarna `uvicorn app.main:app --host 0.0.0.0 --port 8000`.
- [ ] `docker-compose.yml`: app + `mcr.microsoft.com/mssql/server:2022-latest` (testwachtwoord uit `.env`), healthcheck.
- [ ] Bewijs: `docker compose up` → `/api/health` geeft `database: ok`; migratie zichtbaar in de log.

### Task 7: Infra als code

**Files:** `beheerapp/infra/main.bicep`, `beheerapp/infra/main.bicepparam`, `beheerapp/infra/sql-gebruiker.sql`

- [ ] Log Analytics-werkruimte; ACR Basic (admin uit); Container Apps-omgeving (consumption) gekoppeld aan Log Analytics.
- [ ] Container App: system-assigned identity met `AcrPull` op het register; ingress extern op poort 8000; min 0, max 2 replica's; secrets `grovia-intern-sleutel`; omgevingsvariabelen `GROVIA_OMGEVING=productie`, `GROVIA_SQL_SERVER`, `GROVIA_SQL_DATABASE`.
- [ ] SQL-server met alleen Entra-authenticatie (beheerder: Max, object-ID als parameter), firewallregel "Azure-diensten toestaan", database Basic.
- [ ] `sql-gebruiker.sql`: `CREATE USER [grovia-beheer-app] FROM EXTERNAL PROVIDER` met `db_datareader`, `db_datawriter`, `db_ddladmin` — eenmalig te draaien.
- [ ] `az bicep build` en `az deployment group what-if` zonder fouten.

### Task 8: Uitrol via GitHub Actions

**Files:** `.github/workflows/beheerapp.yml`, `.github/workflows/deploy.yml`

- [ ] `beheerapp.yml` op push naar `main` met `paths: beheerapp/**` en handmatig (`workflow_dispatch`): backend-tests, frontend-build, migratietest tegen een SQL Server-servicecontainer, image bouwen, naar ACR pushen (tag = commit-SHA), `az containerapp update --image`.
- [ ] `deploy.yml` (Functions): `paths-ignore: beheerapp/**`.
- [ ] Bestaande Azure-inloggegevens uit GitHub Secrets hergebruiken; de service principal krijgt `AcrPush` en `Contributor` op `grovia-beheer`.

### Task 9: Eerste uitrol (kost geld; akkoord van Max op 2026-12-01)

- [ ] Resourcegroep `grovia-beheer` aanmaken; `az deployment group create` met de Bicep.
- [ ] `sql-gebruiker.sql` draaien als Entra-beheerder.
- [ ] Eerste image via de workflow; `/api/health` op het standaardadres van de Container App geeft `database: ok`.
- [ ] Kosten in Azure Cost Management controleren na een paar dagen.

### Task 10: Login en adres (deels door Max)

- [ ] **Max:** externe tenant aanmaken in de Entra-portal (± 10 minuten).
- [ ] App-registratie in de externe tenant, gebruikersstroom (e-mail met wachtwoord of eenmalige code), MFA met e-mailcode; Berry, Jeffry en Max als gebruikers.
- [ ] Container App: ingebouwde login (OpenID Connect naar de externe tenant), uitzonderingen `/api/health` en `/api/intern/*`.
- [ ] Rijen in `gebruiker` voor Max, Berry en Jeffry (seed-commando, geen klantdata).
- [ ] **Max:** bij Vimexx een CNAME `intern` en een TXT `asuid.intern`; daarna het eigen domein met beheerd certificaat koppelen.
- [ ] Bewijs: inloggen op `https://intern.grovia.nl` met MFA, startpagina toont naam en rol; zonder rol 403.

---

## GRO-126: Ixly spiegelen (na Task 9)

### Task 11: Ixly-tabellen en interne endpoints

- [ ] Migratie `0002_ixly`: `ixly_kandidaat`, `ixly_taak`, `ixly_score` (zie spec).
- [ ] `POST /api/intern/ixly/aanmelding`, `/status`, `/scores` met upsert op order-ID of assignment-uuid; tests voor dubbele aanroepen en gedeeltelijke payloads.

### Task 12: Functions sturen een kopie

- [ ] `grovia_shared/beheerapp.py`: `stuur_kopie(pad, payload)` met korte time-out; fouten worden gelogd en nooit doorgegeven.
- [ ] Aanroepen in `ixly-aanmelding`, `ixly-status` en `ixly-scores` na het eigen werk; bestaande tests blijven groen, nieuwe test: een falende beheerapp verandert het antwoord niet.
- [ ] `BEHEERAPP_URL` en `BEHEERAPP_SLEUTEL` als GitHub Secrets en in `deploy.yml`.

### Task 13: Historie importeren

- [ ] `beheerapp/scripts/importeer_ixly_scores.py`: leest een CSV-export van "Ixly Scores" en stuurt hem naar `/api/intern/ixly/scores` met `bron = import`; droogloop-optie die alleen aantallen toont.
- [ ] **Max:** export maken en het script draaien; alleen de aantallen komen in de overdracht.
