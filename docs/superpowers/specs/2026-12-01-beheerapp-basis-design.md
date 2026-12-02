# Beheerapp: de basis — ontwerp

**Datum:** 2026-12-01 · **Tickets:** GRO-116 (basis), GRO-126 (Ixly spiegelen) · **ADR:** ADR-024 · **Classificatie:** Architectural

## Probleem

Project 2 (ADR-023) vraagt een eigen beheerapp met database, login met tweestapsverificatie en rollen. De domeintabellen voor kinderen en abonnementen hangen af van de betaalstroom (GRO-104) en kunnen nog niet vastgelegd worden. Alles daaromheen kan wel: de app, de database, de uitrol en een eerste stuk echte data. Daarvoor is Ixly geschikt: die data is stabiel, zit nu verspreid over WooCommerce-order-meta en de Sheet, en raakt de abonnementen niet.

## Ontwerp

### Stack (ADR-024)

- **Eén container** op Azure Container Apps (consumption-plan, West-Europa): FastAPI (Python 3.12) levert `/api/*` en serveert de gebouwde React-app (Vite, TypeScript). Geen Static Web Apps.
- **Database:** Azure SQL Database, Basic (5 DTU, 2 GB). SQLAlchemy 2 en Alembic; stuurprogramma `pyodbc` met ODBC Driver 18.
- **Images:** Azure Container Registry Basic.
- **Infra als code:** Bicep in `beheerapp/infra/`, één resourcegroep `grovia-beheer` in de subscription van Max.
- **Uitrol:** GitHub Actions bij een push naar `main` die `beheerapp/**` raakt: testen, image bouwen, naar ACR, nieuwe revisie. De bestaande Functions-workflow negeert `beheerapp/**`.

### Toegang tot de database zonder wachtwoorden

- De SQL-server staat op **alleen Entra-authenticatie**. Max (of een groep) is Entra-beheerder.
- De Container App heeft een **system-assigned managed identity**, eenmalig als databasegebruiker aangemaakt (`CREATE USER ... FROM EXTERNAL PROVIDER`, rollen `db_datareader`, `db_datawriter`, `db_ddladmin`).
- De verbindingsstring bevat dus geen wachtwoord: `Authentication=ActiveDirectoryMsi`. Lokaal en in CI: een SQL Server-container met een testwachtwoord uit `.env` (nooit in de repo).
- **Migraties** draaien bij het starten van de container (`alembic upgrade head`, daarna `uvicorn`). Zo is er geen netwerktoegang vanuit GitHub naar de database nodig. Mislukt de migratie, dan start de revisie niet en blijft de vorige draaien.

### Login, tweestapsverificatie en rollen

- **Microsoft Entra External ID**: een externe tenant onder de tenant van Max. Berry en Jeffry loggen in met hun eigen e-mailadres (Vimexx-mailbox): e-mail met wachtwoord of eenmalige code, plus **MFA via e-mailcode**.
- De **ingebouwde login van Container Apps** (OpenID Connect naar de externe tenant) zit voor de hele app. FastAPI leest de gebruiker uit de header `X-MS-CLIENT-PRINCIPAL`.
- **Rollen** staan in de database (`gebruiker`: e-mail, naam, rol `beheerder` of `lezer`, actief). Een ingelogde gebruiker die niet in die tabel staat, krijgt 403. Zo beheren we de rollen in de app zelf, niet in Entra.
- **Uitzonderingen op de login:** `/api/health` en `/api/intern/*` (machine-naar-machine, met een eigen sleutel in de header `X-Grovia-Sleutel`, opgeslagen als secret in Container Apps en in de Function App).
- Lokaal: `GROVIA_DEV_GEBRUIKER=...` slaat de header over; die variabele bestaat in Azure niet, en de app weigert te starten als hij in productie gezet is.

### Adres

`intern.grovia.nl` als eigen domein op de Container App, met een beheerd certificaat. Bij Vimexx: een CNAME naar de app en een TXT-record `asuid.intern` voor de verificatie.

### Ixly spiegelen (GRO-126)

Eerst spiegelen: de Sheet blijft de bron voor de teamindeling, de database krijgt een kopie die vanaf nu vanzelf bijblijft.

- **Tabellen:** `ixly_kandidaat` (order-ID als sleutel, Ixly candidate-uuid, schoolcode, aangemaakt op), `ixly_taak` (assignment-uuid als sleutel, order-ID, taaknaam, afgerond, afgerond op) en `ixly_score` (order-ID, seizoen, naam-slug, de negen genormeerde schalen, levels voltooid en perfect, bron `api`/`handmatig`/`import`, opgehaald op). Seizoen en naam-slug kent alleen de Sheet; die blijven leeg bij het spiegelen en komen mee bij de import.
- **Schrijven:** de Functions `ixly-aanmelding`, `ixly-status` en `ixly-scores` sturen na hun eigen werk een `POST` naar `/api/intern/ixly/...` van de beheerapp. Dat is **best effort**: mislukt het, dan logt de Function een waarschuwing en geeft hij hetzelfde antwoord als nu. De live keten verandert dus niet.
- **Upsert:** de endpoints zijn idempotent (op order-ID of assignment-uuid), zodat dubbele aanroepen geen dubbele rijen geven.
- **Status zonder aanmelding:** een statusupdate voor een order die nog niet gespiegeld is, maakt de kandidaat- en taakrijen alsnog aan (zonder candidate-uuid en schoolcode). Zo komen ook orders van vóór het spiegelen in de database.
- **Historie:** een importscript (`beheerapp/scripts/importeer_ixly_scores.py`) leest een CSV-export van het tabblad "Ixly Scores". Max draait het zelf; de klantdata komt niet in de repo of in de sessie. Sinds GRO-128 gaat `naam_kind` wel mee, zodat het overzicht namen toont; de sleutel blijft seizoen + naam-slug. Bij GRO-127 verhuist de naam naar de tabel `kind`.

### Wat er nog níet in komt

Kinderen, ouders, abonnementen, lessen, verrekeningen en betalingen (wachten op GRO-104), de WooCommerce-koppeling (GRO-117), schermen behalve een startpagina die laat zien wie er ingelogd is en of de database bereikbaar is.

## Consequenties

- **Kosten per maand (schatting):** Azure SQL Basic ± € 4,50, ACR Basic ± € 4,60, Container Apps (consumption) binnen het gratis maandtegoed ± € 0, Log Analytics binnen de gratis 5 GB ± € 0. Samen ± € 9 à 10 per maand. Entra External ID is gratis tot 50.000 actieve gebruikers per maand.
- **Koude start:** met minimaal 0 replica's duurt de eerste aanvraag na stilte enkele seconden. Daarom houdt een cron-regel van 06:00 tot 23:00 (Amsterdamse tijd) één replica warm (± € 3,50 per maand bij 0,25 vCPU en 0,5 GB, na het gratis tegoed en tegen het tarief voor een stilstaande replica; hooguit ± € 10 als alles als actief telt). 's Nachts schaalt de app naar 0. Besloten door Max op 2 december.
- **Basic is klein** (5 DTU, 2 GB). Ruim genoeg voor enkele duizenden kinderen en jaren aan betalingen; opschalen naar S0 kan zonder migratie.
- **Twee plekken voor Ixly-data** zolang de Sheet bron is. Pas als de teamindeling uit de database leest, kan de Sheet-kant weg; dat is een eigen besluit.

## Documentatie

- ADR-024 in `docs/DECISIONS.md`.
- `beheerapp/README.md`: lokaal draaien, testen, uitrollen, secrets.
- ARCHITECTURE.md (via DOC-SIGNALS): nieuw onderdeel "Beheerapp" en de sectie Infrastructuur.

## Aannames en defaults

- Resourcegroep `grovia-beheer`, regio West-Europa, namen met voorvoegsel `grovia-beheer-`. Terugdraaien: de resourcegroep verwijderen.
- De Entra-beheerder van de SQL-server is Max zelf; later eventueel een groep.
- De externe tenant maakt Max aan in de Entra-portal (dat kan niet goed via de CLI). De app-registratie en de gebruikersstroom zet ik klaar zodra de tenant bestaat.
- MFA met e-mailcode in External ID: te controleren of dit zonder extra licentie kan in een externe tenant. Lukt het niet, dan valt de terugvaloptie op Microsoft- of Google-accounts als aanbieder (zij regelen dan de tweestapsverificatie).
