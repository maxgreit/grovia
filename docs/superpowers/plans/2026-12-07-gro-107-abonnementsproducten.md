# GRO-107 Abonnementsproducten — plan

> **Voor wie uitvoert:** werk de taken in volgorde af; pure functies test-first (PHP via Docker), WordPress-gedrag aantonen op test.grovia.nl.

**Doel:** Ouders kopen bij KA, SU en SVW een maandabonnement voor speler of keeper. Elke 1e van de maand wordt vooraf betaald: aantal trainingen in die maand × prijs per training. Bij een start halverwege de maand betalen ze een start-up fee voor de resterende trainingen.

**Aanpak:** Nieuwe plugin `grovia-abonnementen` met een puur rekendeel (`rooster.php`, getest) en een dun WordPress-deel (`grovia-abonnementen.php`, hooks). Producten zijn gewone producten met een abonnementsplan (Subscriptions 9.4), maandelijks, verlengen op de 1e, "One-time purchase" uit. De lesdata komen uit de optie `grovia_abo_lessen` (academie → datums, zelfde model als tabel `les`); zolang die leeg is, uit een vaste startwaarde in de plugin. GRO-132 vult de optie later vanuit Azure SQL.

**Spec:** Notion GRO-107 (incl. besluiten 7 december), ADR-023, addendum ADR-025, spike `docs/superpowers/specs/2026-12-gro-104-spike-subscriptions-mollie.md`.

## Vaste kaders

- Prijs per training (cent): speler 1275, keeper 1475, voor KA, SU en SVW.
- Trainingsdag (1 = maandag): SU 1, KA 3 (voorlopig), SVW 6 (voorlopig). Zomerstop: juli.
- Basisbedrag in het plan = 4 × prijs (speler € 51,00, keeper € 59,00); wordt bij elke verlenging opnieuw berekend.
- Start-up fee = trainingen in de lopende maand vanaf vandaag (inclusief) × prijs.
- Een product is een abonnement als het de categorie `abonnement` heeft; academie uit `kolping-academie` / `schagen-united` / `svw27-academie`, soort uit `keeperstraining` (keeper) anders speler.
- Alleen test.grovia.nl; Cheque en handmatige verlengingen alleen tijdens het testen aan.
- Geen secrets in code.

## Waar je op moet letten

1. Een maand zonder trainingen (zomerstop) → verlenging € 0; Subscriptions moet die zonder betaling afronden.
2. Een start na de laatste training van de maand → start-up fee € 0; de checkout moet dan nog steeds een betaalmethode vragen (mandaat).
3. Een cyclusproduct (zonder categorie `abonnement`) mag niet geraakt worden door de hooks.
4. Uitvaldata in de startwaarde tellen niet mee.
5. Jaar- en maandgrens: december → januari, en een maand met 5 trainingen.

---

### Taak 1: Rekendeel `rooster.php` (test-first)

**Bestanden:** `plugins/grovia-abonnementen/rooster.php`, `tests/php/test_abonnementen_rooster.php`

**Functies:**
- `grovia_abo_genereer_lessen( array $academies, array $zomerstop, array $uitval, string $vanaf, int $maanden ): array` → `[ 'KA' => [ '2026-12-09', … ], … ]`
- `grovia_abo_trainingen( array $lessen, string $academie, string $maand, ?string $vanaf = null ): int` (`$maand` = `Y-m`, `$vanaf` = `Y-m-d` inclusief)
- `grovia_abo_product_info( array $categorie_slugs ): ?array` → `[ 'academie' => 'KA', 'soort' => 'speler' ]` of `null`
- `grovia_abo_prijs_cent( array $tarieven, string $academie, string $soort ): ?int`
- `grovia_abo_bedrag( int $aantal, int $prijs_cent ): string` (2 decimalen, punt)

**Tests:** december 2026 KA (woensdag) = 5; januari 2027 SU (maandag) = 4; juli = 0 (zomerstop); uitvaldatum telt niet; vanaf 2026-12-16 voor KA = 3 (16, 23, 30); cyclusproduct → null; keeper + SVW → `['SVW','keeper']`; bedrag 5 × 1275 = "63.75".

### Taak 2: Hooks `grovia-abonnementen.php`

- `wcs_renewal_order_created`: per regel met abonnementsproduct: aantal = trainingen in de maand van vandaag, totaal = aantal × prijs, ordernotitie.
- `woocommerce_subscriptions_product_sign_up_fee`: voor abonnementsproducten de start-up fee.
- Lesdata: optie `grovia_abo_lessen`, anders `grovia_abo_genereer_lessen()` met de startwaarde (13 maanden vanaf de 1e van de lopende maand).

### Taak 3: Inrichten en aantonen op test

- Plugin via DirectAdmin naar `test/wp-content/plugins/grovia-abonnementen/`, activeren.
- Subscriptions: *First billing behavior* = *Charge on the next billing date* (de start-up fee is dan de eerste betaling).
- Categorie `abonnement`; zes producten (KA/SU/SVW × speler/keeper) met categorieën academie, soort, `formulier`, `toestemming-vereist`, plan maandelijks op de 1e, `_wcsatt_allow_one_off` = no.
- Cheque + handmatige verlengingen tijdelijk aan; bestellen, verlenging forceren voor een maand met 5 en een maand met 4 trainingen; checkoutvelden zichtbaar; cyclusproduct ongewijzigd.
- Opruimen: Cheque en handmatige verlengingen uit, testabonnementen annuleren.

### Taak 4: Docs en overdracht

- `plugins/grovia-abonnementen/README.md` (inrichting voor GRO-106), `docs/ARCHITECTURE.md`, ADR bij een ontwerpkeuze, overdracht, Notion naar Review.
