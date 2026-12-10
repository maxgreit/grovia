# Koppeling WooCommerce → beheerapp — ontwerp (concept)

**Datum:** 2026-12-10 · **Ticket:** GRO-117 (realisatie W5) · **Na:** GRO-104, GRO-107, GRO-109, GRO-112, GRO-132 · **Voor:** GRO-119, GRO-120, GRO-123 · **Classificatie:** Architectural

> Concept, B-ticket: dit is het plan. Ticket: GRO-117 in Notion (finnit, Taken), scope 2.2. Het domeinontwerp van 2026-12-02 (plan stap 2) levert de tabellen. De open punten onderaan zijn voor Max.
>
> **Afwijking van het ticket:** het ticket noemt webhooks van WooCommerce en een nachtelijke controle via de REST API. Dit ontwerp laat de plugin beide doen. De standaardwebhooks van WooCommerce sturen de verborgen regelmeta (`_grovia_kind_id`) en het kindprofiel uit user meta niet mee, en een controle via de REST API vanuit Azure loopt tegen de WAF van Vimexx aan (escalatiepunt in het ticket).

## Probleem

De abonnementen staan alleen in WooCommerce Subscriptions. De beheerapp kent ouders, kinderen en academies, maar geen abonnementen en geen betalingen. Daardoor kunnen Dashboard en "Aandacht nodig" (GRO-119), het scherm Abonnementen (GRO-120) en Financieel (GRO-123) niet gebouwd worden. De pauzes (GRO-112) verwijzen nu met een los `woo_abonnement_id` naar WooCommerce.

## Ontwerp

### Richting: WordPress stuurt, de beheerapp ontvangt

De plugin `grovia-abonnementen` stuurt bij elke wijziging een **momentopname** van het abonnement naar `POST /api/intern/wordpress/abonnementen`, met de WordPress-sleutel (zelfde patroon als de pauzeaanvraag, GRO-112). Een nachtelijke WP-cron stuurt daarnaast **alle** abonnementen, in porties van 50. Dat is de nachtelijke controle: een rij die in de database ontbreekt of afwijkt, staat de volgende ochtend weer goed (acceptatiecriterium). Bij enkele honderden abonnementen zijn dat een paar verzoeken.

Waarom niet de beheerapp die de WooCommerce-API uitleest: de firewall van Vimexx geeft bij veel verzoeken achter elkaar een 403 (CONVENTIONS-regel 2, `Woo.gs`). Verzoeken van WordPress naar buiten hebben daar geen last van, en de plugin kent de eigen meta (`_grovia_kind_id`, academie en soort) al.

### Wat er meegaat (per abonnement)

- **Abonnement:** `woo_abonnement_id`, status letterlijk (V4), vorm (maand of jaar), academie, soort, start, volgende betaling, einde, `gewijzigd_op` uit WooCommerce.
- **Ouder:** `woo_klant_id`, voornaam, achternaam, e-mail, telefoon. Geen adres, geen IBAN.
- **Kind:** de uuid uit `grovia_kinderen` (`_grovia_kind_id`), naam, geboortedatum, club, team.
- **Betalingen:** de start- en verlengingsorders: `woo_order_id`, bedrag en korting in centen, orderstatus, betaald op.

### Losse orders (toegevoegd 2026-12-10, wens Max voor de teamindeling, GRO-114)

Ook cyclusproducten, strippenkaarten en seizoenkaarten komen erin: `POST /api/intern/wordpress/orders`, per orderregel een rij in `inschrijving` met `pa_inschrijving`, academie, soort, bedrag en het kind. Cyclusorders hebben geen kind-uuid; het kind wordt herkend op ouder, naam en geboortedatum. Zo hangt ook Ixly (op order-ID) aan een kind. GRO-114 bouwt erop: cyclusperiodes per academie, de selectie "kan bij de volgende training" en de pagina Teamindeling. De plugin stuurt elke betaalde, terugbetaalde of geannuleerde order met een Grovia-product, plus een eenmalige vulling van het lopende seizoen.

### Ontvangen in de beheerapp

- Eén transactie per abonnement, **idempotent**: upsert op `woo_klant_id`, kind-uuid, `woo_abonnement_id` en `woo_order_id`. Een momentopname met een oudere `gewijzigd_op` dan de opgeslagen wordt overgeslagen (volgorde van webhooks is niet gegarandeerd).
- Een statuswissel levert een rij in `abonnement_gebeurtenis` op (`door = systeem`, tenzij een pauze uit de beheerapp hem verklaart).
- `pauze.woo_abonnement_id` blijft; er komt een `abonnement_id` naast (nullable FK), gevuld zodra het abonnement bekend is.

### Migratie 0011

- `kind.wp_uuid` (uniek, gefilterd waar gevuld): de koppeling met het WordPress-profiel (ADR-029, GRO-109).
- `abonnement`, `abonnement_gebeurtenis`, `betaling` zoals in het domeinontwerp, met `abonnement.vorm`, `abonnement.ouder_id` (de betaler, ook als het kind later verhuist) en `abonnement.woo_gewijzigd_op`.
- `verrekening` blijft buiten deze stap: de korting bij uitval rekent de plugin al uit (GRO-121); de beheerapp leest hem van de betaling (`korting_cent`).
- Testen tegen SQLite én Azure SQL Edge (HANDOFF 2026-12-02).

### WordPress-kant

- Nieuw bestand `beheer-sync.php`: momentopname maken (puur, testbaar in `tests/php/`) en versturen. Haken: `woocommerce_subscription_status_updated`, `woocommerce_checkout_subscription_created`, `woocommerce_subscription_renewal_payment_complete` en `…_failed`, plus `save_post` van een abonnement in wp-admin.
- Versturen gaat via een losse WP-cron-taak (`wp_schedule_single_event`, direct), zodat de checkout nooit wacht op de beheerapp. Mislukt het, dan pakt de nachtelijke run hem op. WP-cron draait bij het volgende paginabezoek; voor "binnen een minuut" op een stille site is een echte cron bij Vimexx nodig (staat al op de toegangslijst).
- Beveiliging: de bestaande WordPress-sleutel in de header `X-Grovia-Sleutel` (HTTPS), zoals bij GRO-112 en GRO-132. Geen aparte HMAC-ondertekening.
- Melding in wp-admin als de laatste geslaagde verzending ouder is dan twee dagen, zoals bij GRO-132.

## Buiten deze stap

- De beheerapp **bron** maken van de kinderen (WordPress wordt kopie, ADR-029 punt 6). Dat is een apart ticket; eerst moet de kopie betrouwbaar zijn.
- De historie uit de Sheet.
- Ixly koppelen aan `kind_id` (domeinontwerp stap 3).
- Webhooks van Mollie zelf: de orderstatus in WooCommerce is genoeg.

## Open punten voor Max

1. **Richting** — akkoord dat WordPress stuurt (push + nachtelijke run) in plaats van een pull via de WooCommerce-API? *Voorstel: ja.*
2. **Persoonsgegevens** — ouder (naam, e-mail, telefoon) en kind (naam, geboortedatum, club, team) in Azure SQL. De firewall-afweging uit ADR-024 opnieuw bekijken (domeinontwerp, Consequenties). *Voorstel: nu zo, firewall bij de livegang.*
3. **Eerste vulling** — één keer alle bestaande testabonnementen versturen met een knop in wp-admin (zoals "Nu synchroniseren" bij GRO-132). *Voorstel: ja.*

## Schatting

M–L: migratie en ontvangst met tests (± 0,5 dag), plugin met tests (± 0,5 dag), testen op test.grovia.nl.
