# Grovia Beheer Vulling (tijdelijk)

Stuurt de bestaande bestellingen (laatste 400 dagen) en abonnementen met een knop naar de beheerapp (GRO-148, ADR-043). Pagina: **WooCommerce → Naar de beheerapp**, alleen voor beheerders. Bedoeld om één keer te gebruiken en daarna te verwijderen.

- **Leest alleen.** Geen cron, geen haken op de checkout, bestellingen of betalingen, geen opties of metadata. De Sheet leest rechtstreeks uit WooCommerce en merkt er niets van.
- **Tellen** verstuurt niets. **Versturen** gaat in porties van 50 en kan veilig opnieuw: de beheerapp werkt bestaande rijen bij.
- **Sleutel:** per keer invullen, wordt niet bewaard. Op grovia.nl de live-sleutel (`GROVIA_WORDPRESS_SLEUTEL` in Azure). Op test.grovia.nl alleen de sleutel uit `wp-config.php`; de live-sleutel wordt daar geweigerd, anders kwamen testgegevens als echt binnen (ADR-039).
- De uitkomst toont alleen aantallen, bedragen per maand en bestelnummers.

Tests: `php tests/php/test_beheer_vulling.php`

## Installeren en weghalen

Map uploaden naar `wp-content/plugins/` en activeren. Na gebruik deactiveren en de map verwijderen; er blijft niets achter in WordPress.
