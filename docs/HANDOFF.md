# Handoff — Grovia Automations

## 2026-12-03 — Max

**Branch:** `handoff-2026-12-03` (op `main` `5beee4c`) · **Commit:** zie git log · **Build:** n.v.t. (`func start` is geen build); tests groen: GS 325, beheerapp 114 (Functions niet gedraaid: alleen docs gewijzigd) · **Status:** MVP draait; mock-ups abonnementen bijgewerkt op test.grovia.nl, project 1 wacht nog op de Subscriptions-licentie

### Wat er deze sessie is gebeurd

- **Besluiten van Grovia (1 en 2 december) vastgelegd** in het addendum bij ADR-025 en verwerkt in de mock-ups: prijs per training (maand speler € 12,75 / keeper € 14,75, bedrag = trainingen in de maand × prijs, startmaand naar rato), jaar € 460 / € 540 (40 × € 11,50 / € 13,50, twaalf maanden vanaf de start, geen verrekening), pauze alleen op aanvraag zonder incasso, testdagen, afdracht per training per club.
- **Agenda in de mock-ups** (`d01b417`): op de productpagina een schakelaar Tabel/Agenda bij "Wat betaal je per maand?"; in Mijn account een pagina Agenda met maandkalenders per kind en één knop "Zet in je agenda" met de keuze Google, Apple, Outlook of een .ics-download. Gedeelde code in `docs/mockups-abonnementen/agenda.js`.
- **Testdag in een tweede academiekleur, vandaag als stip, FAQ** (`5beee4c`): "Goed om te weten" op de productpagina is een uitklapbare lijst met negen veelgestelde vragen geworden. Tweede kleur per academie in `academie.js` (`tweede`).
- **Alles staat op https://test.grovia.nl/mockups/** (geüpload via DirectAdmin; bestandsgroottes op de server gecontroleerd tegen de repo).

### Git wijzigingen

`git diff --stat 87e5d86 HEAD`: 9 bestanden, +419 / −121, alleen `docs/` (DECISIONS, spec domeintabellen, mock-ups). Alles op `main` en gepusht.

### Open items / Next steps

1. **Telling GRO-126** (vandaag, na de run van 07:00): aantallen in de database tegenover de Sheet, dan GRO-126 naar Done.
2. **Licentie WooCommerce Subscriptions kopen** (Max). Blokkeert GRO-104, project 1 en GRO-127 stap 2. In de GRO-104-spike ook het wisselende maandbedrag (4 of 5 trainingen) met Subscriptions en Mollie-incasso uitzoeken.
3. **Grovia laten bevestigen wat de mock-ups nu aannemen**: de tweede kleuren (zwart voor Schagen United en SVW'27, donkerblauw voor Kolping), de data van de testdagen (nu de eerste training van maart en juni), de plek bij een training in de agenda, en hoe ouders bericht krijgen als een training op het laatste moment niet doorgaat (mock-up: per mail). Plus de open punten onder "Wat jullie nog kiezen" op elke pagina.
4. **Berry en Jeffry op intern.grovia.nl** laten aanmelden en de rol beheerder geven; daarna meerwerk accorderen en GRO-129 bouwen.
5. **Facturen registreren** op de projectpagina en **tickets in Review nalopen** (Max).

### Belangrijke context die niet mag verdwijnen

- **Agenda koppelen is een abonnement op een .ics-link**: de agenda-app bepaalt hoe vaak hij ververst (Google 8 – 24 uur, Apple instelbaar, Outlook enkele uren). Een afgelaste training op het laatste moment komt dus niet op tijd door; daarvoor blijft een bericht nodig. Bouwen kost een paar uur zodra de lessen in de database staan (GRO-121), waarschijnlijk meerwerk. De link moet buiten de login bereikbaar zijn: per ouder een geheime, intrekbare link, bij voorkeur zonder kindernamen in de titel.
- **Eén klik is niet haalbaar**: altijd klik + bevestigen in de agenda-app. Google Agenda op Android kan zelf geen abonnement toevoegen; dat gaat via Google Agenda in de browser.
- **Mock-ups uploaden naar test.grovia.nl**: via DirectAdmin (web0102.zxcs.nl:2222, Max logt zelf in), `POST /CMD_FILE_MANAGER` met `action=edit`, pad `/domains/grovia.nl/public_html/test/mockups`. De map staat achter een wachtwoord (401), dus controleren op bestandsgrootte via `CMD_API_FILE_MANAGER?json=yes`.

## 2026-12-02 — Max

**Branch:** `afsluiting-2026-12-02` (op `main` `960cda0` + deploy-fix) · **Commit:** zie git log · **Build:** n.v.t. (`func start` is geen build); tests groen: Functions 154, GS 325, beheerapp 114 · **Status:** MVP draait; project 1 wacht op de Subscriptions-licentie, project 2 deels live op intern.grovia.nl

### Wat er deze sessie is gebeurd

- **Beheerapp live op https://intern.grovia.nl** (GRO-116, GRO-118): één container (FastAPI + React) op Azure Container Apps, Azure SQL Basic via managed identity, login via Entra External ID met tweestapsverificatie, eigen certificaat, één replica warm van 06:00 tot 23:00 (± € 3,50 per maand, besluit Max). ADR-024.
- **Ixly gespiegeld naar de database** (GRO-126): de drie Ixly-Functions sturen best effort een kopie, historie van "Ixly Scores" geïmporteerd (90 rijen, met namen). Ixly-overzicht in de app achter een voorproef-vlag, alleen voor Max (GRO-128).
- **Basistabellen** ouder, kind, academie, tarief, periode, les (GRO-127 stap 1, ADR-025): per kalendermaand factureren, eigen id met WooCommerce-ID als koppelveld, één ouder per kind, statussen letterlijk uit Subscriptions. Startdata seizoen 2627 staat in Azure.
- **Projectpagina** (GRO-130, ADR-026): voortgang per scope-onderdeel, uren tegenover het maximum, meerwerk met akkoord van Grovia, facturen, verborgen project 3. Uren tot nu toe geboekt (zie hieronder). Verder: score-ophaling roteert per dag (Scores.gs, door Max geplakt), dag-afsluiting gedaan (11 signals).

### Git wijzigingen

`git diff --stat` sinds 1 december: 53 bestanden, +5443 / −165 (beheerapp, Functions-kopie, Apps Script, docs). Alles op `main` en uitgerold, behalve deze afsluitbranch (deploy-fix `docs/**` en deze handoff).

### Open items / Next steps

1. **Licentie WooCommerce Subscriptions kopen** (Max). Blokkeert GRO-104, heel project 1 en GRO-127 stap 2.
2. **Berry en Jeffry laten aanmelden op intern.grovia.nl**, daarna met `beheerapp/scripts/gebruiker-azure.sh` de rol beheerder geven. Dan kunnen zij de twee meerwerkvoorstellen accorderen ("Testomgeving en updates" 5,25 u, "Academies en tarieven beheren" 4 u); daarna GRO-129 bouwen.
3. **3 december: telling GRO-126** na de dagelijkse run (database tegenover Sheet), dan GRO-126 naar Done.
4. **Facturen tot nu toe registreren** op de projectpagina (Max).
5. **Tickets in Review nalopen** en op Done zetten: GRO-118, 126, 127, 128, 130.
6. **Azure-kosten van `grovia-beheer` checken** over een paar dagen (verwacht € 12 à 14 per maand).

### Belangrijke context die niet mag verdwijnen

- **Uren op de projectpagina zijn een schatting** (mensequivalent plus Max' eigen tijd), geen gemeten tijd. De afspraak met Grovia noemt "werkelijke uren"; Max stemt dit nog af. Stand: project 1 2,5 u (+5,25 u meerwerk ter akkoord), project 2 15 u, verborgen project 3 "Overgang Sheet naar Beheer App" 3,5 u (GRO-126).
- **Accorderen kan alleen een beheerder die niet in `GROVIA_PROJECTBEHEER` staat**; Max ziet daarom zelf geen akkoordknoppen.
- **Bij een volgende Bicep-uitrol** `voorproefGebruikers` en `projectBeheer` meegeven, anders vallen Ixly-scherm en projectbeheer weg (README, "Latere Bicep-uitrol").
- **Migraties altijd ook tegen SQL Server testen** (Azure SQL Edge lokaal): de downgrade van 0006 faalde in CI omdat SQL Server een kolom met default pas loslaat na `mssql_drop_default`.
- **Max' Azure CLI staat vaak op een ander abonnement**: gebruik `--subscription "greit abonnement"` per commando of `ABONNEMENT=... gebruiker-azure.sh`, nooit `az account set`.
- **Interne API voor de agent** (`/api/intern/uren`, `/meerwerk`): boeken alleen na akkoord van Max; sleutel via `az containerapp secret show`, nooit tonen of opslaan.

## 2026-11-26 — Max

**Branch:** `main` · **Commit:** `e2359b3` (laatste; deze sessie verder niets gecommit) · **Build:** 🟡 `node --test tests/gs/*.test.js` 321 passed, 0 failed; pytest niet gedraaid: `venv/` bestaat niet in deze checkout · **Status:** MVP draait; voorstel abonnementen ligt bij Grovia

### Wat er deze sessie is gebeurd

- **Abonnementen in plaats van cycli uitgewerkt** (na het overleg van 10 november): klikbare voorbeelden van de beheeromgeving en Mijn account, een realisatiepagina en een presentatie in `docs/voorstel-abonnementen/` (commit `e2359b3`), gehost achter een wachtwoord op vm_azure (Caddy, `/srv/grovia-concept`).
- **Afspraak met Berry (19 november):** werkelijke uren tegen € 70 met een maximum per project, uren boven het maximum voor Max, geen belang in Grovia. Daarna besloten: project 1 (abonnementen verkopen) max 36 uur, project 2 (de volledige beheerapp met eigen database) max **39 uur** in plaats van de eerder genoemde 24; samen 75 uur, € 5.250, te betalen als € 750 per maand gedurende 7 maanden.
- **Voorstel als slide-deck in Grovia-stijl** (28 slides, privé artifact): https://claude.ai/artifact/KRU3vzceSKEePA5LL8mSXo. Bevat waar het nu staat, twee projecten, zes schetsen (drie Mijn account, drie beheerapp naar het klikbare voorbeeld), de scope (1.1 – 1.15 en 2.1 – 2.8), planning, investering, afspraken en de keuzes van Grovia. Ook een los scopedocument: https://claude.ai/artifact/QRarfJHZvYtmELAFXZFjvJ (achterhaald, zie open items).
- **Uit de scope gehaald op verzoek van Max:** automatische korting op evenementen en eigen mails in FunnelKit (ouders krijgen de standaardmails van WooCommerce Subscriptions).

### Git wijzigingen

Niet gecommit: `.gitignore` (+`docs/voorstel-intern/` en `kosten.html`), `docs/voorstel-abonnementen/beheer.html` en `index.html` (kosten-kaart, commentaar weg). Het deck en `docs/voorstel-intern/` staan bewust buiten git.

### Open items / Next steps

1. **Berry laten weten dat project 2 nu 39 uur is** (hij ging akkoord met 24) en het deck delen via het Share-menu van het artifact. Daarna kan het als PDF worden gedownload.
2. **Keuzes van Grovia ophalen, uiterlijk 4 december:** prijs per 4 weken, minimale looptijd, startdatum, pauze, Ixly voor SVW, instapkosten, datum cyclus 3, voorwaarden laten toetsen, SEPA-incasso activeren in Mollie.
3. **Toegang regelen vóór 7 december:** een staging-kopie van grovia.nl bij Vimexx (WP-admin, SFTP, database), het Vimexx-paneel (echte cron, WAF-uitzondering, back-up), de licentie van WooCommerce Subscriptions via het Woo-account van Grovia, de Mollie-test-API-sleutel en leestoegang tot het dashboard. Voor project 2: rechten op het Azure-abonnement van Grovia en DNS voor een subdomein.
4. **Vimexx-verzendlimiet uitzoeken:** de mails van WooCommerce Subscriptions gaan via hetzelfde mailaccount dat nu al tegen de limiet loopt.
5. **Vóór de bouw de live router controleren** (TODO: overschreven sinds 25 september). Abonnementen leunen op dezelfde keten.
6. **Losse scope-artifact bijwerken of weggooien**: daar staan de evenementenkorting, de FunnelKit-mails en project 2 als WordPress-versie van 24 uur nog in.
7. **Wijzigingen in `.gitignore`, `beheer.html` en `index.html` committen**, en main pushen (13 commits vooruit, start de Azure-deploy).

### Belangrijke context die niet mag verdwijnen

- **WooCommerce Subscriptions zet twee kinderen in één bestelling in één abonnement** als ze hetzelfde schema hebben. Per kind een eigen abonnement (scope 1.3) is dus maatwerk.
- **Pauze met einddatum en een minimale looptijd zijn geen standaardfuncties** van Subscriptions; dat gaat via de Action Scheduler. Dit is het grootste risico in de 36 uur, samen met de koppelingen (1.13 – 1.15).
- **iDEAL als eerste betaling met daarna incasso** staat niet letterlijk in de documentatie van de Mollie-plugin. Test dat als eerste op staging.
- **De testrouter leest de schoolcode als twee letters**, dus SVW gaat daar mis; een abonnement zonder `pa_inschrijving`-fase krijgt geen testuitnodiging. Een verlenging is een nieuwe order en mag Ixly en WhatsApp niet opnieuw starten.
- **Het deck is een Slides-artifact**: bronbestanden staan in de scratchpad van deze sessie, een kopie voor lokale controle in `docs/voorstel-intern/deck-preview/` (gitignored). Max bewerkt het deck ook zelf in de browser: lees het artifact altijd eerst opnieuw voordat je publiceert.
- **Licentie Subscriptions** is ongeveer € 250 per jaar; die, de Azure-hosting van de beheerapp en de Mollie-kosten betaalt Grovia zelf.

## 2026-10-15 — Max

**Branch:** `main` · **Commit:** deze docs-commit (geen codewijzigingen) · **Build:** 🟢 `venv/bin/pytest tests/ -q` 144 passed, 0 failed; `node --test tests/gs/*.test.js` 293 passed, 0 failed · **Status:** MVP — SVW-groepsapp-uitnodiging gerepareerd in FunnelKit

### Wat er deze sessie is gebeurd

- **Melding van Berry:** niemand die zich aanmeldde voor de SVW-proeftrainingen kreeg een WhatsApp-uitnodiging voor de groepsapp.
- **Wat in orde bleek:** de live `grovia-automations.php` (v1.7, plugin-editor) is gelijk aan de repo-versie, met `svw27-academie → SVW` en `proef-training` alleen in de assessment-uitsluiting. De twee SVW-producten (speler 1452, keeper 1454) hebben de categorieën `svw27-academie` + `voetbaltraining`/`keeperstraining` + `proef-training`, dus de PHP zet `WA_SVW_VT` of `WA_SVW_KT`.
- **Oorzaak:** in FunnelKit-automation "Groepsapp Uitnodiging" (#6) ontbrak `WA_SVW_VT` in de trigger-tags. De SVW-tak die op 25 september was gebouwd, werd daardoor nooit bereikt. Voor keepers (`WA_SVW_KT`) was er bovendien geen tak.
- **Fix (live, buiten de repo):** Max heeft `WA_SVW_VT` en `WA_SVW_KT` aan de trigger toegevoegd. Claude bouwde via de browser de keeperstak (voorwaarde `WA_SVW_KT` → gekopieerde HTTP-stap → `WAGroep_SVW_KT` toevoegen → `WA_SVW_KT` verwijderen). Max heeft daarna de ontbrekende `WAGroep_SVW_KT`-check ervoor gezet. Na afloop teruggelezen via de FunnelKit-API: de structuur klopt. Vastgelegd als aanvulling op ADR-017.

### Git wijzigingen

Alleen docs: `docs/HANDOFF.md`, `docs/DECISIONS.md` (aanvulling ADR-017), `docs/TODO.md`.

### Open items / Next steps

1. **Gemiste SVW-aanmelders alsnog uitnodigen (Max):** bij contacten die al `WA_SVW_VT`/`WA_SVW_KT` hebben, de tag verwijderen en opnieuw toevoegen. De trigger reageert alleen op het toevoegen van een tag, dus bestaande tags doen niets.
2. **Testorder op beide SVW-proeftrainingsproducten** (speler en keeper, met een eigen nummer) om de hele keten te verifiëren. Dit stond al open in TODO.
3. **Berry antwoorden:** oorzaak gevonden en opgelost, en de gemiste aanmelders krijgen de uitnodiging alsnog.
4. Overige items ongewijzigd: zie `## Next Up` in `docs/TODO.md`.

### Belangrijke context die niet mag verdwijnen

- **Nieuwe academie = drie dingen in FunnelKit:** trigger-tags (`WA_<school>_VT` én `_KT`), een tak per type en de `WAGroep_<school>_<type>`-tags. Een tak zonder trigger-tag gaat stil mis.
- **Keepers en spelers van SVW zitten in dezelfde groep** (zelfde groepslink). Komt er een aparte keepersgroep, pas dan de HTTP-stap van de keeperstak aan.
- **Keeperstak wijkt licht af:** als `WAGroep_SVW_KT` al aanwezig is, eindigt de tak zonder `WA_SVW_KT` te verwijderen. De andere takken verwijderen de WA-tag wel. Functioneel onschuldig.
- **FunnelKit-config uitlezen:** `GET /wp-json/autonami-app/automation/<id>/` met de wp-admin-nonce geeft de volledige stappen, links en trigger-tags als JSON. Dat is veel betrouwbaarder dan screenshots van het canvas. Let op: de HTTP-stappen bevatten de Azure function key in de URL, dus niet naar docs kopiëren.
- **FunnelKit-editor is traag:** wacht na elke wijziging tot "Updating automation…" weg is, anders wordt een nieuwe stap leeg opgeslagen ("Not Configured"). Een stap overnemen gaat het makkelijkst via ⋮ → Copy en dan "Paste Here".

## 2026-10-08 — Max

**Branch:** `main` · **Commit:** `d286025` (2 code-commits + deze handoff-commit) · **Build:** 🟢 `venv/bin/pytest tests/ -q` 144 passed, 0 failed; `node --test tests/gs/*.test.js` 293 passed, 0 failed · **Status:** MVP — verplichte keuze speler/keeper voor evenementen gebouwd en live

### Wat er deze sessie is gebeurd

- **Keuze speler/keeper op de productpagina (verzoek Berry, ADR-019).** Nieuw blok in `plugins/hello-elementor-child/functions.php` ("GROVIA - Keuze speler of keeper"): staat een product in de WooCommerce-categorie `keuze-speler-keeper`, dan krijgt de productpagina twee radioknoppen (Speler/Keeper, verplicht via `required` + servervalidatie). De keuze komt in winkelwagen, order en mails als "Speler of keeper". Max heeft het geplakt en live getest op "LED Event": het werkt.
- **Labels wit gemaakt** (`color:#fff;opacity:1`): het thema liet de labeltekst bijna onleesbaar grijs zien op de donkere achtergrond. Deze wijziging is als losse regel aan Max gegeven.
- Gecontroleerd dat de nieuwe categorie niets anders in gang zet: `grovia-automations.php` reageert alleen op bekende slugs in `$school_map`, dus geen Ixly, welkomstmail, WhatsApp of Deelnemers-rij. Max bevestigt dat het puur om het aangeven van speler of keeper gaat.
- Notion: de eerste Notion-connector gaf een 404 op de Coding-pagina; de tweede connector werkt wel. Sessielog en ADR-019 zijn daarmee aangemaakt. De taak-sync is overgeslagen (alle nieuwe items zijn klein en staan als `(lokaal)` in TODO).

### Git wijzigingen

`git diff --stat HEAD~2 HEAD`: 1 bestand, `plugins/hello-elementor-child/functions.php` (+97). Plus deze handoff-commit (HANDOFF, TODO, DECISIONS, DOC-SIGNALS).

### Open items / Next steps

1. **Controleren dat de witte labels live staan** en Berry laten weten: bij een evenement de categorie "Keuze speler/keeper" aanvinken, verder niets.
2. **SVW-testorder plaatsen** — ongewijzigd, zie TODO.
3. **Uncommitted template-sync in `.claude/`** (9 gewijzigd, 4 nieuw) — bewust niet meegenomen in deze commit; beslissen: committen of terugdraaien.
4. Overige items ongewijzigd — zie `## Next Up` in `docs/TODO.md`.

### Belangrijke context die niet mag verdwijnen

- **De speler/keeper-keuze staat alleen op de orderregel** (meta-sleutel "Speler of keeper"), niet in de Deelnemers-sheet. De kolom `rol` in Deelnemers wordt nog steeds uit de categorie afgeleid (bijv. "Keeperstraining"). Gaan evenementen ooit wél door de keten, dan moet `Deelnemers.gs` deze ordermeta gaan lezen.
- **Geen PHP op deze Mac**: `php -l` kan niet; PHP-wijzigingen in het child-theme zijn alleen nagelezen en daarna live door Max getest.
- **Labels in het donkere thema**: losse `<label>`-elementen erven een grijze, doorschijnende stijl. Zet bij nieuwe velden expliciet `color:#fff;opacity:1`.
