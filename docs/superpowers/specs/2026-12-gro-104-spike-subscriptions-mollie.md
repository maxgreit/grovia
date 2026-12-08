# GRO-104 Spike: Subscriptions + Mollie (iDEAL → SEPA, wisselend bedrag, verlengen op de 1e)

**Datum:** 2026-12-07 · **Omgeving:** test.grovia.nl (WooCommerce Subscriptions 9.4.2, Mollie Payments for WooCommerce in testmodus) · **Plan:** `docs/superpowers/plans/2026-12-07-gro-104-spike-subscriptions-mollie.md`

## Uitkomst in het kort

| Vraag | Uitkomst |
|---|---|
| 1. Eerste betaling iDEAL, verlengingen via SEPA-incasso | **Niet te testen zolang SEPA-incasso niet actief is in het Mollie-profiel.** Zonder SEPA biedt de Mollie-plugin bij een abonnement géén betaalmethode aan. |
| 2. Wisselend maandbedrag (trainingen × prijs) | **Werkt met maatwerk:** een filter op `wcs_renewal_order_created` van ~20 regels. Bewezen op test (€ 51 → € 63,75). |
| 3. Verlengen op de 1e, startmaand naar rato | **Verlengen op de 1e werkt standaard.** Naar rato werkt ook standaard, maar **op dagen, niet op trainingen**. Naar rato van trainingen is maatwerk. |

## Vraag 1: iDEAL → SEPA

**Wat we zagen**
- Testproduct #1802 met abonnementsplan (maandelijks, op de 1e). In de winkelwagen als abonnement: de checkout toont **geen enkele betaalmethode**. Hetzelfde product als eenmalige aankoop: iDEAL, Bancontact, KBC, Klarna en Overboeking verschijnen wel.
- `GET /wc/v3/payment_gateways` op test: `mollie_wc_gateway_ideal` heeft 0 `subscriptions`-supports, `mollie_wc_gateway_creditcard` heeft er 11. De Mollie-plugin zet abonnementsondersteuning bij iDEAL dus pas aan als SEPA-incasso (`directdebit`) in het profiel actief is. Dat is het mechanisme achter "eerste betaling iDEAL, daarna incasso": de iDEAL-betaling maakt een `directdebit`-mandaat aan.
- Kaart ondersteunt abonnementen wel, maar Mollie biedt Kaart op test niet aan (ook niet bij een eenmalige aankoop; in het profiel staat Krediet- en debetkaarten op *Uitgeschakeld*). Voor Grovia is kaart ook geen gewenste route.
- In het Mollie-dashboard staat SEPA-incasso op *Uitgeschakeld*, ook in testmodus. Inschakelen start een activeringsaanvraag. De aanvraag van Grovia loopt al opnieuw, dus niet aangeraakt.

**Conclusie:** de software blokkeert hetzelfde als Mollie: geen SEPA, dan geen abonnementen via Mollie. Er is geen technische omweg binnen de plugin. Zodra Mollie SEPA activeert, verschijnt iDEAL bij abonnementen en kan deze test in ±30 minuten opnieuw (taak 2 en 3 van het plan).

**Niet waargenomen, wel verwacht:** de Mollie-plugin schrijft bij een verlenging het totaal van de verlengingsorder af (`woocommerce_scheduled_subscription_payment_{gateway}` met `$renewal_order->get_total()`). Het aangepaste bedrag uit vraag 2 gaat dus naar Mollie. Te bevestigen in de herhaaltest.

## Vraag 2: wisselend maandbedrag

**Opzet:** abonnement #1803 (handmatig aangemaakt via de REST-API, zonder betaalmethode, € 51/maand), verlengingen geforceerd via Action Scheduler (`woocommerce_scheduled_subscription_payment`), omdat op test `DISABLE_WP_CRON` aan staat.

| Order | Mu-plugin | Regel | Totaal |
|---|---|---|---|
| #1804 (verlenging 1) | uit | 1 × € 51,00 | € 51,00 |
| #1805 (verlenging 2) | aan | 5 × € 12,75 | **€ 63,75** |

- Het abonnement zelf bleef op 1 × € 51,00 staan: alleen de verlengingsorder verandert. Dat is gewenst.
- Ordernotitie op #1805: "GRO-104 spike: 5 trainingen in 2026-12 × € 12,75 = € 63,75".

**De snippet** (stond tijdelijk als `wp-content/mu-plugins/gro104-spike-bedrag.php` op test, is verwijderd):

```php
add_filter( 'wcs_renewal_order_created', function ( $renewal_order, $subscription ) {
	$maand  = wp_date( 'Y-m' );                    // verlenging draait op de 1e van de maand die hij betaalt
	$aantal = gro104_trainingen_in_maand( $maand ); // spike: vaste tabel; echt: lessen per academie (GRO-121)
	$bedrag = round( $aantal * 12.75, 2 );
	foreach ( $renewal_order->get_items() as $item ) {
		$item->set_quantity( $aantal );
		$item->set_subtotal( $bedrag );
		$item->set_total( $bedrag );
		$item->save();
	}
	$renewal_order->calculate_totals();
	$renewal_order->save();
	return $renewal_order;
}, 10, 2 );
```

**Voor productie:** het aantal trainingen moet per academie en per maand komen (lessen, GRO-121), en de prijs per training uit het tarief (speler/keeper). De bron staat in de beheerapp-database; WordPress heeft dus een kopie nodig (bijv. een optie die de beheerapp elke nacht bijwerkt) of een API-call bij het aanmaken van de verlenging. Een API-call op het moment van afschrijven maakt de verlenging afhankelijk van de beheerapp; een kopie heeft de voorkeur.

## Vraag 3: verlengen op de 1e en naar rato

- Subscriptions 9.4 werkt met **abonnementsplannen** op een gewoon product (het oude producttype "Simple subscription" staat uit en Woo raadt de plannen aan). Verlengen op de 1e is een instelling van het plan: `subscription_payment_sync_date: {day: 1}`. In de winkelwagen: "Renews: on the 1st of each month".
- Instelling *First billing behavior* op *Prorate until the next billing date*: op 7 december rekent de checkout **€ 41,13** = 25/31 × € 51. Naar rato dus op **dagen**.
- Grovia wil naar rato op **resterende trainingen** (ADR-025). Dat vraagt maatwerk bij de eerste bestelling, bijvoorbeeld via `woocommerce_before_calculate_totals` (aantal resterende trainingen × prijs), of de instelling *Charge on the next billing date* plus een losse eerste order. Uit te werken in GRO-107.
- Let op: met plannen toont de productpagina ook "One-time purchase". Voor abonnementsproducten moet dat uit (GRO-107).

## Advies

**Aanbeveling:** door met WooCommerce Subscriptions + Mollie. Twee van de drie vragen zijn beantwoord en vragen alleen klein maatwerk; de derde wacht alleen op de SEPA-activatie bij Mollie, niet op een technisch probleem.

**Afgewogen alternatieven**
- *SEPA-incasso direct bij de eerste betaling* (zonder iDEAL): vraagt ook SEPA in het profiel, en ouders moeten dan hun IBAN intikken. Geen voordeel zolang Mollie SEPA niet activeert.
- *Zelf incasseren via de Mollie-API vanuit de beheerapp* (eigen mandaten en verlengingen, Subscriptions alleen voor de eerste bestelling of helemaal niet): meer controle over bedragen, maar veel meer bouwwerk (mandaten, retries, webhooks, Mijn account) en vraagt óók SEPA. Alleen overwegen als Subscriptions op andere punten vastloopt.
- *Een andere betaalprovider* (bijv. Stripe, al geïnstalleerd): pas relevant als Mollie SEPA blijft weigeren.

**Gevolgen voor vervolgtickets (concept)**
- **Nieuw (S, A): herhaaltest iDEAL → SEPA** zodra Mollie SEPA heeft geactiveerd: eerste bestelling met iDEAL, mandaattype controleren, verlenging forceren, bedrag en methode in Mollie controleren. Product #1802 staat nog (verborgen) op test.
- **GRO-107:** producten met een plan (maandelijks, op de 1e), "One-time purchase" uit, maandbedrag via `wcs_renewal_order_created`, eerste maand naar rato van trainingen (maatwerk, zie vraag 3).
- **GRO-108:** let op dat één bestelling met twee kinderen bij plannen ook één abonnement wordt; onveranderd t.o.v. ADR-023.
- **GRO-113:** verlengingsorders zijn herkenbaar aan `wcs_order_contains_renewal()`; de router moet die overslaan.
- **GRO-121:** levert het aantal trainingen per academie per maand; WordPress heeft daar een kopie van nodig.
- **GRO-110:** een SEPA-incasso is pas na enkele dagen definitief; de verlengingsorder blijft tot dan open. Daar hoort de melding bij een mislukte incasso bij.

## Wat er op test is achtergebleven

- Instelling *First billing behavior* = *Prorate until the next billing date* (was *Charge full amount at sign-up*).
- Product #1802 "GRO-104 test maandabonnement speler" (verborgen), voor de herhaaltest.
- Abonnement #1803 en orders #1804 en #1805: geannuleerd. Geen geplande acties meer.
- De mu-plugin is verwijderd.
- Op live en in het Mollie-liveprofiel is niets gewijzigd. In het Mollie-dashboard is alleen de weergave op *Testmodus* gezet.

## Herhaaltest

**Datum:** 2026-12-08 · **Ticket:** GRO-131 · **Omgeving:** test.grovia.nl, Mollie-testmodus van org Grovia (profiel `pfl_MRk5AqDvwz`)

**Voorwerk**
- Test.grovia.nl had de Mollie-testsleutel van een ander Mollie-account (meegekomen met de kopie van productie). Daardoor zag test SEPA-incasso niet, ook niet nadat het in org Grovia aanstond. Max heeft de testsleutel van org Grovia ingevuld. Productie gebruikt de live-sleutel van org Grovia; daar staan iDEAL en SEPA-incasso live aan.
- Na *Vernieuw Mollie betaalmethoden*: actief zijn iDEAL en SEPA-incasso.

**Verloop** (product: *Abonnement speler – Schagen United Academie*, plugin grovia-abonnementen 0.9.0 in plaats van testproduct #1802 en de mu-plugin)

| Stap | Order | Mollie | Methode | Bedrag |
|---|---|---|---|---|
| Checkout met abonnement: alleen iDEAL aangeboden | #1838 | `tr_wCfDSGUuZJbMEsZVw4eaJ`, betaald | iDEAL | € 38,25 (naar rato december) |
| Mandaat aangemaakt door die betaling | — | `mdt_FKfxMrQtiG` op IBAN (SEPA-incasso), bevestigd door de iDEAL-betaling | — | — |
| Abonnement | #1839 | klant `cst_u6G99DuBMK` | — | volgende betaling 1 januari 2027 |
| Verlenging geforceerd (Geplande acties) | #1840 | `tr_ofypUoXJJPgw2ejE45eaJ`, betaald, incassodatum 9 december | SEPA-incasso (`mollie_wc_gateway_directdebit`) | € 38,25 |

- Ordernotitie op #1840: "Grovia: 3 training(en) in 2026-12 bij SU × € 12,75 = € 38,25." Het bedrag dat Mollie afschrijft is gelijk aan het totaal van de verlengingsorder.
- Tot de testbetaling is bevestigd staat de verlengingsorder op *In de wacht*; daarna *In behandeling*. Het abonnement blijft actief.
- De verlenging is in december geforceerd en rekent daarom de trainingen van december. Op 1 januari rekent hij die van januari.
- Kleine bijzonderheid: de Mollie-plugin zet op #1840 ook de notitie "Betaling via iDEAL | Wero", omdat het mandaat via iDEAL is ontstaan. In Mollie is de betaling een SEPA-incasso.

**Conclusie:** eerste betaling met iDEAL, verlengingen automatisch met SEPA-incasso, met het bedrag uit de verlengingsorder. Vraag 1 is daarmee positief beantwoord.

**Opgeruimd:** abonnement #1839 geannuleerd, geen geplande acties meer. Er is geen mu-plugin gebruikt. Orders #1838 en #1840 blijven als testsporen staan.

**Niet getest:** de pauzekorting op een echte verlenging (testabonnement #1837, verwacht € 12,75 op 1 januari). Een geforceerde verlenging in december rekent met december en zegt daar niets over.
