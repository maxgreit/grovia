# Prototype beheerapplicatie abonnementen — ontwerp

**Datum:** 2026-11-10 · **Classificatie:** Spike (visualisatie, geen productiecode) · **Bron:** Notion-meeting "WooCommerce overleg" (2026-11-10)

Stap 1 van 4 in het voorstel aan Grovia:

1. Visualisatie van een mogelijke beheerapplicatie (dit document)
2. Visualisatie van de mijn-account-pagina voor ouders
3. Wat er nodig is om het te realiseren (database, weg van de Google Sheet)
4. Voorstel met urenindicatie (werk in ruil voor aandelen)

## Probleem

Grovia wil van drie cycli per jaar naar een doorlopend abonnement per kind. In de meeting gaven Berry en Jeffry aan dat er al veel geld in de huidige automatisering zit en dat ze de kosten niet opnieuw willen laten oplopen. Ze willen eerst zien hoe het eruitziet voordat ze investeren. Een klikbaar prototype maakt de eindvisie concreet: één eigen beheerapplicatie voor abonnementen, deelnemers, lessen, financiën en klantenservice.

## Ontwerp

**Vorm.** Eén los HTML-bestand met vanilla JS en zonder build, in `docs/voorstel-abonnementen/`. Er is een app-shell met een zijbalk. Elk scherm is een view die je via de navigatie opent. Detailpanelen gaan open als drawer. Alle data is verzonnen.

**Basis.** Voor de layout en UI-patronen gebruik ik de eigen projecten Aard'g Portal en Sally als voorbeeld, zie "Hergebruik" hieronder. De code wordt niet gekopieerd: het prototype is statisch.

**Huisstijl.** Kleuren van grovia.nl (Elementor-kit): oranje `#FF5C00` als primaire kleur, `#E63812` als accent en `#171A09` als bijna-zwart voor tekst. Olijfgroen `#454B1B` (de kleur van het Grovia-icoon) is de tweede kleur. De basis is licht en wit-achtig, met een warme off-white achtergrond en witte kaarten. Lettertype: Figtree. Linksboven staat het Grovia-icoon (`favicongrovia-300x300.webp`). Het witte volledige logo (`logogroviawit-600x445.webp`) staat ernaast klaar voor een donkere achtergrond. Beide komen van grovia.nl. Een label "Concept" staat in de topbar.

**Schermen:**

| Scherm | Inhoud |
|---|---|
| Dashboard | Actieve abonnees, terugkerende omzet per 4 weken, nieuwe aanmeldingen, opzeggingen en pauzes, en de verdeling over academies |
| Abonnementen | Lijst per kind met status (actief, gepauzeerd, opgezegd, zomerstop), volgende incasso, academie en type. Een drawer toont een tijdlijn met pauzeren, hervatten en opzeggen |
| Deelnemers | Eén record per kind, gekoppeld aan het account van de ouder. Toont abonnement, assessments en team |
| Lessenkalender | Lessen per academie per periode van 4 weken. Je kunt een les als uitgevallen markeren. Het scherm toont het effect: de volgende factuur wordt automatisch lager |
| Financieel | Afdracht per vereniging per periode, omzet incl. en excl. btw, en de verrekeningen door uitval |
| Klantenservice | Inbox met gesprekken van ouders, gekoppeld aan het kind en het abonnement |

Een tegel "Bestaande koppelingen" toont dat Ixly, Action Type, FunnelKit en de teamindeling blijven werken.

**Richting voorstel.** Het prototype toont alleen de eindvisie, de eigen applicatie. Fase-labels (pilot of fase 2) stonden er eerst in, maar zijn op verzoek van Max (2026-11-10) weggehaald. Welk deel in de pilot kan, komt terug in stap 3 en 4.

**Delen.** Max host de pagina zelf, bijvoorbeeld op zijn VM, achter een wachtwoord en met `noindex`. Het gaat om een conceptpagina met de naam en kleuren van de klant, en die hoort niet publiek vindbaar te zijn.

## Hergebruik

De visuele basis is Aard'g Portal (`aardg/portal/frontend`), hetzelfde soort app: een intern portal met inbox, WooCommerce-abonnementen en financieel.

- **Shell en tokens:** een smalle module-rail links, een paginakop met acties en kaarten op een warme, lichte achtergrond (`theme.css`). De accentkleur wordt Grovia-oranje.
- **Statussen van abonnementen:** overgenomen uit `labels.ts` (actief, gepauzeerd, loopt af, geannuleerd, verlopen) met de overgangen uit `app/context/writes.py`. Pauzeren kan vanuit actief, hervatten vanuit gepauzeerd, opzeggen vanuit actief of gepauzeerd.
- **Inbox:** statustabs met tellers, een gesprekkenlijst, een thread met interne notities, en een contextkolom met de abonnementen van de ouder.
- **Financieel:** een periodekiezer, KPI-tegels met een delta en SVG-grafieken zonder bibliotheek.
- **Uit Sally (`sally_frontend`):** een detail- of filterpaneel dat van rechts inschuift, en statuspillen met een gekleurd bolletje.

## Consequenties

- Geen wijziging aan de bestaande keten. Het prototype staat los van de code.
- De schermen worden de posten in de urenindicatie van stap 3 en 4.

## Aannames en defaults

- Alleen verzonnen kinderen, ouders en bedragen (regel datatoegang). Niets uit de Deelnemers-sheet of het transcript.
- Facturatie per 4 weken in het prototype. Maandelijks kan ook. De keuze ligt bij Grovia.
- De verrekening bij uitval is zichtbaar als korting op de volgende periode, zonder terugstorting (zoals besproken).
- Teamindeling en Ixly staan niet als eigen scherm in het prototype, alleen als tegel.
