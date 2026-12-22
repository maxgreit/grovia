# Grovia Abonnementen

WordPress-plugin voor de maandabonnementen per training (GRO-107, ADR-027) en het jaarabonnement (GRO-125, ADR-036). Het maandbedrag is het aantal trainingen in die maand × de prijs per training. Wie halverwege de maand start, betaalt een start-up fee voor de resterende trainingen van die maand. Het jaarabonnement is 40 trainingen × de jaarprijs, in één keer vooraf.

## Bestanden

| Bestand | Inhoud |
|---|---|
| `rooster.php` | Puur rekendeel (geen WordPress): lessen genereren, trainingen per maand tellen, product herkennen, bedragen. Getest in `tests/php/test_abonnementen_rooster.php`. |
| `kind.php` | Puur rekendeel voor het kind per abonnement (GRO-108): kindgegevens controleren, apart afrekenen, sleutel voor het splitsen. Getest in `tests/php/test_abonnementen_kind.php`. |
| `profielen.php` | Puur rekendeel voor de kindprofielen (GRO-109): toevoegen (zonder dubbelen), zoeken, wijzigen, verwijderen; zoeken in de eigen lijst is de eigenaarscontrole. Getest in `tests/php/test_abonnementen_profielen.php`. |
| `account.php` | Profielen in WordPress: opslag (user meta `grovia_kinderen`), kind kiezen op de productpagina, profiel bijwerken bij het afrekenen, pagina "Kinderen" in Mijn account. |
| `assets/grovia-abonnementen.css` | Stijl van de pagina "Kinderen" (uit de mock-up), alleen binnen `.grovia-abo`. |
| `overzicht.php` | Puur rekendeel voor Mijn account (GRO-111): bedragen, verwachte incasso, status, datums, trainingen van een maand. Getest in `tests/php/test_abonnementen_overzicht.php`. |
| `mijnaccount.php` | Overzicht (vervangt het dashboard), kindpagina, prijs per training op productpagina, winkelwagen, Mijn account en mails, menu. |
| `templates/dashboard.php` | Vervangt `myaccount/dashboard.php` van WooCommerce. |
| `pagina.php` | Puur rekendeel voor de abonnementspagina (GRO-133): maandtabel, kalender, jaarprijs. Getest in `tests/php/test_abonnementen_pagina.php`. |
| `academiepagina.php` | Abonnementspagina per academie: speler- en keeperproduct opzoeken, keeperlink doorsturen, eigen sjabloon kiezen; cyclusproducten opzoeken en doorsturen (GRO-146). |
| `cyclus.php` | Puur: welke academies de keuze Abonnement / Per cyclus hebben, wat een cyclusproduct is en welke vorm open staat (GRO-146). Getest in `tests/php/test_abonnementen_cyclus.php`. |
| `templates/abonnement.php` | Sjabloon van de abonnementspagina (naar `docs/mockups-abonnementen/product.html`), in de clubkleuren (GRO-141): hero met foto en logo, eerst de keuzes en Bestellen, daarna kind, start en het formulier. |
| `academiestijl.php` | Puur: clubkleuren, logo en hero per academie (uit `docs/mockups-abonnementen/academie.js`) en de CSS-variabelen daarvoor. Gedeeld door de abonnementspagina en Mijn account. Getest in `tests/php/test_abonnementen_pagina.php`. |
| `pauze.php` | Puur rekendeel voor pauze en opzeggen (GRO-112): einddatum pauze, controle aanvraag, trainingen in een pauze, opzegdatum. Getest in `tests/php/test_abonnementen_pauze.php`. |
| `pauze-wp.php` | Pauze aanvragen (naar de beheerapp, mail naar Grovia), opzeggen en intrekken op de kindpagina; de opzegknop van Subscriptions is weg. |
| `incasso.php` | Puur rekendeel voor een mislukte incasso (GRO-110): storno herkennen, tekst voor de ouder, mail aan Grovia. Getest in `tests/php/test_abonnementen_incasso.php`. |
| `incasso-wp.php` | Mislukte incasso en storno: retry uit, storno naar Mislukt, mail aan Grovia, openstaande order voor Mijn account. |
| `beheer-opname.php` | Puur rekendeel voor de koppeling naar de beheerapp (GRO-117): academie, soort, kind, datums, bedragen, porties. Getest in `tests/php/test_abonnementen_beheer.php`. |
| `beheer-sync-wp.php` | Abonnementen en losse orders naar de beheerapp (GRO-117): bij elke wijziging, elke nacht alles, knop "Alles naar de beheerapp". |
| `jaar.php` | Puur rekendeel voor het jaarabonnement (GRO-125): einde en verlengdatum, opzegdeadline, opzegdatum, trainingen in het jaar. Getest in `tests/php/test_abonnementen_jaar.php`. |
| `jaar-wp.php` | Jaarabonnement herkennen (plan of facturatieperiode `year`), prijs in de winkelwagen, verlenging en eerste verlengdatum. |
| `overstap.php` | Puur rekendeel voor de overstap van maand naar jaar (GRO-139): startdatum van het jaar, wanneer het niet kan, bedragen met het tegoed. Getest in `tests/php/test_abonnementen_overstap.php`. |
| `overstap-wp.php` | Overstap op de kindpagina: overzicht vóór bevestigen, abonnement naar periode jaar, verlengingsorder met kortingsregel, direct incasseren; plan wisselen via Subscriptions staat uit. |
| `checkout-account.php` | Account met eigen wachtwoord bij het afsluiten van een abonnement (GRO-143): blok "Je account" en verplicht wachtwoordveld op de checkout, alleen uitgelogd met een abonnement in de winkelwagen. Getest in `tests/php/test_abonnementen_checkout_account.php`. |
| `omlijsting.php` | Puur rekendeel voor de omlijsting van Mijn account (GRO-142): welke clubkleuren, menu met de kinderen, bovenliggende pagina. Getest in `tests/php/test_abonnementen_omlijsting.php`. |
| `omlijsting-wp.php` | Titelbalk, menu met de kinderen (via de hook `woocommerce_account_navigation`, geen sjabloon overschreven) en clubkleuren als CSS-variabelen op alle pagina's van Mijn account. |
| `assets/mijnaccount.css` | Stijl van Mijn account als één geheel (naar `docs/mockups-abonnementen/account.html`), ook voor de pagina's van WooCommerce zelf. |
| `verlenging-wp.php` | Vervroegde verlenging (GRO-149): betaaldatum een maand doorschuiven, terug bij annuleren, en de maand die een order betaalt. Getest in `tests/php/test_abonnementen_verlenging.php`. |
| `grovia-abonnementen.php` | Hooks: het bedrag van een verlengingsorder (`wcs_renewal_order_created`), de start-up fee (`woocommerce_subscriptions_product_sign_up_fee`) en de eerste verlenging (`wcs_recurring_cart_next_payment_date`, vangnet `woocommerce_checkout_subscription_created`). |

Tests draaien (geen PHP op de Mac):

```bash
docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_rooster.php
docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_kind.php
docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_profielen.php
docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_overzicht.php
docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_incasso.php
docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_pagina.php
docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_beheer.php
docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_jaar.php
docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_checkout_account.php
docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_verlenging.php
```

## Lesdata en tarieven

- **Lessen:** optie `grovia_abo_lessen` (academiecode → lijst met datums `Y-m-d`, zelfde model als de tabel `les` in de beheerapp). Leeg → de plugin genereert dertien maanden op de vaste trainingsdag (`GROVIA_ABO_TRAININGSDAGEN`), zonder juli (`GROVIA_ABO_ZOMERSTOP`) en zonder `GROVIA_ABO_UITVAL`.
- **Tarieven:** optie `grovia_abo_tarieven` (academiecode → soort → centen). Leeg → `GROVIA_ABO_TARIEVEN` (speler 1275, keeper 1475).
- GRO-132 vult beide opties vanuit de beheerapp (Azure SQL). Tot dan: trainingsdag of uitval wijzigen = de constanten aanpassen en de plugin opnieuw uploaden.
- Trainingsdagen KA (woensdag) en SVW (zaterdag) zijn voorlopig.

## Inrichten (test gedaan op 2026-12-07; live in GRO-106)

1. Plugin uploaden naar `wp-content/plugins/grovia-abonnementen/` en activeren. Vereist WooCommerce Subscriptions (9.4+).
2. **WooCommerce → Instellingen → Subscriptions**
   - *First billing behavior*: **Charge on the next billing date**. De eerste betaling is dan alleen de start-up fee; de eerste verlenging volgt op de 1e.
   - *Accept manual renewals*: **uit** (anders verschijnen ook betaalmethoden zonder incasso).
   - *Early renewal*: **uit** (vooruit betalen door ouders loopt via de winkelwagen, buiten de verlenging van deze plugin om, en rekent dus het basisbedrag).
   - *Retry failed payments*: **uit** (ADR-037; de plugin zet het retry-systeem ook zelf uit).
   - **WooCommerce → Instellingen → E-mails**: *Customer Renewal Invoice* **aan** (de mail met betaallink bij een mislukte incasso).
3. Productcategorie **Abonnement** (slug `abonnement`).
4. Per academie (KA, SU, SVW) twee eenvoudige, virtuele producten: "Abonnement speler – …" en "Abonnement keeper – …".
   - Prijs: 4 × prijs per training (speler € 51,00, keeper € 59,00). Dit basisbedrag wordt bij elke verlenging vervangen.
   - Categorieën: `abonnement`, de academie (`kolping-academie`, `schagen-united`, `svw27-academie`), `voetbaltraining` of `keeperstraining`, `formulier` (Vereniging en Team), `toestemming-vereist` (fysio-toestemming).
   - Tabblad abonnementsplannen: eigen plan, **maandelijks**, *Align billing* op de **1e van de maand**, en **One-time purchases uit**.
5. Controleren: de productpagina toont alleen het plan "On the 1st of each month"; in de winkelwagen staat de start-up fee als *Sign-up fee*.

Op test: producten #1806–#1811.

## Per kind een abonnement (GRO-108)

- **Kind per regel:** op de productpagina van een abonnement staan "Naam kind" en "Geboortedatum kind" (naast Vereniging en Team). Ze komen als `Naam kind` en `Geboortedatum kind` op de orderregel én op de regel van het abonnement.
- **Splitsen:** elke abonnementsregel krijgt een eigen terugkerende winkelwagen (`woocommerce_subscriptions_recurring_cart_key`), dus een eigen abonnement, verlenging en incasso. Aantal is altijd 1 (`woocommerce_is_sold_individually`); een tweede kind is een tweede regel.
- **Apart afrekenen:** een abonnement en een ander product (cyclus, proeftraining, evenement) kunnen niet samen in de winkelwagen.
- **Checkout:** het blok "Gegevens van het kind / de deelnemer" (child-theme `functions.php`) verdwijnt als de winkelwagen abonnementen bevat, via de filter `grovia_checkout_vraagt_kind`. **`functions.php` moet dus samen met de plugin live.**
- **Bestaande keten:** bij precies één kind zet de plugin `Naam kind` en `Geboortedatum kind` ook op de bestelling, zoals nu. Bij twee of meer kinderen staan ze alleen per regel; de keten (Sheet, Ixly, WhatsApp) leest die nog niet (GRO-113).
- Op test aangetoond (2026-12-07): bestelling #1819 met twee kinderen gaf abonnementen #1820 en #1821, elk met een eigen kind; een verlenging van #1820 (#1822, 5 × € 12,75) liet #1821 ongemoeid.

## Kindprofielen (GRO-109)

- **Opslag:** per ouder in user meta `grovia_kinderen`: `[ id (uuid), naam, geboortedatum (Y-m-d), vereniging, team ]`. De id staat ook als `_grovia_kind_id` op de orderregel en de abonnementsregel. Later wordt de tabel `kind` in de beheerapp de bron en WordPress een kopie (GRO-117).
- **Account verplicht:** Subscriptions maakt bij een abonnement zelf een account aan bij het afrekenen (instelling *Allow customers to create an account during checkout for subscriptions*, stond al aan). Sinds GRO-143 (0.15.0) kiest de ouder daarbij zelf een wachtwoord: uitgelogd met een abonnement in de winkelwagen staat onder de factuurgegevens het blok "Je account" (waarom een account, "Al een account? Log in") met een verplicht wachtwoordveld van minstens 8 tekens. De WooCommerce-instelling *generate password* blijft zoals hij is; gasten rekenen andere producten af zoals voorheen.
- **Productpagina:** ingelogd met kinderen: keuzelijst "Kind" met de eigen kinderen en "+ Nieuw kind"; vereniging en team worden uit het profiel ingevuld. Anders: naam en geboortedatum invullen.
- **Bij het afrekenen:** een nieuw kind komt in het profiel (ook bij een net aangemaakt account); een gekozen kind krijgt de vereniging en het team van deze bestelling. Zelfde naam en geboortedatum = hetzelfde kind, geen dubbel profiel.
- **Mijn account → Kinderen** (`/my-account/kinderen/`): kaarten per kind, toevoegen, wijzigen, verwijderen (niet bij een lopend abonnement). Alles met nonce; een id van een andere ouder wordt nooit gevonden.
- Op test aangetoond (2026-12-07) met twee testouders en een gast: zie de overdracht van GRO-109.

## Mijn account (GRO-111)

- **Overzicht** (`/my-account/`, vervangt het dashboard van WooCommerce): blok "Volgende incasso" met de vroegste incassodatum, het verwachte totaal en per kind "n trainingen × prijs"; "Goed om te weten" (wacht op betaling, in de wacht, kind zonder abonnement); een kaart per kind.
- **Kindpagina** (`/my-account/kinderen/?kind=<id>`): abonnement (academie, soort, prijs per training, sinds, volgende incasso, verwacht bedrag), profiel, trainingen van deze maand vanaf de start, betalingen (startbedrag en verlengingen, alleen het deel van dit kind). Alleen eigen kinderen.
- **Prijs per training:** "€ 12,75 per training, elke 1e van de maand" op de productpagina (eigen regel met "Nu te betalen"), in subtotaal en totaal van de terugkerende winkelwagen, bij Abonnementen in Mijn account en in de mails van Subscriptions (`woocommerce_get_formatted_subscription_total`).
- **Menu:** "Dashboard" heet "Overzicht", "Subscriptions" heet "Abonnementen" (blijft voor het betalen van een mislukte incasso), "Downloads" is weg.
- **Opmaak:** alleen op de pagina's van Mijn account: ruimte onder de kop van het thema, witte titel, menu als zijbalk (op mobiel knoppen), inhoud op een licht vlak. De rest van de site is niet aangeraakt.

## Abonnementspagina per academie (GRO-133)

- **Eén pagina per academie:** de productpagina van het spelerproduct. De link van het keeperproduct stuurt door naar die pagina met `?soort=keeper`.
- **Inhoud** (naar de mock-up): titelband, drie stappen, "Wat betaal je per maand?" met tabel of agenda (zes maanden vanaf nu, uit de lesdata), uitleg over uitval, negen veelgestelde vragen, en rechts het bestelpaneel.
- **Bestelpaneel:** speler of keeper, per maand of per jaar, startbedrag en "Nu te betalen" met uitleg waarom het bedrag zo is (GRO-147: "Nog 1 training in december × € 14,75. …", `grovia_abo_uitleg_nu()` en `grovia_abo_uitleg_jaar()` in `pagina.php`), en daaronder het gewone bestelformulier van WooCommerce (kindkeuze, vereniging en team). Speler/keeper zet in de browser het product en het plan in het formulier (`add-to-cart`, `convert_to_sub_<id>`); de server controleert alles zoals voorheen.
- **Per jaar:** toont € 460 (speler) of € 540 (keeper), 40 trainingen × € 11,50 / € 13,50, en zet het jaarplan in het formulier (GRO-125). Heeft een product (nog) geen jaarplan, dan staat er "kun je binnenkort afsluiten" en is het formulier bij "per jaar" verborgen.
- Andere producten houden het sjabloon van het thema.

## Abonnement én cyclus (GRO-146, ADR-042)

- **Alleen voor academies in `GROVIA_ABO_MET_CYCLUS`** (nu SVW). Bovenaan het bestelpaneel staat Abonnement / Per cyclus; `?vorm=cyclus` opent meteen per cyclus.
- **Per cyclus** toont het gewone variatieformulier van het cyclusproduct van de gekozen soort (pillen en maten uit het child theme). Het formulier verstuurt naar de academiepagina zelf, zodat een fout daar terugkomt.
- **Cyclusproduct:** variabel product in de academiecategorie met `voetbaltraining` of `keeperstraining`, zonder `abonnement`, `proef-training`, `evenement` of `minimove`, attribuut `pa_inschrijving`. Zijn productpagina stuurt door naar de academiepagina.

## Koppeling met de beheerapp (GRO-132)

De plugin haalt de lessen (die doorgaan: zonder lesvrije periodes, zomerstop en vervallen lessen) en de tarieven van vandaag op uit `GET /api/intern/wordpress` van de beheerapp en bewaart een kopie in de opties `grovia_abo_lessen`, `grovia_abo_tarieven` en `grovia_abo_jaartarieven`. De incasso rekent met die kopie.

- **Instellen** in `wp-config.php` (de sleutel is de eigen WordPress-sleutel, in Azure `GROVIA_WORDPRESS_SLEUTEL`):
  `define( 'GROVIA_BEHEER_URL', 'https://intern.grovia.nl' );` en `define( 'GROVIA_BEHEER_SLEUTEL', '…' );`
- **Wanneer:** elk uur (WP-cron), en vlak voor een verlenging als de kopie ouder is dan 6 uur (hoogstens één poging per 15 minuten). Knop "Nu synchroniseren" in WooCommerce → Instellingen → Abonnementen, met de stand.
- **Vangnet:** een leeg of onvolledig antwoord wordt geweigerd; de laatste goede kopie blijft staan. Een academie zonder lessen of tarief in de beheerapp krijgt de startwaarde uit de plugin. Melding in wp-admin als de kopie ouder is dan 2 dagen of als de lessen van een academie binnen 60 dagen aflopen (volgend seizoen: `python -m app.beheer startdata 2728` in de beheerapp).

## Abonnementen en orders naar de beheerapp (GRO-117)

WordPress stuurt de stand naar de beheerapp; de beheerapp haalt niets op via de WooCommerce-API (WAF van Vimexx). Zelfde instellingen in `wp-config.php` als hierboven.

- **Abonnementen** (`POST /api/intern/wordpress/abonnementen`): stand, academie, soort, vorm, datums, ouder, kind (uuid uit het profiel, anders naam en geboortedatum van de regel) en de start- en verlengingsorders met de korting bij uitval.
- **Losse orders** (`POST /api/intern/wordpress/orders`): elke order die niet bij een abonnement hoort (cyclus, strippenkaart, seizoenkaart, proeftraining, evenement), per regel het product, `pa_inschrijving`, academie, speler of keeper, bedrag en kind (Naam kind en Geboortedatum kind van de order, Vereniging en Team van de regel). Nodig voor de teamindeling (GRO-114).
- **Wanneer:** bij een nieuw abonnement, een statuswissel, een verlenging en elke wijziging van een orderstatus een losse WP-cron-taak die meteen draait (de checkout wacht niet). WP-cron draait bij het volgende paginabezoek. Elke nacht om 03:00 alle abonnementen en de losse orders van de laatste 400 dagen. Knop "Alles naar de beheerapp" in WooCommerce → Instellingen → Abonnementen voor de eerste vulling.
- **Fouten:** wat de beheerapp weigert, staat met alleen het id in de PHP-log; melding in wp-admin als de laatste volledige run ouder is dan 2 dagen.

## Verrekening bij uitval (GRO-121)

Valt een training uit (in de beheerapp: "Training laat niet doorgaan" of een lesvrije periode), dan:

- **vóór de incasso van zijn maand:** telt hij gewoon niet mee (de kopie bevat alleen lessen die doorgaan);
- **na de incasso:** gaat hij één keer van de eerstvolgende incasso met trainingen af, als regel "Korting: 1 training uitgevallen (wo 16 dec: Veld afgekeurd)". Nooit meer korting dan de trainingen van die maand; de rest schuift door (bijv. over de zomerstop heen). Ook met terugwerkende kracht.

Op het abonnement: `_grovia_gefactureerd` (maand → lesdatums, bij startbedrag en elke verlenging) en `_grovia_verrekend` (datums met korting). Op de verlengingsorder: `_grovia_korting_datums`; wordt die order geannuleerd, dan staat de korting weer open. Abonnementen zonder volgende incasso (opgezegd, verlopen, gepauzeerd) met open tegoed staan onder WooCommerce → **Tegoed uit uitval**; dat tegoed wordt niet vergoed (besluit 8 december), een gepauzeerd abonnement krijgt het bij de volgende incasso.

## Vervroegd verlengen (GRO-149)

Verwerkt een beheerder een verlenging vóór de geplande betaaldatum (wp-admin, "Verlengingen verwerken"), dan betaalt die order de maand van die datum en gaat de volgende betaling een maand verder. Voorbeeld: volgende betaling 1 februari, verlengd op 22 december → de order rekent februari, daarna 1 maart. Nog een keer verlengen betaalt maart, enzovoort; er is geen limiet. Annuleer je de order, dan gaat de datum terug (alleen als hij intussen niet anders is). Op de order: `_grovia_maand` en `_grovia_vervroegd`. Een gewone of late verlenging rekent de maand van vandaag. Een jaarabonnement schuift bij vervroegd verlengen niet door.

## Startdatum kiezen (GRO-134)

Op de academiepagina kiest de ouder "Zo snel mogelijk" of "Per 1 <volgende maand met trainingen>" (besluit Max, 8 december). Het startbedrag is altijd de trainingen van de startmaand (bij "per de 1e" de hele maand), nu betaald; de automatische incasso begint de 1e van de maand daarna. Na de laatste training van een maand is er maar één keuze (dan valt "zo snel mogelijk" al in de volgende maand); de zomerstop wordt overgeslagen.

De keuze gaat mee per winkelwagenregel (`grovia_abo_start`, gecontroleerd tegen de aangeboden keuzes), als meta op het product in de regel (`_grovia_start_keuze`, voor startbedrag en eerste incasso per regel) en op de abonnementsregel (`_grovia_start_keuze`, `_grovia_start`). Mijn account toont "Start" (in de toekomst) of "Sinds", en telt trainingen vóór de start niet mee. Zonder JavaScript is de keuze altijd "zo snel mogelijk".

## Pauze en opzeggen (GRO-112)

**Pauze.** Op de kindpagina vraagt de ouder een pauze aan: een reden (langdurige blessure, bijzondere omstandigheden, anders), een begintraining (vanaf vandaag, en niet vóór de start van het abonnement, GRO-150) en 1 tot en met 13 weken. De aanvraag gaat naar de beheerapp (`POST /api/intern/wordpress/pauze`, scherm Pauzes) en Grovia krijgt een mail (`GROVIA_PAUZE_MAIL` in `wp-config.php`, anders het beheerdersadres). Grovia keurt goed, eventueel met een andere periode, of wijst af; WordPress neemt het besluit binnen een uur over (optie `grovia_abo_pauzes`). Het abonnement blijft actief. Trainingen in een goedgekeurde pauze tellen niet mee bij de verlenging en het verwachte bedrag; waren ze al betaald (pauze in de lopende maand), dan gaan ze van de volgende incasso af zoals uitval (reden "Pauze"). De ouder ziet de pauze op het overzicht (kaart), de kindpagina (badge "Gepauzeerd" of regel "Pauze", trainingen gemarkeerd) en de status van de aanvraag.

**Opzeggen.** De ouder zegt zelf op met een maand opzegtermijn per de 1e: wie in december opzegt, betaalt januari nog en stopt per 1 februari. Dat wordt de einddatum van het abonnement; Subscriptions laat het dan verlopen. Valt de volgende incasso op of na de einddatum (startmaand al betaald), dan vervalt die. Intrekken kan tot de einddatum; een vervallen incassodatum komt dan terug. De opzeg- en schorsknoppen van Subscriptions zelf staan uit voor abonnementen van deze plugin.

## Mislukte incasso (GRO-110, ADR-037)

- **Mislukt.** Mollie meldt een mislukte SEPA-incasso na enkele dagen. De verlengingsorder gaat op *Mislukt*, het abonnement op *In de wacht*: er volgt geen incasso meer tot de ouder betaald heeft. Subscriptions probeert niet opnieuw.
- **Storno.** Boekt de ouder een geslaagde incasso terug, dan zet Mollie de order op *In de wacht*; de plugin zet hem op *Mislukt* (`_grovia_storno` op de order), zodat hij weer te betalen is en hetzelfde verloopt.
- **Ouder.** Krijgt de mail *Customer Renewal Invoice* van Subscriptions met een betaallink. In Mijn account: badge "Niet betaald", op het overzicht en de kindpagina "De incasso van <maand> (€ x) is mislukt" met de knop **Nu betalen** (iDEAL). Na betalen is het abonnement weer actief. Opzeggen kan ook in deze toestand, een pauze aanvragen niet.
- **Grovia.** Eén mail per mislukte order naar `GROVIA_PAUZE_MAIL` (anders het beheerdersadres), met kind, academie, bedrag en links naar abonnement en order; ook een notitie op het abonnement. In WooCommerce → Abonnementen staan ze onder het filter *In de wacht*.
- **Nabellen** doet Grovia zelf; het abonnement stopt nooit automatisch.
- **Child theme:** Subscriptions zet bij *Nu betalen* het product zelf in de winkelwagen, zonder formulier. De controle op Vereniging en Team in `hello-elementor-child/functions.php` slaat dat over (`pay_for_order`, `resubscribe`); anders werd de winkelwagen leeg en kwam de ouder op de homepage (gevonden in de test van 10 december).
- **Aantal in de winkelwagen:** de verlengingsorder heeft als aantal het aantal trainingen (bijv. 3). Omdat onze producten "één per regel" zijn, gaf WooCommerce dan "slechts 1" en leegde de winkelwagen. Bij het betalen van een verlenging staat "één per regel" daarom uit (`wcs_cart_contains_renewal()`).
- **Toestemming fysieke testen:** bij *Nu betalen* vraagt de bestaande checkout-popup opnieuw om toestemming en zet `_grovia_fysio_toestemming` op de verlengingsorder. Niet aangepast in GRO-110.

## Bekende grenzen

- **Start na de laatste training van de maand:** de start-up fee betaalt dan de trainingen van de eerstvolgende maand met trainingen, en de eerste verlenging schuift door naar de 1e daarna (besluit 7 december). Op test aangetoond in de winkelwagen (SVW: € 63,75 voor januari, eerste verlenging 1 februari); het aanmaken van het abonnement via een echte checkout volgt in GRO-131.
- Bij een zomermaand (juli) wordt de verlenging € 0.
- **Vakanties:** de startwaarde kent alleen juli als stop. Kerst- en schoolvakanties tellen mee tot ze in `GROVIA_ABO_UITVAL` staan of GRO-132 de lessen levert. Vóór livegang invullen.
- **Afsluiten op de 1e:** de plugin schuift de eerste verlenging altijd naar de 1e ná de maand die de start-up fee betaalt, dus ook als Subscriptions hem op dezelfde dag zou plannen. Niet op een echte 1e getest; meenemen in de acceptatietest (GRO-105).
- **Handmatige verlenging:** "Process renewal" door een beheerder rekent de lopende maand. Niet gebruiken om een mislukte incasso te herstellen; dat loopt via de betaalpoging op de bestaande verlengingsorder.
- **Eerste iDEAL-betaling voor twee abonnementen:** pas te testen als Mollie SEPA heeft geactiveerd (GRO-131).
- **Naam wijzigen:** een nieuwe naam in "Kinderen" komt niet op lopende abonnementen (de regel houdt de oude `Naam kind`); de id blijft wel gelijk. GRO-111 toont de kindpagina via de id.
- **Dubbel abonnement:** hetzelfde kind kan niet twee keer in de winkelwagen, en een gekozen kind met een lopend abonnement op hetzelfde product wordt geweigerd.
- **Paginatitel Mijn account:** de WordPress-pagina heet op test "My account"; op live controleren en zo nodig "Mijn account" noemen.
- **Paginacache:** productpagina's van abonnementen worden niet door LiteSpeed gecachet ("Nu te betalen" hangt af van de dag). Op test stuurt LiteSpeed geen cache-headers; op live controleren met `curl -I` (geen `x-litespeed-cache: hit`).
- **Twee abonnementen voor één kind** (bijv. speler en keeper): Mijn account toont er één. Uitbreiden als Grovia dat wil.
- **Herinneringsmail:** de prijstekst loopt via dezelfde filter als Mijn account; de mail zelf is op test niet bekeken (mail staat uit).
- **Training van vandaag:** de start-up fee telt de training van vandaag mee, ook als die al geweest is (keuze nog bij Grovia).
- **Abonnementspagina zonder JavaScript:** de link `?soort=keeper` bestelt dan de keeper (het formulier wordt op de server voor de gekozen soort getekend); alleen de keuzeknoppen werken niet.
- **"€ 51,00 of € 63,75" per maand** in het bestelpaneel gaat uit van 4 of 5 trainingen; maanden met vakantie of zomerstop zijn lager (de tabel toont de echte bedragen).
- **Jaarprijs** staat vast in `GROVIA_ABO_JAARTARIEVEN`, niet in de optie `grovia_abo_tarieven`.
- **Trainingstijd:** de pagina noemt de trainingsdag (uit de lesdata), niet de tijd; die staat niet in de lesdata. Komt mee met GRO-132.
- **Verlenging niet betaald:** de maand telt als gefactureerd zodra de verlengingsorder er is. Valt daarna een les van die maand uit, dan komt er korting, ook als die order nooit betaald wordt (zeldzaam; de ouder betaalt een mislukte incasso via de betaallink, GRO-110).
- **Uitval achteraf:** in de kalender van de beheerapp tot twee maanden terug.
- **Pauze en uitval tegelijk:** valt een betaalde training zowel in een pauze als uit, dan wordt hij één keer verrekend, met de reden van de uitval.
- **Pauze afwijzen na goedkeuren** kan niet in de beheerapp; een goedgekeurde pauze aanpassen ook niet (nieuwe aanvraag of handmatig in de database).
- **Opzeggen tijdens een pauze** kan; de pauze blijft gelden tot de einddatum.
- **Storno op het startbedrag:** wordt ook op Mislukt gezet en gemeld aan Grovia, maar Subscriptions stuurt de ouder dan geen mail met betaallink (die mail is alleen voor verlengingen); de knop in Mijn account staat er wel.
- **Storno herkennen** gaat op de statuswissel van een betaalde Mollie-order naar *In de wacht*. Zet een beheerder een betaalde order met de hand op In de wacht, dan ziet de plugin dat ook als storno.
- **Pauze vlak voor een incasso:** een pauze die minder dan 6 uur voor de verlenging is goedgekeurd, staat mogelijk nog niet in de kopie; de trainingen worden dan gefactureerd en bij de volgende incasso verrekend.

## Jaarabonnement (GRO-125)

Besluiten: Grovia 1–2 december (ADR-025) en Max 10 december. Ontwerp: ADR-036.

- **Vorm:** een tweede abonnementsplan op dezelfde speler- en keeperproducten: **jaarlijks, elke 1 jaar, niet uitgelijnd** (geen *Align billing*), prijs **van het product** (niet overschrijven). Een abonnement is een jaarabonnement als zijn facturatieperiode `year` is.
- **Bedrag:** 40 × de jaarprijs per training uit de beheerapp (`grovia_abo_jaartarieven`, startwaarde speler 1150, keeper 1350 cent). De plugin zet de prijs in de (terugkerende) winkelwagen en bij elke verlenging; een prijswijziging in de beheerapp werkt dus door.
- **Betalen:** in één keer vooraf bij het afrekenen, geen start-up fee. Startkeuze zoals GRO-134; het jaar loopt twaalf maanden vanaf de gekozen start, de eerste verlenging is start + 12 maanden.
- **Verlengen:** automatisch, met SEPA-incasso, tegen de jaarprijs van die dag. Geen verrekening bij uitval; jaarabonnementen komen nooit in "Tegoed uit uitval".
- **Opzeggen:** op de kindpagina. Tussentijds stoppen kan niet, er wordt niets terugbetaald. Uiterlijk een maand voor de verlengdatum: het stopt op de verlengdatum en de verlenging vervalt. Later: het wordt nog één keer verlengd en stopt een jaar later. Intrekken zoals bij het maandabonnement.
- **Pauze:** niet bij een jaarabonnement (de knop staat er niet, de server weigert een aanvraag).
- **Mijn account:** "per jaar", "€ 460,00 per jaar (40 × € 11,50)", "Loopt tot" en "Verlenging"; betalingen heten "jaarabonnement" en "verlenging jaarabonnement".
- **Keten (ADR-033):** de eerste jaarbestelling gaat de gewone route; een verlenging krijgt geen groepsapp-uitnodiging en alleen een Ixly-test als het seizoen anders is dan bij de vorige betaling.
- **Inrichten:** per product in het tabblad abonnementsplannen een tweede plan toevoegen (zie hierboven). Daarna toont de academiepagina het bestelformulier ook bij "per jaar".
- Overstappen van maand naar jaar: GRO-139.

