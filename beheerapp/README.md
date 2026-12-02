# Beheerapp Grovia

De beheeromgeving voor Grovia (project 2, ADR-023 en ADR-024): één container op Azure Container Apps.
FastAPI levert `/api` en serveert de gebouwde React-app. De database is Azure SQL (Basic). De app
meldt zich daar aan met een managed identity, zonder wachtwoord (azure-identity haalt het token op en geeft het aan de ODBC-driver).

- Ontwerp: [`docs/superpowers/specs/2026-12-01-beheerapp-basis-design.md`](../docs/superpowers/specs/2026-12-01-beheerapp-basis-design.md)
- Plan: [`docs/superpowers/plans/2026-12-01-beheerapp-basis.md`](../docs/superpowers/plans/2026-12-01-beheerapp-basis.md)

## In Azure

| | |
|---|---|
| Resourcegroep | `grovia-beheer` (subscription "greit abonnement") |
| App | https://grovia-beheer.gentleground-4768c89e.westeurope.azurecontainerapps.io (later `intern.grovia.nl`, GRO-118) |
| Register | `groviabeheerds5zn2nevlr42.azurecr.io` |
| Database | `grovia-beheer` op `grovia-beheer-sql-pojzxwcrpeh5e.database.windows.net` (North Europe; West Europe nam op 1 december geen nieuwe SQL-servers aan) |
| Identiteit | `grovia-beheer-app` (user-assigned): AcrPull op het register, gebruiker in de database |

De interne sleutel staat alleen als secret `grovia-intern-sleutel` in de Container App
(`az containerapp secret show -n grovia-beheer -g grovia-beheer --secret-name grovia-intern-sleutel`).

## Mappen

| Map | Inhoud |
|---|---|
| `backend/` | FastAPI-app (`app/`), Alembic-migraties (`migraties/`), tests |
| `frontend/` | React + Vite + TypeScript |
| `infra/` | Bicep voor de resourcegroep `grovia-beheer`, en `sql-gebruiker.sql` |
| `Dockerfile`, `entrypoint.sh` | De container: eerst `alembic upgrade head`, dan uvicorn |
| `docker-compose.yml` | Lokaal draaien met een SQL Server-compatibele database |

## Lokaal

**Alleen de backend, met SQLite en een nep-gebruiker:**

```bash
cd beheerapp/backend
python3.12 -m venv .venv && .venv/bin/pip install -r requirements-dev.txt
GROVIA_DATABASE_URL=sqlite:///./lokaal.sqlite .venv/bin/alembic upgrade head
GROVIA_DATABASE_URL=sqlite:///./lokaal.sqlite .venv/bin/python -m app.beheer gebruiker-toevoegen max@voorbeeld.nl "Max" beheerder
GROVIA_DATABASE_URL=sqlite:///./lokaal.sqlite GROVIA_DEV_GEBRUIKER=max@voorbeeld.nl .venv/bin/uvicorn app.main:maak_app --factory --port 8010
```

Frontend erbij met hot reload: `cd beheerapp/frontend && npm install && npm run dev` (stuurt `/api` door naar poort 8000; pas `vite.config.ts` aan als je een andere poort gebruikt). Of eenmalig `npm run build`: FastAPI serveert dan `frontend/dist`.

**De hele container met database:**

```bash
cd beheerapp
cp .env.example .env   # vul een eigen testwachtwoord in
docker compose up --build
# http://localhost:8020
docker compose exec app python -m app.beheer gebruiker-toevoegen max@voorbeeld.nl "Max" beheerder
```

Lokaal draait Azure SQL Edge (werkt ook op Apple Silicon). CI test de migraties tegen SQL Server 2022.

## Testen

```bash
cd beheerapp/backend && .venv/bin/ruff check . && .venv/bin/pytest -q
cd beheerapp/frontend && npm run lint && npm run build
```

Met `GROVIA_TEST_DATABASE_URL` draaien de migratietests tegen die database in plaats van SQLite.

## Instellingen

Allemaal met het voorvoegsel `GROVIA_`:

| Variabele | Waar | Betekenis |
|---|---|---|
| `GROVIA_OMGEVING` | overal | `ontwikkeling`, `test` of `productie` |
| `GROVIA_DATABASE_URL` | lokaal, CI | volledige SQLAlchemy-URL |
| `GROVIA_SQL_SERVER`, `GROVIA_SQL_DATABASE` | Azure | server en database; aanmelden met de managed identity |
| `GROVIA_SQL_IDENTITEIT_CLIENT_ID` | Azure | client-ID van de user-assigned identity |
| `GROVIA_INTERN_SLEUTEL` | Azure (secret) | sleutel voor `/api/intern/*`, voor de Azure Functions |
| `GROVIA_LOGIN_ACTIEF` | Azure | `true` zodra de ingebouwde login aan staat; anders telt de login-header niet |
| `GROVIA_DEV_GEBRUIKER` | alleen lokaal | doet alsof deze gebruiker is ingelogd; de app weigert te starten als dit in productie gezet is |

## Login en rollen

De ingebouwde login van Container Apps zit vóór de app (GRO-118). Inloggen gaat via **Microsoft Entra External ID**:
een externe tenant **groviabeheer.onmicrosoft.com** (tenant-ID `c89633cd-5820-4453-91d9-00d9f7e65e45`), met de
app-registratie "Grovia beheerapp" (client-ID `34dff25c-4a0c-44dc-ae73-aadf0a00399d`, instellingen in `infra/app-registratie.json`; **ID tokens** moet aan staan) en de inlogstroom
"Grovia beheerapp inloggen": e-mail met wachtwoord, zelf aanmelden mag. MFA (code per e-mail) via de
voorwaardelijke-toegangsregel "MFA beheerapp" in die tenant. Let op: de issuer van een externe tenant is
`https://<tenant-ID>.ciamlogin.com/<tenant-ID>/v2.0` (tenant-ID als subdomein), niet `groviabeheer.ciamlogin.com`.

Iedereen kan een account aanmaken, maar alleen wie in de tabel `gebruiker` staat en actief is, komt erin; de rest
krijgt 403. De rol is `beheerder` of `lezer`. Uitgezonderd van de login: `/api/health`, `/api/leeft` en
`/api/intern/*` (die laatste met de eigen sleutel). De app vertrouwt de header `X-MS-CLIENT-PRINCIPAL` alleen als
`GROVIA_LOGIN_ACTIEF` aan staat.

**Iemand toegang geven** (Azure CLI op de Greit-tenant, Docker draaiend):

```bash
beheerapp/scripts/gebruiker-azure.sh berry@voorbeeld.nl "Berry" beheerder
beheerapp/scripts/gebruiker-azure.sh --uitzetten berry@voorbeeld.nl
```

Het script opent de firewall van de SQL-server even voor je eigen IP, zet de gebruiker met je Entra-token en sluit de
firewall weer. Lokaal: `python -m app.beheer gebruiker-toevoegen …` (zie hierboven).

Het client secret van de app-registratie verloopt op **1 december 2028**; vernieuwen in de externe tenant en opnieuw
uitrollen met `loginClientSecret`.

## Uitrollen

Bij een push naar `main` die `beheerapp/**` raakt, doet `.github/workflows/beheerapp.yml` het volgende:
1. Testen, met de migraties tegen SQL Server 2022.
2. Het image bouwen en naar het register pushen, met de commit-SHA als tag.
3. Een nieuwe revisie uitrollen en wachten tot `/api/health` `database: ok` geeft.

De migraties draaien bij het starten van de container. Mislukt een migratie, dan start de nieuwe revisie niet en
blijft de vorige draaien.

**Eerste keer (infra):**

```bash
az group create -n grovia-beheer -l westeurope
az deployment group create -g grovia-beheer -f beheerapp/infra/main.bicep \
  -p sqlLocatie=northeurope sqlBeheerderLogin=<upn> sqlBeheerderObjectId=<object-id> internSleutel=<sleutel> uitrolPrincipalId=<object-id van de GitHub-service principal>
# image bouwen en pushen (zie de workflow), daarna:
az deployment group create -g grovia-beheer -f beheerapp/infra/main.bicep \
  -p sqlLocatie=northeurope sqlBeheerderLogin=<upn> sqlBeheerderObjectId=<object-id> metApp=true image=<register>/beheerapp:<tag> internSleutel=<sleutel>
# eenmalig als Entra-beheerder in de database: beheerapp/infra/sql-gebruiker.sql
```

Gebruik in beide fases dezelfde `internSleutel` (minimaal 32 tekens, bijvoorbeeld `openssl rand -hex 32`). Zet daarna de repo-variabele `BEHEERAPP_UITROL` op `aan`; pas dan rolt de workflow uit. `loginActief=true` pas zetten als de ingebouwde login aan staat (GRO-118): tot die tijd negeert de app de login-header.

De service principal van GitHub Actions is `github-actions` (app-ID `ca2bb1f9-…`, **object-ID `d964147c-b160-4bf0-bd2e-8e2a06c67ff3`**; `uitrolPrincipalId` vraagt het object-ID). Hij heeft `Contributor` op `grovia-beheer` nodig (voor `az containerapp update`) en `AcrPush` op het register. Beide zijn op 1 december met de hand gezet; laat `uitrolPrincipalId` daarom leeg bij een nieuwe Bicep-uitrol (anders meldt Azure dat de toewijzing al bestaat). Alleen bij een nieuwe resourcegroep vul je hem in.

## Kosten

Ongeveer € 9 à 10 per maand: Azure SQL Basic (± € 4,50) en ACR Basic (± € 4,60). Container Apps (consumption,
schaalt naar nul) en Log Analytics blijven binnen het gratis maandtegoed. Na stilte duurt de eerste aanvraag
enkele seconden (koude start).
