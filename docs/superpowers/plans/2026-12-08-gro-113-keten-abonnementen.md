# GRO-113 Bestaande keten herkent abonnementen en slaat verlengingen over — plan

> **Uitvoering:** Native (Claude in deze sessie), daarna `/code-review`. Stappen met `- [ ]`.

**Doel:** een nieuw abonnement start groepsapp-uitnodiging en Ixly/Action Type zoals een inschrijving; een verlenging start niets, behalve de test één keer bij de eerste verlenging in een nieuw seizoen.

**Aanpak:** de herkenning zit in pure functies in `grovia-automations` (testbaar zonder WordPress); `grovia_generate_ixly_tag` en de router gebruiken die. `Woo.gs` slaat verlengingen over. FunnelKit wordt alleen geïnventariseerd; wijzigingen op live legt Max zelf of na akkoord.

**Stack:** PHP 8.3 (WordPress-plugin), Google Apps Script (Node-tests), FunnelKit Automations.

**Ticket:** GRO-113 (Notion), V1 en V2 beantwoord op 2026-12-08.

## Vaste gegevens (waargenomen op test, 2026-12-08)

- Abonnementsproduct (#1808, SU speler): type `simple`, categorieën `abonnement`, `schagen-united`, `voetbaltraining`, …; geen `pa_inschrijving`.
- Orderregel van een abonnement: meta `Naam kind`, `Geboortedatum kind`, `_grovia_kind_id`, `_wcsatt_scheme`. Order-meta `Naam kind` alleen bij precies één kind.
- Verlengingsorder (#1840): `created_via = subscription`, meta `_subscription_renewal` (ID van het abonnement), kopie van `Naam kind` op order en regel.
- Op test staan **FunnelKit Automations** (`wp-marketing-automations` + pro) en **Grovia Automations** (1.8) uit. Mail is op test geblokkeerd (WP Mail SMTP).

## Beslissingen

- Abonnement = orderregel met productcategorie `abonnement`. Fasecode `AB`. `AB` gaat naar Ixly (niet in `GROVIA_BETAALLINK_FASES`).
- Naam kind voor de tag: eerst de regel-meta `Naam kind`, anders de order-meta (oud gedrag voor gewone inschrijvingen).
- Verlenging = `wcs_order_contains_renewal( $order )`. Bij een verlenging: geen WA-tag; assessment-tag alleen als `grovia_seizoen_code()` van deze verlenging verschilt van die van de vorige betaalde order van hetzelfde abonnement (ouderorder of vorige verlenging). De guard `Assessment{seizoen}_{naam}` in de router blijft de laatste rem.
- Router: schoolcode = langste bekende prefix uit `['SVW','SU','KA','MM']`, niet meer `substr(0,2)`.
- Versie Grovia Automations → 2.0, router → 4.1.

## Taken

### Taak 1: pure functies voor abonnement, verlenging en schoolcode

**Bestanden:** `plugins/grovia-automations/grovia-keten.php` (nieuw, `require` vanuit `grovia-automations.php`), `tests/php/test_keten.php` (nieuw).

**Interfaces:**
- `grovia_is_abonnementsregel( array $categorie_slugs ): bool`
- `grovia_fase_voor_regel( array $categorie_slugs, string $inschrijving, array $fase_map ): string` — `AB` bij abonnement, anders de fase-map, anders `''`.
- `grovia_naam_kind_voor_regel( string $regel_naam, string $order_naam ): string`
- `grovia_verlenging_start_test( string $seizoen_verlenging, ?string $seizoen_vorige ): bool` — true alleen bij een ander seizoen; `null` (geen vorige gevonden) = false.
- `grovia_parse_tag_basis( string $tag_basis ): ?array` → `['school'=>…, 'fase'=>…, 'seizoen'=>…]` of null.

- [ ] Test schrijven: abonnementsregel herkend; fase `AB`; gewone `cyclus-2` blijft `C2`; naam per regel wint van order-naam; `verlenging_start_test('2627','2627') === false`, `('2728','2627') === true`, `('2728', null) === false`; parse `SUC12627`, `KAAB2627`, `SVWAB2627`, `SVWC12627`, `MMC1SK42627`; ongeldige basis → null.
- [ ] Test draaien: faalt (functies bestaan niet).
- [ ] Functies schrijven.
- [ ] Test draaien: slaagt; ook `test_seizoen_code.php` blijft groen.
- [ ] Commit.

### Taak 2: tag-callback gebruikt de functies

**Bestand:** `plugins/grovia-automations/grovia-automations.php`.

- [ ] Categorie `abonnement` levert fase `AB`; naam-slug per regel (twee kinderen → twee tags, elk met eigen naam).
- [ ] Bij `wcs_order_contains_renewal()`: WA-tags overslaan; assessment-tag alleen als `grovia_verlenging_start_test()` true geeft. Vorige order: `wcs_get_subscriptions_for_renewal_order()` → `get_related_orders('ids', ['parent','renewal'])`, de meest recente betaalde vóór deze. `function_exists`-check zodat de plugin zonder Subscriptions blijft werken.
- [ ] Logregels: "abonnement", "verlenging overgeslagen" of "verlenging in nieuw seizoen: test".
- [ ] Versie 2.0. PHP-lint via Docker (`php -l`).
- [ ] Commit.

### Taak 3: router herkent SVW en AB

**Bestand:** `plugins/grovia-automations/grovia-assessment-router.php`.

- [ ] Parsing via `grovia_parse_tag_basis()`; `AB` is geen betaallinkfase. Versie 4.1.
- [ ] Tests uit taak 1 dekken de parsing; `php -l`.
- [ ] Commit.

### Taak 4: Woo.gs slaat verlengingen over

**Bestanden:** `google-apps-script/deelnemers/Woo.gs`, `tests/gs/woo.test.js`.

- [ ] Test: een order met `created_via: 'subscription'` of meta `_subscription_renewal` komt niet in `haalOrders()` en `haalOrderRegels()`; een gewone order en een eerste abonnementsorder wel.
- [ ] Test faalt; filter `_isVerlenging(order)` toevoegen; test slaagt; hele suite `node --test tests/gs/` groen.
- [ ] Commit. (De Apps Script-editor bijwerken doet Max of ik via clasp als dat ingericht is; zie HANDOFF.)

### Taak 5: live router en FunnelKit inventariseren

- [ ] Hash van `grovia-assessment-router.php` en `grovia-automations.php` op live (DirectAdmin, alleen lezen) tegen `main` vóór deze branch. Uitkomst in de overdracht.
- [ ] Lijst van FunnelKit-automations met een bestelling als trigger (naam, trigger, wat ze doen) en per automation: reageert hij op een verlenging, en welke voorwaarde sluit dat uit (bijv. "Order contains renewal = nee"). **Op live alleen lezen.**
- [ ] Commit van de lijst in `docs/ARCHITECTURE.md` (FunnelKit-sectie) + doc-signal.

### Taak 6: uitrol en controle op test

- [ ] Plugin 2.0 naar test (DirectAdmin, hash-controle).
- [ ] FunnelKit Automations op test aan, met **alle automations eerst op inactief**, zodat er geen Azure-calls (Ixly, WhatsApp) uitgaan.
- [ ] Tijdelijke mu-plugin (alleen beheerder) die `grovia_generate_ixly_tag` aanroept met order-ID en contact-ID: (a) nieuwe abonnementsbestelling → tags `WA_SU_VT` en `SUAB2627_<naam>_<order>`; (b) geforceerde verlenging in hetzelfde seizoen → geen nieuwe tags.
- [ ] Opruimen: mu-plugin weg, FunnelKit Automations en Grovia Automations weer uit zoals aangetroffen, testabonnement geannuleerd.
- [ ] Docs: README van de plugin, ADR-033 (herkenning abonnement en verlenging, seizoensregel V1), doc-signal, HANDOFF.

## Review Focus

1. Twee kinderen in één bestelling met elk een abonnement: twee assessment-tags met elk de eigen naam, één WA-tag.
2. Verlenging waarvan de vorige order niet te vinden is (bijv. handmatig aangemaakt abonnement): geen test (veilige kant).
3. Bestelling met een abonnement én een gewoon product (cyclus): gewone regel gedraagt zich als nu.
4. Verlenging die pas dagen later betaald wordt (SEPA): FunnelKit-trigger op status *processing* komt dan pas; de herkenning hangt niet van de status af.
5. SVW-proeftraining blijft uitgesloten van de test; SVW-abonnement krijgt hem wel.

## Wat Max beslist bij dit plan

- **FunnelKit op test aanzetten** (taak 6) met alle automations inactief. Alternatief: alleen PHP-tests, geen controle op test.
- **Live alleen lezen** voor taak 5: DirectAdmin-bestanden van live en de automations-lijst in wp-admin van live (sessie van Max in de ingebouwde browser).
