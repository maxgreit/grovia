# Grovia Export

WordPress-plugin om deelnemers per product te exporteren naar Excel (xlsx) of CSV (GRO-145, ADR-041). Pagina: **WooCommerce → Deelnemers exporteren**. Alleen voor beheerders (`manage_options`; te verruimen met de filter `grovia_export_capability`, bv. naar `manage_woocommerce` voor winkelbeheerders).

## Wat erin staat

Altijd: naam ouder, naam kind, telefoonnummer, e-mailadres, adres, postcode, plaats, vereniging, team, geboortedatum, speler of keeper, klantnotitie.

Extra, naar keuze: product, variant/inschrijving, academie, order- of abonnementsnummer, order of abonnement, status, besteldatum, leeftijd, geboortejaar, voor- en achternaam ouder apart, land, klantnummer, aantal, bedrag, betaalmethode, betaaldatum, maand of jaar, start, volgende betaling en einde van het abonnement, shirt-, broek- en sokkenmaat, fysio-toestemming, en "overige gegevens" (de overige zichtbare velden op de orderregel, voor evenementen met eigen vragen).

## Filters

- **Product**: een of meer producten, of losse varianten (bijv. één cyclus). Zoekveld; concepten en privéproducten op verzoek.
- **Academie**: KA, SU, SVW of MiniMove (uit de productcategorie). Zonder product: alle producten van die academie.
- **Status** van de order (standaard In behandeling, Voltooid, In de wacht) en van het abonnement (standaard Actief, In de wacht, Wordt opgezegd).
- **Periode**: besteldatum van de order of startdatum van het abonnement.
- **Sorteren** op naam kind, naam ouder, vereniging en team, geboortedatum, besteldatum of product.
- **Eén regel per kind per product**: dubbele bestellingen samenvoegen (de nieuwste blijft).

De laatste keuze wordt per beheerder onthouden. "Voorbeeld bekijken" toont het aantal en de eerste 25 regels.

## Waar de gegevens vandaan komen

| Kolom | Bron |
|---|---|
| Ouder, telefoon, e-mail, adres | Factuurgegevens van de order of het abonnement |
| Kind, geboortedatum, vereniging, team | Eerst het kindprofiel van de ouder (`grovia_kinderen`, via `_grovia_kind_id` op de regel), dan de regel (`Naam kind`, `Geboortedatum kind`, `Vereniging`, `Team`), dan de order (checkoutblok "Gegevens van het kind") |
| Speler of keeper | Regelveld `Speler of keeper`, anders de categorie (`keeperstraining`, `voetbaltraining`), bij abonnementen de productnaam |
| Klantnotitie | De order; bij een abonnement die van het abonnement of de startorder |
| Academie | Productcategorie (`kolping-academie`, `schagen-united`, `svw27-academie`, `minimove`) |

Bij een **abonnementsproduct** komen de abonnementen zelf in de lijst, één regel per kind. Start- en verlengingsorders tellen niet mee, anders stond een kind er elke maand opnieuw in. Bij andere producten de regels van de orders.

## Bestanden

| Bestand | Inhoud |
|---|---|
| `grovia-export.php` | Plugin-kop, includes, HPOS-verklaring. |
| `kolommen.php` | Puur: kolommen, filters uit het formulier, kind, soort, datum, sorteren, ontdubbelen, cellen. |
| `schrijvers.php` | Puur: CSV (UTF-8 met BOM, puntkomma, formules onschadelijk) en xlsx (ZipArchive, vaste kopregel, filter, echte datums, telefoonnummers als tekst). |
| `verzamelen-wp.php` | Orderregels zoeken (`woocommerce_order_items`, werkt met en zonder HPOS) en de deelnemers opbouwen. |
| `pagina-wp.php` | Beheerpagina, voorbeeld, download en logboek (wie, wanneer, wat, aantal; geen persoonsgegevens). |

Tests (pure deel):

```bash
docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_export.php
```

## Installeren

Map `grovia-export` uploaden naar `wp-content/plugins/` en activeren. Geen instellingen nodig. Excel vraagt de PHP-extensie `zip` (ZipArchive); zonder die extensie kan alleen CSV.
