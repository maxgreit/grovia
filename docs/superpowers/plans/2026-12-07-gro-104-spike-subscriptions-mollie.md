# GRO-104 Spike Subscriptions + Mollie — testplan

> **Voor wie uitvoert:** dit is een spike zonder productiecode. Stappen zijn handelingen op test.grovia.nl en in het Mollie-testdashboard, elk met een controleerbaar resultaat. Werk ze in volgorde af en noteer de uitkomst direct in de notitie (taak 5).

**Doel:** Vaststellen of WooCommerce Subscriptions met Mollie (1) eerst iDEAL en daarna SEPA-incasso kan, (2) een wisselend maandbedrag kan afschrijven en (3) op de 1e van de maand kan verlengen met een startmaand naar rato.

**Aanpak:** Eén testproduct (maandabonnement speler) op test, één testklant, één eerste bestelling met iDEAL in Mollie-testmodus. Verlengingen forceren we met de hand, omdat de cron op test uit staat. Het wisselende bedrag proberen we met een tijdelijke mu-plugin die alleen op test staat en na de spike weer weg gaat.

**Middelen:** WooCommerce Subscriptions 9.4.2, Mollie Payments for WooCommerce (testmodus), Action Scheduler, DirectAdmin-API (voor de mu-plugin), ingebouwde browser van de app met de sessie van Max.

**Spec:** Notion-ticket GRO-104 (https://app.notion.com/429693b72ec68120bcfbd695c9651ad4), ADR-023, addendum ADR-025.

## Vaste kaders

- Alleen test.grovia.nl en het Mollie-**test**dashboard. Niets op grovia.nl (live), niets in het Mollie-liveprofiel.
- Tijdslimiet 3 uur. Na 3 uur: stoppen en de stand rapporteren.
- Prijs per training: speler € 12,75. Een maand met 4 trainingen = € 51,00, met 5 trainingen = € 63,75.
- De Subscriptions-licentie op test niet heractiveren.
- De mu-plugin staat alleen op test en wordt na taak 4 verwijderd. Hij komt in de notitie, niet in de code van de repo.
- Mail staat op test uit. Dat blijft zo.

## Waar je op moet letten

1. **Mollie-testmodus zonder SEPA:** heeft het testprofiel geen SEPA-incasso, dan geeft de verlenging een fout in plaats van een incasso. Noteer de exacte foutmelding (order-notitie op de verlengingsorder). Dat is zelf een uitkomst, geen reden om door te gaan met Kaart zonder dat te melden.
2. **Bedrag van de eerste betaling bij synchroniseren:** met "naar rato" kan Subscriptions een eerste bedrag van € 0 of een deelbedrag rekenen. Controleer welk bedrag Mollie echt afschrijft, niet alleen wat WooCommerce toont.
3. **Verlenging met de hand:** "Verlengingsorder aanmaken" maakt een order zonder af te schrijven. "Verlengingsbetaling verwerken" (of de geplande actie `woocommerce_scheduled_subscription_payment` draaien) schrijft echt af. Gebruik de tweede.
4. **Staging-modus van Subscriptions:** staat het abonnement op "Handmatige verlenging", dan heeft Subscriptions test als kopie herkend. Dan eerst in de Subscriptions-instellingen automatische betalingen aanzetten, en noteren dat dit live niet nodig is.
5. **Opruimen:** de mu-plugin en het testabonnement mogen geen verlengingen blijven plannen. Na afloop het abonnement annuleren en de mu-plugin verwijderen.

---

### Taak 1: Voorbereiden (Mollie-testmodus en instellingen)

- [ ] **Stap 1:** Max logt in op het Mollie-dashboard en zet in **testmodus** SEPA-incasso aan (Instellingen → Betaalmethoden, schakelaar Test). Resultaat: SEPA-incasso staat aan in testmodus, of het dashboard laat zien waarom dat niet kan. Lukt het niet: noteren en verder met Kaart als terugvaloptie in taak 2.
- [ ] **Stap 2:** Op test: WooCommerce → Instellingen → Mollie instellingen → Betaalmethodes → "Vernieuw Mollie betaalmethoden". Resultaat: SEPA-incasso staat in de lijst met actieve methodes.
- [ ] **Stap 3:** WooCommerce → Instellingen → Subscriptions: "Verlengingen synchroniseren" aan, op de 1e van de maand; "Naar rato bij de eerste betaling" aan. Noteer de exacte opties die er zijn. Resultaat: de instellingen zijn opgeslagen.

### Taak 2: Eerste betaling met iDEAL (vraag 1, deel 1, en vraag 3)

- [ ] **Stap 1:** Maak het product "GRO-104 test maandabonnement speler": een eenvoudig abonnement van € 51,00 per maand, verlenging op de 1e. Resultaat: het product is gepubliceerd op test (verborgen in de catalogus).
- [ ] **Stap 2:** Bestel het als testklant (nieuw account) via de gewone checkout op pagina 342, met iDEAL en in Mollie testmodus status "betaald". Resultaat: de order staat op "In behandeling" of "Voltooid" en er bestaat een abonnement.
- [ ] **Stap 3:** Noteer: het ordernummer, het bedrag van de eerste betaling (WooCommerce én Mollie), de datum van de volgende betaling op het abonnement en of de checkout "naar rato" toont. Resultaat: antwoord op vraag 3.
- [ ] **Stap 4:** In het Mollie-testdashboard bij de klant: is er een mandaat aangemaakt, en van welk type (`directdebit` of `creditcard`)? Resultaat: mandaat ja/nee met type.

### Taak 3: Verlenging forceren (vraag 1, deel 2)

- [ ] **Stap 1:** Op het abonnement: actie "Verlengingsbetaling verwerken". Resultaat: er is een verlengingsorder.
- [ ] **Stap 2:** Noteer: het ordernummer, de status, de betaalmethode volgens de order en de order-notities van Mollie. Controleer in het Mollie-testdashboard het bedrag en de methode van de betaling. Resultaat: antwoord op vraag 1. Verwacht: methode "SEPA-incasso", status "open" of "betaald" na een testtransitie.
- [ ] **Stap 3:** Faalt de verlenging, noteer dan de exacte foutmelding en ga verder met taak 4. Dat deel van het advies wordt dan een escalatie.

### Taak 4: Wisselend maandbedrag (vraag 2)

- [ ] **Stap 1:** Zet via de DirectAdmin-API (`CMD_API_FILE_MANAGER`, `action=edit`) het bestand `public_html/test/wp-content/mu-plugins/gro104-spike-bedrag.php` neer. Het hangt aan `wcs_renewal_order_created` (filter, geeft de order terug) en zet bij de verlengingsorder het aantal van de productregel op het aantal trainingen in de maand van de verlenging. Voor de spike is dat een vaste tabel, bijvoorbeeld `['2027-01' => 4, '2027-02' => 5]`; de prijs blijft € 12,75 per training. Daarna `calculate_totals()`. Resultaat: het bestand staat op de server en de testsite geeft geen fout.
- [ ] **Stap 2:** Verwerk nog een verlenging zoals in taak 3. Resultaat: het bedrag op de verlengingsorder en in Mollie is € 63,75 (5 trainingen) of € 51,00 (4), afhankelijk van de maand. Noteer welke.
- [ ] **Stap 3:** Ga na of het abonnement zelf (het totaal voor volgende verlengingen) veranderd is. Verwacht: nee, alleen de verlengingsorder.
- [ ] **Stap 4:** Verwijder de mu-plugin en annuleer het testabonnement. Resultaat: de mu-plugin staat niet meer in de lijst en er zijn geen geplande acties meer voor dit abonnement.

### Taak 5: Notitie en advies

**Bestanden:**
- Maken: `docs/superpowers/specs/2026-12-gro-104-spike-subscriptions-mollie.md`

- [ ] **Stap 1:** Schrijf de notitie met per vraag de uitkomst (*werkt standaard* / *werkt met maatwerk* / *werkt niet* + het alternatief), de ordernummers, de bedragen, het type mandaat, de betaalmethode van de verlenging, de code van de mu-plugin en de exacte instellingen uit taak 1.
- [ ] **Stap 2:** Schrijf het advies: een aanbeveling, de afgewogen alternatieven (SEPA direct bij de eerste betaling; zelf incasseren via de Mollie-API vanuit de beheerapp) en de gevolgen voor GRO-107, 108 en 113 als concept.
- [ ] **Stap 3:** Controleer met `git status` dat alleen de notitie (en eventueel `docs/DOC-SIGNALS.md`) gewijzigd is. Commit op `GRO-104`.
- [ ] **Stap 4:** Overdracht volgens `~/.claude/CLAUDE.md`, en GRO-104 in Notion op **Review**.
