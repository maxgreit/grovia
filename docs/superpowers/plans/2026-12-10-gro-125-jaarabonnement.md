# GRO-125 Jaarabonnement — plan

> **Voor wie uitvoert:** werk de taken in volgorde af; pure functies test-first (PHP via Docker), WordPress-gedrag aantonen op test.grovia.nl. Live niet aanraken.

**Doel:** Een ouder sluit op de academiepagina een jaarabonnement af voor een kind (speler € 460, keeper € 540), betaalt in één keer vooraf, en het abonnement verlengt na twaalf maanden automatisch.

**Spec:** Notion GRO-125 (besluiten Max 10 december, V1–V5), addendum ADR-025 (besluiten Grovia 1–2 december).

## Besluiten (Max, 10 december)

- **V1** In één keer vooraf (iDEAL). Het mandaat wordt SEPA voor de verlenging.
- **V2** Automatisch verlengen als jaarabonnement, tegen 40 × de jaarprijs van dat moment.
- **V3** Tussentijds stoppen kan niet, niets terug. Opzeggen = niet verlengen, uiterlijk een maand voor de verlengdatum.
- **V4** Overstap maand → jaar: apart ticket GRO-135.
- **V5** Geen pauze bij een jaarabonnement.

## Aanpak

Geen nieuwe producten: de speler- en keeperproducten per academie krijgen een **tweede abonnementsplan** (Subscriptions-plannen, `_wcsatt_schemes`): **jaarlijks, elke 1 jaar, niet uitgelijnd op een dag**. Zo blijven kind, academie, soort, keten en koppeling werken zoals nu, en is "maand of jaar" alleen het plan. Een abonnement is een jaarabonnement als zijn **facturatieperiode `year`** is; in de winkelwagen als het actieve plan van het product jaarlijks is.

Het bedrag komt niet uit het plan maar uit de plugin: 40 × `grovia_abo_jaarprijs()` (beheerapp, GRO-132). Zo werkt een prijswijziging in de beheerapp door, net als bij het maandabonnement.

## Vaste kaders

- Jaarbedrag = `GROVIA_ABO_JAAR_TRAININGEN` (40) × jaarprijs per training; speler 1150, keeper 1350 cent als startwaarde.
- Start: dezelfde keuze als GRO-134 ("zo snel mogelijk" of "per 1 <maand>"). Het jaar loopt twaalf maanden vanaf de startdatum; de eerste verlenging is startdatum + 12 maanden.
- Geen sign-up fee, geen verrekening (GRO-121), geen pauze (GRO-112) bij een jaarabonnement.
- Opzegdeadline = verlengdatum − 1 maand. Opzeggen vóór de deadline: einddatum = verlengdatum. Daarna: de verlenging gaat nog door en het abonnement stopt een jaar later (de ouder ziet dat vooraf).

## Waar je op moet letten

1. Het maandabonnement mag niet veranderen: alle bestaande hooks krijgen een vroege uitstap voor jaar, niet andersom.
2. "Charge on the next billing date" (instelling voor uitgelijnde plannen) mag de jaarbetaling niet uitstellen; een niet-uitgelijnd plan betaalt bij het afrekenen. Controleren op test.
3. De prijs van het plan in de winkelwagen: het plan van Subscriptions zet zelf een prijs (overnemen of eigen prijs). De plugin zet de prijs na Subscriptions (latere prioriteit), ook in de terugkerende winkelwagen.
4. Een verlenging na een prijswijziging rekent met de jaarprijs van die dag.
5. Startkeuze "per 1 <maand>": betalen nu, eerste verlenging = die 1e + 12 maanden (niet afrekendatum + 12 maanden).
6. Keten (`grovia-automations`, GRO-113 / PR #6): de eerste jaarbestelling gaat de gewone route; een jaarlijkse verlenging is een verlengingsorder en wordt al overgeslagen. Controleren na merge van PR #6.
7. Koppeling met de beheerapp (GRO-117 / PR #7) stuurt abonnementen door; het plan (maand/jaar) moet mee als `vorm`. Afstemmen met die thread zodra PR #7 vastligt; niet in deze PR bouwen.

---

### Taak 1: Rekendeel `jaar.php` (test-first)

**Bestanden:** `plugins/grovia-abonnementen/jaar.php`, `tests/php/test_abonnementen_jaar.php`

- `grovia_abo_is_jaar_periode( string $periode ): bool`
- `grovia_abo_jaar_einde( string $start ): string` — start + 12 maanden (`Y-m-d`), let op 29 februari en de 31e.
- `grovia_abo_jaar_opzeg_deadline( string $verlengdatum ): string` — een maand ervoor.
- `grovia_abo_jaar_opzeg_einde( string $vandaag, string $verlengdatum ): string` — verlengdatum, of een jaar later na de deadline.
- `grovia_abo_jaar_trainingen( array $lessen, string $academie, string $start ): int` — trainingen in de twaalf maanden (voor de tekst op de kindpagina).

### Taak 2: Herkennen en bedragen in WordPress

**Bestanden:** `plugins/grovia-abonnementen/grovia-abonnementen.php`, nieuw `jaar-wp.php`

- `grovia_abo_is_jaar( $product_of_abonnement ): bool` — abonnement: `get_billing_period()`; product in de winkelwagen: actieve plan (`WC_Subscriptions_Product::get_period()`).
- Sign-up fee: 0 bij jaar. `wcs_recurring_cart_next_payment_date` en `woocommerce_checkout_subscription_created`: bij jaar de eerste verlenging op startdatum + 12 maanden.
- Prijs in de (terugkerende) winkelwagen: 40 × jaarprijs.
- `wcs_renewal_order_created`: bij jaar één regel van 40 × jaarprijs, ordernotitie, geen `grovia_abo_verreken_bij_verlenging`.

### Taak 3: Academiepagina

**Bestanden:** `academiepagina.php`, `templates/abonnement.php`

- `grovia_abo_plan_id()` wordt per periode: `plan` (maand) en `jaarplan`.
- "Per jaar" toont startkeuze, samenvatting (jaarbedrag nu, verlenging op …) en hetzelfde bestelformulier; de schakelaar zet het plan in het formulier. Melding "binnenkort" weg.
- Zonder JavaScript blijft het maandplan de standaard.

### Taak 4: Mijn account, opzeggen, geen pauze

**Bestanden:** `mijnaccount.php`, `overzicht.php`, `pauze-wp.php`, `verrekening-wp.php`

- Overzicht en kindpagina: "Jaarabonnement", "€ 460 per jaar (40 × € 11,50)", "loopt tot", "volgende verlenging" en bedrag; "Volgende incasso" telt een jaarverlenging alleen mee als die de vroegste is.
- Prijs per training in winkelwagen, Abonnementen en mails: "€ 460 per jaar".
- Opzeggen: jaarregels uit Taak 1 en eigen tekst. Pauzeblok niet tonen; een pauze-aanvraag voor een jaarabonnement weigeren (server).
- Tegoed uit uitval: jaarabonnementen niet in de lijst.

### Taak 5: Inrichten en aantonen op test

- Op de zes abonnementsproducten (#1806–#1811) een tweede plan "jaarlijks" toevoegen (wp-admin, met Max in de browser).
- Plugin uploaden (DirectAdmin), PHP-tests groen.
- Testbestelling jaar speler "zo snel mogelijk" en jaar keeper "per 1 <maand>"; geforceerde verlenging van een jaar- en een maandabonnement; opzeggen voor en na de deadline. Screenshots en ordernummers in de overdracht.
- README van de plugin en ADR (tweede plan op hetzelfde product), DOC-SIGNALS.
