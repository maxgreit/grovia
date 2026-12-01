# Handoff — Grovia Automations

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

## 2026-09-30 — Max

**Branch:** `main` · **Commit:** `757110d` (2 commits deze sessie, gepusht — `main` staat gelijk aan `origin/main`) · **Build:** 🟢 `venv/bin/pytest tests/ -q` 144 passed, 0 failed; `node --test tests/gs/*.test.js` 293 passed, 0 failed · **Status:** MVP — Ixly-reminder-bug gevonden en verholpen, SVW-uitrol wacht alleen nog op de testorder

### Wat er deze sessie is gebeurd

- **SVW bevestigd live**: Max heeft `grovia-automations.php` geplakt in de Thema bestand editor en het Config-tabblad D:E aangevuld (`svw27-academie → SVW`). Alleen de testorder staat nog open (zie TODO).
- **Ixly-reminder-bug gevonden en opgelost (ADR-018).** Lev Klaver kreeg op 26-9 een automatische reminder met "Ixly staat nog open" terwijl Ixly's eigen `completed_at` al 24-9 was. Met `superpowers:systematic-debugging` live in de Sheet uitgezocht: geen batch-verhongering (~26 open rijen, ruim onder `ixly_batch_per_run`=50) — de dagelijkse check zag de rij dus wel, maar kreeg een verouderd antwoord van Ixly of miste een deelopvraging; de exacte oorzaak is niet met zekerheid vast te stellen (Application Insights-logs te kortlevend). Vangnet gebouwd: `grovia-herinnering` doet nu vlak vóór een "ixly"-reminder zelf een verse statuscheck (`ixly_api.haal_taken_details`) i.p.v. te vertrouwen op de mogelijk verouderde `ixly_af` uit de Sheet. `bepaal_afronding` en de per-taak-opvraging zijn verplaatst van `ixly-status` naar `grovia_shared/ixly_api.py`, zodat beide Functions exact dezelfde afrondingsdefinitie gebruiken (`ixly-status` behoudt dunne aliassen, bestaande tests ongewijzigd).
- **Geverifieerd dat het geen breder probleem is:** Max heeft "Grovia → Alles nu verversen" gedraaid (`magMailen=false`, dus geen mails) — 0 van de 26 open Ixly-rijen bleek bij een verse check alsnog afgerond. Het Lev Klaver-geval lijkt dus eenmalig, geen sluimerend probleem bij andere kinderen.
- **Git-pushprobleem gevonden en opgelost** (zie context hieronder) — niet code-gerelateerd, maar blokkeerde het pushen van bovenstaande fix.

### Git wijzigingen

`git diff --stat HEAD~2 HEAD`: 7 bestanden, 323 toevoegingen / 109 verwijderingen — `grovia-herinnering/__init__.py`, `grovia_shared/ixly_api.py`, `ixly-status/__init__.py`, `tests/test_grovia_herinnering.py` (+9 tests), `tests/test_ixly_api.py` (nieuw testblok), `docs/DECISIONS.md` (ADR-018), `docs/TODO.md`.

### Open items / Next steps

1. **Testorder SVW plaatsen** op een proeftrainingsproduct en de hele keten verifiëren (WhatsApp met juiste groepslink, geen Ixly-mail, welkomstmail, correcte rij in Deelnemers/Financieel/Dashboard) — zie TODO.
2. **Controleren of de Ixly-reminder-fix live staat** — `757110d` is gepusht, `.github/workflows/deploy.yml` rolt 'm automatisch uit; check de eerstvolgende workflow-run of de Azure-portal.
3. Overige items ongewijzigd — zie `## Next Up` in `docs/TODO.md` (bericht Berry/Jeffry, freddie-rood-rij, maatvelden `functions.php` live zetten). Vier doc-signals deze sessie toegevoegd (nu 6 onverwerkt totaal) — overweeg `/dag-afsluiting`.
4. **(Optioneel, niet urgent)** Uitzoeken waarom de `GreitMax`-SSH-sleutel bij GitHub nu als `maxfinnit` authenticeert i.p.v. `maxgreit` — de working fix (`id_rsa` via host-alias `github-maxgreit`) is voldoende voor nu, maar de onderliggende account/sleutel-koppeling bij GitHub is nooit rechtgezet.

### Belangrijke context die niet mag verdwijnen

- **"Alles nu verversen" (menu Grovia) is veilig voor ad-hoc verificatie**: draait `dagelijkseRun(false)` — ververst Ixly-status/dashboard/financieel, stuurt gegarandeerd geen mail (Stap 4 wordt expliciet overgeslagen bij `magMailen=false`). Handig vervolgens voor elke "is dit structureel of eenmalig"-vraag zonder risico.
- **Een laagresolutie-screenshot of dichtgeklapt menu is geen bewijs** — het "Grovia"-custom-menu laadde niet in de browserpane na een gid-wissel (custom menu's komen van `onOpen`, dat niet altijd opnieuw vuurt); Max moest het zelf in zijn eigen scherm aanklikken. Reken bij een custom Sheets-menu niet op zichtbaarheid in de pane, vraag het de developer te doen.
- **In Google Sheets: het "+"-icoon in de tabbladbalk maakt direct een nieuw leeg tabblad aan, zonder bevestiging.** Per ongeluk gebeurd deze sessie tijdens het zoeken naar het Log-tabblad; meteen weer verwijderd (rechtsklik tabblad → Verwijderen). Gebruik het lijst-icoon (☰) naast de tabbladen om te wisselen, nooit "+".
- **Git-SSH-account-mismatch:** `git@github.com` (en de bestaande `GreitMax`-alias, die naar `id_ed25519_greit` wijst) authenticeert momenteel als GitHub-gebruiker `maxfinnit`, niet `maxgreit` — `git@github.com:maxgreit/grovia.git` gaf daardoor "Permission denied to maxfinnit" bij pushen, ondanks dat dezelfde remote/sleutel eerder deze week wél werkte. Getest met `ssh -T git@github.com` per sleutel: `~/.ssh/id_rsa` (het ongelabelde algemene sleutelpaar) bleek als enige nog als `maxgreit` te authenticeren. Fix: nieuwe host-alias `github-maxgreit` in `~/.ssh/config` (`IdentityFile ~/.ssh/id_rsa`), remote `origin` van dit repo omgezet naar `git@github-maxgreit:maxgreit/grovia.git`. Alleen dit repo's remote is aangepast; andere lokale repo's/aliassen zijn ongemoeid. De root cause (waarom de GreitMax-sleutel nu als maxfinnit resolvet) is niet gevonden — vermoedelijk is de sleutel bij GitHub aan het verkeerde account gekoppeld.

## 2026-09-25 — Max

**Branch:** `main` · **Commit:** `fdcb9b5` (3 commits deze sessie, `main` staat 3 commits vóór `origin/main`, niets gepusht) · **Build:** 🟢 `node --test tests/gs/*.test.js` 293 passed, 0 failed; `venv/bin/pytest tests/ -q` 135 passed, 0 failed · **Status:** MVP — vierde academie SVW aangesloten, code klaar, uitrol nog deels handwerk

### Wat er deze sessie is gebeurd

- **Vierde academie SVW toegevoegd** (zie ADR-017): schoolcode `SVW` (3 letters — geverifieerd dat geen enkele plek in de codebase een vaste 2-letter-lengte aanneemt) in `school_map` (`grovia-automations.php`, `grovia-retroactief.php`) en in de `VERENIGINGEN`-arrays (`Dashboard.gs`, `Financieel.gs`, met bijbehorende TDD-testuitbreiding in `financieel.test.js`). Eerste versie gebruikte per ongeluk slug `svw`; gecorrigeerd naar de echte WooCommerce-categorieslug `svw27-academie` nadat Max een screenshot van de categorielijst deelde.
- **Uitsluitlijst voor proeftrainingen losgekoppeld.** `proef-training` blokkeerde tot nu toe zowel de WhatsApp-groepsuitnodiging als de Ixly/Action Type-assessmenttag via één gedeelde `$uitsluit_categorieen`. Op Max' verzoek gesplitst in `$uitsluit_wa_categorieen` (alleen `evenement`) en `$uitsluit_assessment_categorieen` (`evenement` + `proef-training`) — proeftraining-deelnemers krijgen zo wél de WhatsApp-uitnodiging, geen assessment-uitnodiging (die volgt pas na een echte inschrijving). Geldt voor alle academies, niet SVW-specifiek; andere academies geven geen proeftrainingen meer dus zonder effect daar.
- **FunnelKit-automation voor SVW door Max zelf ingericht** deze sessie: trigger-tag `WA_SVW_VT`, groepslink in het HTTP Request-veld `groepslink`, schoolnaam-veld op `SVW'27 Academie` (bevestigd via de MiniMove-branch als referentiepatroon), en een losse welkomstmail-stap. Het bijbehorende FunnelKit-schema was als screenshot te laag in resolutie om exact uit te lezen (ook na 4-12x uitvergroten met PIL) — geverifieerd via de code (`$wa_tag = 'WA_' . $school_code . '_' . $type_code` in `grovia-automations.php:183`) in plaats van op het plaatje te vertrouwen.
- ADR-017 vastgelegd; twee doc-signals toegevoegd (GLOSSARY.md — lemma "schoolcode" ontbreekt, "Welkomstmail" is een dubbelzinnige term die minstens twee/drie verschillende mails aanduidt; CONVENTIONS.md — patroon "aparte uitsluitlijst per doel, nooit gedeeld tussen twee onafhankelijke beslissingen").

### Git wijzigingen

`git diff --stat HEAD~3 HEAD`: 7 bestanden, 44 toevoegingen / 21 verwijderingen — `grovia-automations.php` (+41/-19, de schoolcode + uitsluitlijst-splitsing), `grovia-retroactief.php`, `Dashboard.gs`, `Financieel.gs`, `ARCHITECTURE.md`, `TODO.md`, `financieel.test.js` (+16 regels, nieuwe SVW-testcase).

### Open items / Next steps

1. **Max: `grovia-automations.php` plakken in de Thema bestand editor** (WordPress) — repo-versie is de waarheid, bestand is al gedeeld om te kopiëren. `grovia-retroactief.php` was al eerder gedeeld en hoefde alleen de schoolcode-regel te krijgen.
2. **Config-tabblad kolom D:E aanvullen**: `svw27-academie` → `SVW`, anders herkent het Financieel-rapport en de teamindeling SVW-orders niet.
3. **Testorder plaatsen** op een SVW-proeftrainingsproduct met 100%-kortingscode: checken dat (a) de WhatsApp-uitnodiging aankomt met de juiste groepslink, (b) er géén Ixly/Action Type-mail uitgaat, (c) de welkomstmail aankomt, (d) de rij correct verschijnt in Deelnemers/Financieel/Dashboard. Order + code achteraf verwijderen.
4. **Commits pushen** — `main` staat 3 commits vóór `origin/main`.
5. Overige items ongewijzigd — zie `## Next Up` in `docs/TODO.md` (bericht Berry/Jeffry, freddie-rood-rij, maatvelden `functions.php` live zetten, 4 onverwerkte oudere doc-signals + 2 nieuwe van deze sessie).

### Belangrijke context die niet mag verdwijnen

- **`$uitsluit_categorieen` was één schakelaar voor twee onafhankelijke beslissingen** (WhatsApp-uitnodiging én assessment-tag). Dat patroon bestond ook al impliciet voor MiniMove (`'MM' === $school_code`-check, los van de gedeelde lijst) — nu expliciet gemaakt met twee aparte lijsten. Bij een vijfde academie of nieuwe categorie: check altijd of een uitsluiting voor élke afhankelijke tag moet gelden, of maar voor één.
- **WooCommerce genereert categorie-slugs automatisch uit de naam** — "SVW'27 Academie" werd `svw27-academie` (apostrof weg, spaties naar streepjes), niet het voor de hand liggende `svw`. Altijd de daadwerkelijke slug uit wp-admin verifiëren (Producten → Categorieën → Bewerken) voordat die in `school_map` komt, niet raden op basis van de weergavenaam.
- **Een laagresolutie-screenshot van een FunnelKit-automation is niet betrouwbaar uit te lezen**, ook niet na fors uitvergroten (interpolatie voegt geen echte pixelinformatie toe). Val in zo'n geval terug op de code als bron van waarheid (hier: de exacte `WA_<schoolcode>_<typecode>`-tagformatstring in `grovia-automations.php`) in plaats van te gokken op basis van een wazig plaatje.
- **"Welkomstmail" is een overladen term** in dit project: verwijst meestal naar de Ixly-uitnodigingsmail met `login_url` (Azure Function `ixly-aanmelding`), maar Max heeft deze sessie ook een letterlijke, aparte welkomst-/bevestigingsmail voor SVW-proeftrainingen in FunnelKit gezet — een derde ding met dezelfde naam. Zie doc-signal voor GLOSSARY.md.

