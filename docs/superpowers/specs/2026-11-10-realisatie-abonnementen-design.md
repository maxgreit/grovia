# Wat er nodig is: database en systemen omzetten — ontwerp

**Datum:** 2026-11-10 · **Classificatie:** Architectural (verschuift de bron van waarheid van de Google Sheet naar een database) · **Bron:** meeting "WooCommerce overleg" en stap 1 en 2

Stap 3 van 4. Dit document en `docs/voorstel-abonnementen/realisatie.html` beschrijven wat er gebouwd en omgezet moet worden. De uren komen in stap 4 en hangen aan de werkpakketten hieronder.

## Probleem

De administratie draait op de Google Sheet "Grovia Deelnemers" met Apps Script (dagelijkse run om 07:00, acht stappen). Die opzet loopt tegen grenzen aan:
- de 6-minutenlimiet;
- beveiligde tabbladen waardoor menuknoppen voor Berry en Jeffry falen;
- koppelen op een getypte naam (dubbele rijen, onterechte betaalverzoeken);
- datums die als tekst bewaard moeten worden (ADR-016).

Abonnementen voegen per kind een doorlopende geschiedenis toe: pauzes, verlengingen, verrekeningen. Daar is een sheet niet voor gemaakt.

## Ontwerp

**Nieuwe opzet.**
- **WordPress/WooCommerce** blijft de winkel en de omgeving voor ouders: WooCommerce Subscriptions met Mollie-incasso en een mijn-account-pagina in Grovia-stijl.
- **Een Grovia-platform op Azure** wordt de administratie. Dat bestaat uit Azure SQL, een API met geplande taken en de beheerapp.
- **WooCommerce stuurt wijzigingen via webhooks** (orders, abonnementen, klanten). Een nachtelijke controle vangt gemiste berichten op.
- **De bestaande Azure Functions blijven:** Ixly-aanmelding, status en scores, de herinneringen, Mollie en WhatsApp. Ze worden aangeroepen door de taken van het platform in plaats van door Apps Script.
- **FunnelKit blijft** voor de mails en de WhatsApp-uitnodigingen.

**Database (Azure SQL).** Kerntabellen:

| Tabel | Inhoud |
|---|---|
| `ouder` | WooCommerce-klant (koppeling op klant-ID) |
| `kind` | Vast profiel: naam, geboortedatum, club, team. Hoort bij één ouder |
| `academie` | Vereniging, trainingsdag, tarieven, afdracht |
| `abonnement` | Spiegel van het WooCommerce-abonnement: kind, academie, speler of keeper, status, volgende betaling |
| `abonnement_gebeurtenis` | Tijdlijn: aangemaakt, gepauzeerd, hervat, opgezegd, korting |
| `periode` | Blokken van 4 weken per seizoen, met vakantie- en zomerweken |
| `les` | Training per academie per datum, met status (gepland, uitgevallen) en reden |
| `verrekening` | Korting per abonnement door een uitgevallen les, met de verlenging waarop hij is verrekend |
| `betaling` | Verlengingsorders en hun status bij Mollie |
| `assessment` | Ixly-taken (de huidige order-meta-brug), status, afrondingsdatum |
| `score` | Blokken- en Rally-scores (nu tabblad "Ixly Scores") |
| `action_type` | Inzendingen en koppeling (nu "Handmatig koppelen") |
| `groepsindeling` | Per seizoen, periode en kind: voorgestelde en definitieve groep |
| `log` | Wat er verstuurd of mislukt is (nu tabblad "Log") |

Een kind is de sleutel, niet `naam_slug`. Historische seizoenen uit de Sheet gaan eenmalig mee bij de migratie.

**Systemen omzetten.** Het gebeurt module voor module, en de Sheet blijft draaien tot een module over is. Daarna wordt dat deel van de Sheet alleen-lezen. De volledige mapping per tabblad en per runstap staat op de pagina.

**Werkpakketten** (basis voor de urenindicatie in stap 4):

| # | Werkpakket |
|---|---|
| W1 | WooCommerce Subscriptions en Mollie-incasso inrichten: producten per academie, varianten speler en keeper, instellingen, testmodus |
| W2 | Kindprofielen en keuze van het kind bij aankoop, in plaats van de getypte naam |
| W3 | Mijn-account in Grovia-stijl: overzicht, kindpagina, pauze met einddatum, opzeggen, abonneekorting |
| W4 | Bestaande keten geschikt maken voor abonnementen: tags, router (een verlenging mag Ixly en WhatsApp niet opnieuw starten), FunnelKit-flows |
| W5 | Database en sync: schema, webhooks, nachtelijke controle, eenmalige migratie van de Sheet |
| W6 | Beheerapp basis: login met 2FA, rollen, hosting op Azure |
| W7 | Schermen abonnementen, deelnemers en dashboard |
| W8 | Lessenkalender, uitval en verrekening, vakantie en zomerstop (verlengingsbedrag en betaaldatum in WooCommerce bijwerken) |
| W9 | Financieel: afdracht per periode |
| W10 | Apps Script omzetten: ingest, Action Type, Ixly-afronding, herinneringen |
| W11 | Teamindeling en MiniMove omzetten |
| W12 | Klantenservice-inbox |
| W13 | Beveiliging en privacy: eigenaarschapscontroles, AVG, hardening van WordPress |
| W14 | Testen, begeleiding van de SVW-pilot, documentatie en overdracht |

**Volgorde.**
1. W1–W4 vóór de proeftrainingen van SVW in februari 2027. De start is in maart.
2. Daarna W5–W9, zodat Kolping en Schagen bij cyclus 3 de keuze kunnen bieden.
3. W10–W12 volgen. W13 en W14 lopen door alles heen.

**Hergebruik.**
- De WooCommerce-naar-Azure SQL-pipeline van Aard'g (`aardg/woocommerce`: klanten, orders, abonnementen, anonimisering) draait in productie. Die is de basis voor W5.
- Aard'g Portal (`aardg/portal`: FastAPI, React, Azure SQL) levert de app-shell, het abonnementenbeheer en de inbox. Dat is de basis voor W6, W7 en W12.
- De Grovia-logica in Apps Script is gedekt door 321 tests. De regels gaan mee naar Python, de tests dienen als referentie.

## Consequenties

- De Google Sheet is niet langer de bron van waarheid. Berry en Jeffry werken in de beheerapp, en trainers krijgen een eigen weergave of een export.
- Er komen meer mails (incassoberichten, pauzebevestigingen). De bekende verzendlimiet van Vimexx wordt daardoor urgenter (Notion-taak "Mail-infrastructuur").
- Webhooks beperken het pollen van de WooCommerce-API. De WAF-403 bij Vimexx blijft een risico voor de nachtelijke controle.
- Een verlenging is een nieuwe order. De plugin `grovia-automations.php` moet verlengingen herkennen en overslaan, anders gaan Ixly-uitnodigingen en WhatsApp opnieuw uit.

## Aannames en defaults

- Azure SQL en een Python-API, zoals bij Aard'g. Dat is één stack voor beide klanten en past bij de bestaande Azure Functions.
- De Action Type-formulieren blijven Google Forms. Alleen de koppeling verhuist.
- Mail voor de inbox via IMAP of Microsoft Graph, afhankelijk van waar grovia.nl de mail host. Nog na te gaan.
- Datum van cyclus 3 bij Kolping en Schagen: nog op te vragen bij Grovia.
