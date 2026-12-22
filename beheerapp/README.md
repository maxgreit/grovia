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
| `scripts/` | `gebruiker-azure.sh` (rollen in Azure) en `importeer_ixly_scores.py` (historie uit de Sheet) |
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
| `GROVIA_WORDPRESS_SLEUTEL` | Azure (secret) | sleutel van grovia.nl voor `/api/intern/wordpress` (GRO-132) |
| `GROVIA_WORDPRESS_TEST_SLEUTEL` | Azure (secret) | sleutel van test.grovia.nl; wat daarmee binnenkomt krijgt de testvlag (GRO-144). Leeg = test is losgekoppeld |
| `GROVIA_LOGIN_ACTIEF` | Azure | `true` zodra de ingebouwde login aan staat; anders telt de login-header niet |
| `GROVIA_VOORPROEF_GEBRUIKERS` | Azure | komma-gescheiden e-mailadressen die onderdelen in voorproef zien (Ixly-overzicht, GRO-128); de rest krijgt 404 |
| `GROVIA_PROJECTBEHEER` | Azure | komma-gescheiden e-mailadressen die op de projectpagina uren boeken, onderdelen bijwerken, meerwerk aanmaken en facturen registreren (GRO-130); los van de rollen |
| `GROVIA_DEV_GEBRUIKER` | alleen lokaal | doet alsof deze gebruiker is ingelogd; de app weigert te starten als dit in productie gezet is |

## Ixly spiegelen (GRO-126)

De Functions `ixly-aanmelding`, `ixly-status` en `ixly-scores` sturen na hun eigen werk een kopie naar de beheerapp (`grovia_shared/beheerapp.py`). Best effort: mislukt het, dan logt de Function een waarschuwing en blijft zijn antwoord gelijk. De Sheet blijft de bron voor de teamindeling.

| Endpoint (`X-Grovia-Sleutel`) | Van | Sleutel voor upsert |
|---|---|---|
| `POST /api/intern/ixly/aanmelding` | ixly-aanmelding | order-ID (`ixly_kandidaat`), assignment-uuid (`ixly_taak`) |
| `POST /api/intern/ixly/status` | ixly-status | idem; maakt ontbrekende rijen aan voor orders van vóór het spiegelen |
| `POST /api/intern/ixly/scores` | ixly-scores | order-ID (`ixly_score`, bron `api`) |
| `POST /api/intern/ixly/scores-import` | importscript | seizoen + naam-slug (`ixly_score`) |

Resultaten met `fout` (Ixly even onbereikbaar) worden overgeslagen, zodat een storing nooit een goed antwoord overschrijft. Scores uit de API hebben een order-ID maar geen seizoen of naam-slug; rijen uit de import andersom. Ze worden niet aan elkaar gekoppeld zolang de Sheet bron is. Een ongeldige order in een batch wordt overgeslagen en geteld; de rest gaat door. Een afgeronde kandidaat of taak wordt niet teruggezet door een lege status.

**Bekende beperking.** 's Nachts (23:00–06:00) schaalt de app naar 0. Bij een koude start kan de eerste kopie de time-out van de Function (10 s) halen en verloren gaan. Status en scores komen bij de volgende ronde alsnog binnen; candidate-uuid en schoolcode van die ene aanmelding niet.

**Aanzetten.** Zet in GitHub de secrets `BEHEERAPP_URL` (`https://intern.grovia.nl`) en `BEHEERAPP_SLEUTEL` (dezelfde waarde als het Container Apps-secret `grovia-intern-sleutel`) en rol de Functions opnieuw uit. Zonder die secrets sturen de Functions niets.

**Historie importeren.** Download het tabblad "Ixly Scores" als CSV en draai:

```bash
BEHEERAPP_URL=https://intern.grovia.nl python3 beheerapp/scripts/importeer_ixly_scores.py ~/Downloads/export.csv
```

Het script vraagt de interne sleutel, stuurt ook `naam_kind` mee (tijdelijk bij de score, tot de kind-tabel van GRO-127) en toont alleen aantallen. Opnieuw draaien werkt rijen bij. Verwijder de CSV daarna.

## Domeintabellen (GRO-127)

Ontwerp en besluiten: ADR-025 en `docs/superpowers/specs/2026-12-02-domeintabellen-design.md`. Stap 1 staat (migratie 0004); abonnement, gebeurtenis en betaling kwamen met GRO-117 (migratie 0011). Verrekening blijft in de plugin (ADR-031).

| Tabel | Sleutel | Wat |
|---|---|---|
| `ouder` | `id`; `woo_klant_id` uniek waar gevuld | het betalende account: naam, e-mail, telefoon |
| `kind` | `id`; FK `ouder_id`; `wp_uuid` uniek waar gevuld | vast profiel: naam, geboortedatum, club, team; `wp_uuid` is het id van het profiel in WordPress (GRO-117); `naam_slug` alleen voor de overgang vanuit de Sheet |
| `academie` | `code` (KA, SU, SVW, MM) | naam, trainingsdag (1–7), tijd, locatie |
| `tarief` | `id`; uniek (academie, soort, `vorm`, `geldig_vanaf`) | prijs en afdracht **per training** in centen, per speler of keeper en per vorm (`maand`, `jaar`, `los`; migratie 0007, GRO-129) |
| `periode` | `id`; `maand` uniek | een kalendermaand van een seizoen; `factureren` nee in de zomerstop |
| `les` | `id`; uniek (academie, datum) | gepland, gegeven of uitgevallen, met reden |
| `abonnement` | `id`; `woo_abonnement_id` uniek waar gevuld; FK's kind, ouder, academie | stand uit Subscriptions: status letterlijk (`active`, `on-hold`, …), soort, vorm, start, volgende betaling, einde (migratie 0011, GRO-117) |
| `abonnement_gebeurtenis` | `id`; FK `abonnement_id` | wat er wanneer gebeurde: gestart, wacht_op_betaling, hervat, opgezegd, verlengd, mislukt, … |
| `betaling` | `id`; `woo_order_id` uniek waar gevuld | start- of verlengingsorder: bedrag en korting in centen, orderstatus letterlijk |
| `inschrijving` | `id`; `woo_regel_id` uniek; index `woo_order_id` | losse aankoop per orderregel (cyclus, strippenkaart, seizoenkaart): kind, academie, `pa_inschrijving`, soort, bedrag, orderstatus |

Startdata (academies en de twaalf maanden van een seizoen, augustus t/m juli; juli en augustus zonder facturatie) zet je eenmalig per seizoen. Het commando overschrijft niets wat er al staat:

```bash
python -m app.beheer startdata 2627
```

In Azure: `beheerapp/scripts/gebruiker-azure.sh --startdata 2627` (staat de Azure CLI op een ander abonnement, zet dan `ABONNEMENT="greit abonnement"` ervoor) (tijdelijke firewallregel en een Entra-token, net als bij gebruikers). Tarieven vult Grovia zelf in zodra de bedragen vastliggen.

## Koppeling met WooCommerce (GRO-117)

Ontwerp: `docs/superpowers/specs/2026-12-10-gro-117-woocommerce-koppeling-design.md`. WordPress stuurt; de beheerapp haalt niets op via de WooCommerce-API (WAF, 403).

| Route | Wie | Wat |
|---|---|---|
| `POST /api/intern/wordpress/abonnementen` | WordPress-sleutel | `{"abonnementen": [...]}`, hoogstens 50 per keer; per abonnement een momentopname met `ouder`, `kind` (uuid) en `betalingen`. Antwoord: aantallen `nieuw`, `bijgewerkt`, `overgeslagen` en `fouten` per abonnement |
| `POST /api/intern/wordpress/orders` | WordPress-sleutel | `{"orders": [...]}`, losse orders met per regel product, `inschrijving` (pa_inschrijving), academie, soort, bedrag en kind (uuid, of naam en geboortedatum); zelfde antwoord |

Idempotent: ouder op `woo_klant_id` (of op e-mail als die ouder nog geen account had), kind op `wp_uuid`, abonnement op `woo_abonnement_id`, betaling op `woo_order_id`. Een opname met een oudere `gewijzigd_op` dan de opgeslagen wordt overgeslagen. Statuswissels en verlengingen worden rijen in `abonnement_gebeurtenis`; `on-hold` betekent in Subscriptions "wacht op betaling" (een pauze laat het abonnement actief, ADR-032). Pauzes met hetzelfde `woo_abonnement_id` krijgen `abonnement_id`. Een kind zonder uuid (losse order) wordt herkend op ouder, naam en geboortedatum (ADR-029, punt 3) en krijgt de uuid zodra een abonnement hem meestuurt.

## Testgegevens van test.grovia.nl (GRO-144)

test.grovia.nl en grovia.nl sturen naar dezelfde beheerapp. De **sleutel** zegt welke site het is (ADR-039): test.grovia.nl heeft in `wp-config.php` als `GROVIA_BEHEER_SLEUTEL` een eigen sleutel, die in Azure als `GROVIA_WORDPRESS_TEST_SLEUTEL` staat (Bicep: `wordpressTestSleutel`). Wat met die sleutel binnenkomt, krijgt `test = 1` op `ouder`, `kind`, `abonnement`, `betaling`, `inschrijving` en `pauze` (migratie 0015). De plugin hoeft daarvoor niets te weten.

- **Apart:** test.grovia.nl is een kopie van live, dus klant-, abonnement- en ordernummers en kind-uuid's kunnen op beide gelijk zijn. De unieke sleutels gelden per omgeving (`test`, woo-id): een opname van test raakt nooit een echte rij. `GET /api/intern/wordpress` geeft elke site alleen zijn eigen pauzes.
- **Schermen:** Dashboard, Abonnementen, Deelnemers, Financieel (en export), Pauzes en Teamindeling tonen standaard alleen echte gegevens. De schakelaar "Toon testgegevens" onderin het menu toont **alleen** testgegevens, met een oranje balk bovenaan (keuze per browser). De API heeft daarvoor `?test=true`.
- **Bestaande rijen:** migratie 0015 markeert alles van daarvoor als test (tot dan stuurde alleen test.grovia.nl).
- **Opruimen:** `python -m app.beheer verwijder-testdata` telt per tabel wat er weg zou gaan; met `--ja` verwijdert hij het, in één transactie. Alleen rijen met de testvlag, plus gebeurtenissen van testabonnementen en handmatige groepen van testkinderen.
- **Koppeling met test verbreken:** het secret `GROVIA_WORDPRESS_TEST_SLEUTEL` weghalen (of `wordpressTestSleutel` leeg laten bij een infra-uitrol); test.grovia.nl krijgt dan 401.

## Abonnementen en deelnemers (GRO-120)

Scherm Abonnementen: lijst met tellers per status, zoeken (kind, ouder, e-mail of `#nummer`) en filter op academie; een la met de gegevens, de andere kinderen op het account en een tijdlijn (gebeurtenissen, betalingen met korting bij uitval, pauzes). Tab Deelnemers: één rij per kind met een abonnement of een losse inschrijving.

| Route | Wie | Wat |
|---|---|---|
| `GET /api/abonnementen?academie=&status=&q=` | iedereen met een rol | lijst (hoogstens 500) en tellers per status; de tellers volgen academie en zoekterm |
| `GET /api/abonnementen/{id}` | iedereen met een rol | detail met tijdlijn en `rechten` |
| `POST /api/abonnementen/{id}/pauze` | beheerder | `van` (vanaf vandaag), `weken` (1–13), `reden`, `toelichting`: een goedgekeurde pauze, zoals bij een aanvraag (GRO-112) |
| `POST /api/abonnementen/{id}/hervat` | beheerder | een lopende pauze eindigt gisteren; een pauze die nog moet beginnen wordt ingetrokken |
| `GET /api/deelnemers?academie=&q=` | iedereen met een rol | kinderen met hun abonnementen en laatste losse inschrijving |

Pauzeren schrijft niet naar WooCommerce: het abonnement blijft actief en WordPress neemt de pauze binnen een uur over (ADR-032). Hervatten gebeurt vanzelf op de einddatum.

## Dashboard (GRO-119)

Scherm **Dashboard** (menu, voor iedereen met een rol), te filteren op maand en academie.

| Route | Wie | Wat |
|---|---|---|
| `GET /api/dashboard?maand=JJJJ-MM&academie=` | iedereen met een rol | tegels, actieve abonnementen per maand (12 maanden tot en met de gekozen maand) en Aandacht nodig |

- **Tegels** volgen de statussen van WooCommerce Subscriptions, zodat ze naast de tellingen daar te leggen zijn: actief (`active`), gepauzeerd (een goedgekeurde pauze die vandaag loopt; on-hold is "wacht op betaling"), opgezegd (`pending-cancel`) en beëindigd (`cancelled`). Ontvangen = betalingen en losse orders met status `processing` of `completed` en een betaaldatum in de maand.
- **Per maand**: abonnementen die aan het eind van de maand liepen (start voor het einde, geen einddatum ervoor), plus nieuw en gestopt. Geannuleerd zonder einddatum telt tot de gebeurtenis geannuleerd of verlopen.
- **Aandacht nodig**: mislukte incasso's (on-hold, of de laatste betaling mislukt), pauzes die binnen 14 dagen aflopen, actieve abonnementen zonder (of met een verstreken) volgende incasso, open pauzeaanvragen en lesvrije periodes die binnen 30 dagen beginnen. Een item over een abonnement linkt naar `#abonnementen/<id>`, dat het abonnement opent.

## Financieel (GRO-123)

Scherm **Financieel** (menu, voor iedereen met een rol), per kalendermaand.

| Route | Wie | Wat |
|---|---|---|
| `GET /api/financieel?maand=JJJJ-MM` | iedereen met een rol | tegels, ontvangen en afdracht per academie, en 12 maanden ontvangen/korting/afdracht |
| `GET /api/financieel/export?maand=JJJJ-MM` | iedereen met een rol | CSV voor Excel (puntkomma's, komma als decimaal, UTF-8 met BOM): per academie, en per abonnee de trainingen en afdracht |

- **Ontvangen**: betalingen van abonnementen en losse orders met status `processing` of `completed` en een betaaldatum in de maand, inclusief 9% btw. **Korting en verrekening**: `betaling.korting_cent` (kortingsbonnen en verrekening bij uitval, GRO-121).
- **Afdracht abonnementen**: per training per abonnee de `afdracht_cent` van het tarief (academie, soort, vorm) dat op die datum gold. Een abonnee telt voor een training als het abonnement liep, er geen goedgekeurde pauze liep en het niet op betaling wachtte. Trainingen komen uit `les` (niet uitgevallen); van voor de eerste les in die tabel volgen ze uit de trainingsdag min de lesvrije periodes.
- **Afdracht cycli**: per betaald cyclusproduct of seizoenkaart (`inschrijving`) en per gedekte cyclus (tabel `cyclus`, regels van de teamindeling) de afdracht per cyclus uit het tarief met vorm `cyclus` (migratie 0014), teruggerekend naar de trainingen in die cyclus. Een maand krijgt het deel van zijn trainingen, afgerond zodat de maanden samen precies het bedrag per cyclus geven.

## Academies en tarieven (GRO-129)

Scherm **Academies** (menu, voor iedereen met een rol; alleen een `beheerder` wijzigt): links een tegel per academie met het clublogo (`frontend/public/logos/<code>.png`, van grovia.nl), rechts de gekozen academie met trainingsdag, tijd, locatie en actief, de tarieven van vandaag als tabel speler/keeper × vorm, en de geplande en eerdere tarieven. Het tarief dat vandaag geldt (per soort en vorm het laatste dat is ingegaan) staat gemarkeerd. Bedragen in euro's (`12,75`), opgeslagen in centen.

| Endpoint | Wie | Wat |
|---|---|---|
| `GET /api/academies` | elke rol | academies met tarieven (`geldt_nu`, `ingegaan`), `vandaag`, `rechten.wijzigen` |
| `PUT /api/academies/{code}` | beheerder | trainingsdag (1–7 of leeg), tijd (`HH:MM` of leeg), locatie, actief |
| `GET /api/academies/{code}/tarieven` | elke rol | tarieven van één academie, nieuwste eerst |
| `POST /api/academies/{code}/tarieven` | beheerder | `soort`, `vorm`, `bedrag`, `afdracht` (euro's), `geldig_vanaf`; dezelfde soort, vorm en datum nog eens geeft 409 |
| `DELETE /api/academies/{code}/tarieven/{id}` | beheerder | alleen een tarief dat nog niet is ingegaan; anders 409 |

Academies aanmaken of verwijderen gaat via de startdata.

**Lessen (GRO-122, ADR-030):** per academie de trainingen in `les`, uit de trainingsdag min de lesvrije periodes (`lesvrij`, per academie of voor alle academies) en min de maanden zonder facturatie (zomerstop in `periode`). Het scherm toont een seizoenskalender: per maand een rooster met trainingen, vervallen lessen en lesvrije dagen; klik op een training om hem met een reden te laten vervallen of terug te zetten. Bijwerken raakt alleen geplande lessen vanaf vandaag en gebeurt vanzelf (opslaan, lesvrije periode, `startdata`, openen).

| Endpoint | Wie | Wat |
|---|---|---|
| `GET /api/academies/{code}/lessen` | elke rol | per maand `factureren`, `aantal`, `uitgevallen` en `lessen` (id, datum, status, reden); en de lesvrije periodes die gelden |
| `PUT /api/academies/{code}/lessen/{id}` | beheerder | `uitgevallen` true met `reden`, of false om terug te draaien; een vervallen les telt niet mee voor de maand (verrekenen van een betaalde maand: GRO-121) |
| `GET /api/lesvrij` | elke rol | alle lesvrije periodes |
| `POST /api/lesvrij` | beheerder | `academie_code` (leeg = alle), `van`, `tot` (t/m), `omschrijving` |
| `DELETE /api/lesvrij/{id}` | beheerder | periode weg, lessen komen terug |

**WordPress (GRO-132):** `GET /api/intern/wordpress` met de eigen sleutel `GROVIA_WORDPRESS_SLEUTEL` (header `X-Grovia-Sleutel`; de sleutel van de Functions werkt hier niet, en andersom). Geeft per academie de lessen die doorgaan vanaf de 1e van de lopende maand, en het tarief van vandaag per soort voor maand en jaar. In Bicep de parameter `wordpressSleutel` (en `wordpressTestSleutel` voor test.grovia.nl, GRO-144): geef ze bij elke infra-uitrol mee, anders verdwijnt de sleutel en stopt de synchronisatie. "Vandaag" is de datum in Nederland.

## Projectpagina (GRO-130)

Menu-item "Project", voor iedereen met een rol: per project de voortgang (onderdelen 1.1–1.15 en 2.1–2.8), geboekte uren tegenover het maximum, meerwerk, en de facturen met wat nog te factureren is. Bedragen excl. btw.

- **Afspraak** (HANDOFF, 19 november): werkelijke uren tegen € 70 per uur, met een maximum per project (36 en 39 uur). Uren boven het maximum worden niet gefactureerd. Facturen zijn € 750 per maand over beide projecten samen; een factuur zonder project geldt voor beide.
- **Meerwerk** verhoogt het maximum zodra Grovia het accordeert. Uren op meerwerk tellen pas mee na akkoord van Grovia; uren binnen de scope hebben geen akkoord nodig.
- **Rechten:** alleen adressen in `GROVIA_PROJECTBEHEER` boeken uren, wijzigen onderdelen en uurtarief, stellen meerwerk voor en registreren facturen. Accorderen kan iedereen met de rol beheerder die níet in projectbeheer staat; zo keurt niemand zijn eigen meerwerk goed.
- **Onderdelen:** de tegel per project telt hoeveel onderdelen klaar, bezig en open zijn. De lijst zelf staat sinds 22 december 2026 niet meer in het scherm; de gegevens en `PUT /api/project/onderdelen/{id}` bestaan nog.
- **Urentabel:** toont per regel de week (ISO-week, afgeleid van de datum) en geen ticketnummer, want Grovia leest mee. Bij boeken en wijzigen kies je een datum; `ticket` bestaat alleen nog in de API.
- **Wijzigen:** urenregels (behalve geaccordeerde uren op meerwerk) en meerwerk dat nog voorgesteld is, via de knop Wijzigen. Na een besluit van Grovia ligt meerwerk vast.
- **Verplaatsen:** bij Wijzigen kies je een ander project of meerwerk. Uren op meerwerk (ook op meerwerk dat nog voorgesteld is) staan ter akkoord tot Grovia ze accordeert.
- **Verborgen project** (`project.zichtbaar = false`, nu project 3 "Overgang Sheet naar Beheer App"): werk voor een later project. Alleen projectbeheer ziet het; het telt niet mee in de totalen.
- **De agent** (na akkoord van Max, met de interne sleutel): `POST /api/intern/uren` (boeken, met `project_nummer`, `datum`, `minuten` in kwartieren, `omschrijving`, `ticket`), `GET /api/intern/uren` (lijst), `PUT /api/intern/uren/{id}` (corrigeren) en `POST /api/intern/meerwerk` (voorstellen). Accorderen kan alleen Grovia, in de app.

Startdata (projecten, maximum, uurtarief en de scope-onderdelen) eenmalig:

```bash
python -m app.beheer projectdata
```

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

**Latere Bicep-uitrol (huidige stand).** Geef alle parameters weer mee; een weggelaten parameter valt terug op zijn standaard en zet dan bijvoorbeeld de login, het domein of de warme replica uit:

```bash
az deployment group create -g grovia-beheer -f beheerapp/infra/main.bicep -p \
  sqlLocatie=northeurope sqlBeheerderLogin=<upn> sqlBeheerderObjectId=<object-id> \
  metApp=true image=<huidig image> internSleutel=<sleutel> \
  loginActief=true loginTenantId=<externe tenant> loginClientId=<client-ID> loginClientSecret=<secret> \
  eigenDomein=intern.grovia.nl eigenDomeinCertificaatId=<certificaat-ID> \
  wakkerVan=6 wakkerTot=23 voorproefGebruikers=<e-mailadressen> projectBeheer=<e-mailadres van Max>
```

Het huidige image: `az containerapp show -n grovia-beheer -g grovia-beheer --query "properties.template.containers[0].image" -o tsv`. Het certificaat-ID: `az containerapp env certificate list -n grovia-beheer-omgeving -g grovia-beheer --managed-certificates-only --query "[0].id" -o tsv`.

De service principal van GitHub Actions is `github-actions` (app-ID `ca2bb1f9-…`, **object-ID `d964147c-b160-4bf0-bd2e-8e2a06c67ff3`**; `uitrolPrincipalId` vraagt het object-ID). Hij heeft `Contributor` op `grovia-beheer` nodig (voor `az containerapp update`) en `AcrPush` op het register. Beide zijn op 1 december met de hand gezet; laat `uitrolPrincipalId` daarom leeg bij een nieuwe Bicep-uitrol (anders meldt Azure dat de toewijzing al bestaat). Alleen bij een nieuwe resourcegroep vul je hem in.

## Kosten

Ongeveer € 12 à 14 per maand: Azure SQL Basic (± € 4,50), ACR Basic (± € 4,60) en Container Apps (± € 3,50).
Van 06:00 tot 23:00 houdt een cron-regel één replica warm (Bicep-parameters `wakkerVan=6`, `wakkerTot=23`);
dat tarief geldt voor een replica die stilstaat, na het gratis maandtegoed. 's Nachts schaalt de app naar nul en
duurt de eerste aanvraag enkele seconden (koude start). Log Analytics blijft binnen het gratis tegoed.
