# Glossarium — Grovia Automations

| Term | Betekenis |
|---|---|
| FunnelKit | WordPress plugin voor e-mailautomatisering en CRM |
| Ixly | Aanbieder van online assessments voor de sportsector |
| WCAPI | WooCommerce REST API — voor het uitlezen van winkeldata |
| Azure Functions | Serverless compute-dienst van Microsoft Azure |
| Azure SQL | Beheerde SQL-database in Microsoft Azure |
| PowerBI | Microsoft-tool voor data-visualisaties en dashboards |
| WABA | WhatsApp Business Account — Meta-account waaronder telefoonnummer en templates vallen |
| Phone Number ID | Meta-identifier van het gekoppelde WhatsApp-telefoonnummer (env var: `WHATSAPP_PHONE_NUMBER_ID`) |
| E.164 | Internationaal telefoonformaat zonder + prefix, bijv. `31612345678` |
| WhatsApp template | Vooraf door Meta goedgekeurd berichtformaat voor zakelijke WhatsApp-berichten |
| Meta Cloud API | Meta's cloud-hosted API voor het versturen van WhatsApp Business berichten |
| Action Type | MBTI-achtig vierletterig persoonlijkheidstype (bijv. `ISTJ`), uitkomst van de Action Type-test |
| Dichotomie | Eén van de vier assen waaruit een Action Type is opgebouwd: E/I, S/N, T/F, J/P |
| Action Type-test | Google Form per vereniging; scoring via `ARRAYFORMULA` in een apart "Resultaten"-tabblad |
| Cyclus | Een trainingsblok. Drie per seizoen: C1, C2, C3 |
| Seizoenkaart | Inschrijving voor alle drie de cycli tegelijk. `SMT` (met tenue) of `SZT` (zonder tenue) |
| Afdracht | €20 per deelnemer per cyclus, excl. btw, af te dragen aan de vereniging |
| Rol | Speler of Keeper. Bij cycli en seizoenkaarten afgeleid uit de WooCommerce-categorie (Voetbaltraining / Keeperstraining) → kolom `rol` in Deelnemers. Bij evenementen een keuze op de productpagina (categorie `keuze-speler-keeper`) → alleen ordermeta "Speler of keeper", niet in Deelnemers (ADR-019) |
| `keuze-speler-keeper` | Productcategorie die de verplichte keuze speler/keeper op de productpagina aanzet (child-theme). Geen categorie = geen keuze |
| `formulier` | Productcategorie die de verplichte velden Vereniging en Team op de productpagina aanzet (child-theme) |
| Schoolcode | Code van 2-3 letters per academie: `KA` (Kolping), `SU` (Schagen United), `MM` (MiniMove), `SVW`. Afgeleid van de productcategorie-slug via `school_map` in `grovia-automations.php` en Config D:E; komt terug in tags, mails en rapportages |
| Strippenkaart | Het enige aankooptype voor MiniMove sinds 2026-08-05 (4, 6 of 8 keer per cyclus). `seizoenkaart` en `hele-cyclus` bestaan als `type_aankoop` alleen nog voor historische MiniMove-orders |
| MiniMove Deelnemers / MiniMove Aanwezigheid | Tabbladen voor MiniMove-aankopen en aanwezigheid, bijgewerkt in stap 7 van de dagelijkse run (ADR-012) |
| `bedrag_correctie` | Handmatige kolom in Deelnemers die WooCommerce overrulet in het Financieel-rapport: seizoenstotaal van het kind. Leeg = WooCommerce telt, `0` = expliciet nul (ADR-015) |
| `seizoen\|naam_slug` | Sleutel van het tabblad "Ixly Scores": een scorerij hoort bij één seizoen, een terugkerend kind wordt volgend seizoen opnieuw gemeten (ADR-015) |
| Groepsnaam | Vrij label per segment in de teamindeling (bijv. `C3`, `C2a`, `C2b`), Config `AE`; volgorde sterk → zwak |
| Inschrijving | De WooCommerce-**variatie** die cyclus of seizoenkaart bepaalt. Komt uit de API als regelmeta `pa_inschrijving` met de ruwe slug als waarde (`cyclus-1`), niet het zichtbare label — géén categorie |
| `reminder_anker` | De datum vanaf wanneer de reminder-drempels tellen. Leeg = val terug op `uitgenodigd_op`. Bestaat om het schema per rij te kunnen herstarten (ADR-010) |
| Fysio-toestemming | Optionele toestemming op de checkout voor de fysieke testen en de declaratie daarvan via de basisverzekering fysiotherapie |
| `toestemming-vereist` | Productcategorie die het toestemmingsvinkje aanzet (opt-in). Geen categorie = geen vinkje |
| Potentieprofiel | Het samengestelde beeld van een deelnemer; blijft onvolledig zonder fysio-toestemming |
| Toestemmingsverklaring | Het door Grovia en SMC Dijk en Waard goedgekeurde document dat vastlegt waarvoor toestemming wordt gegeven. Schrijft letterlijk voor met welke tekst het checkout-hokje wordt aangevinkt (ADR-011) |
| SMC Dijk en Waard | Fysiotherapiepraktijk in Heerhugowaard; partner die twee keer per seizoen de fysieke testen afneemt |
| MoveHealth | Het app-systeem waarin deelnemers hun testresultaten en een persoonlijk blessurepreventieprogramma krijgen |
| Vangnet | Het terugvullen van een lege `geboortedatum_kind` uit het tabblad Geboortedatums, elke run (ADR-016). Beschermt ook als de tabbladbeveiliging ooit uitstaat; gelogd in runlog en Log-tabblad |
| Overzicht | Tabblad met één `QUERY`-formule op Deelnemers, niet beveiligd; waar Berry en Jeffry via filterweergaven filteren/sorteren nu Deelnemers alleen-lezen is (ADR-016) |
| Beheerapp | De eigen beheeromgeving op intern.grovia.nl (ADR-024); vervangt stap voor stap de Sheet |
| Spiegelen | Een kopie van gegevens naar de beheerapp terwijl de Sheet de bron blijft (Ixly, GRO-126) |
| Voorproef | Onderdeel van de beheerapp dat alleen zichtbaar is voor adressen in `GROVIA_VOORPROEF_GEBRUIKERS`; voor de rest bestaat het niet |
| Meerwerk | Werk buiten de afgesproken scope (1.1–1.15, 2.1–2.8). Pas na akkoord van Grovia in de app telt het mee en verhoogt het het maximum |
| Projectbeheer | Wie op de projectpagina uren boekt en facturen registreert (`GROVIA_PROJECTBEHEER`), los van de rollen |
| Periode | In de beheerapp een kalendermaand; het tarief is een maandbedrag (ADR-025). Niet te verwarren met een cyclus |
| Tekstkolommen | `geboortedatum_kind`, `team` en `order_ids` — kolommen die Sheets zelf zou omzetten naar datum- of getalcellen en daarom vóór elke `setValues` op platte tekst (`@`) geforceerd worden. Zie `TEKST_KOLOMMEN` in `Sheet.gs` (ADR-016) |

## Let op: vier seizoensgrenzen

Er bestaan bewust meerdere definities van "seizoen" naast elkaar:

| Grens | Waar | Waarom |
|---|---|---|
| **1 juni** | `Financieel.gs` | Cyclusverkoop voor het nieuwe seizoen begint al in juni/juli; die orders horen bij het nieuwe seizoen |
| **1 mei** | `bepaalInschrijfSeizoen()` in `Deelnemers.gs` en `bepaalTeamSeizoen()` in `Teams.gs` | De seizoensomslag die Grovia zelf hanteert; de lichting schrijft zich al in het voorjaar in (ADR-021) |
| **1 augustus** | `bepaalSeizoen()` in `Deelnemers.gs` | Alleen nog voor `MiniMove.gs` en de seizoenkeuze van stap 6 |
| **kalendermaand** | `periode` in de beheerapp | Facturatie van abonnementen per maand (ADR-025); een seizoen loopt daar van augustus tot en met juli |

Deelnemers en de teamindeling delen sinds ADR-021 de 1-meigrens. Oudere rijen kunnen nog met de 1-augustusregel gestempeld zijn; daarom leidt de teamindeling het seizoen af uit `uitgenodigd_op` (`teamSeizoenVanDeelnemer`) in plaats van het `seizoen`-veld te lezen. Verschuif je één grens, dan verschuif je niet automatisch de andere — en dat is de bedoeling.

## Let op: drie termen voor hetzelfde

Voor het blessurepreventie-onderdeel bestaan drie formuleringen naast elkaar, bewust nog niet gelijkgetrokken:

- **"testen en meten"** — de terminologie van de klant zelf, gebruikt in de toestemmingsverklaring en op de infopagina
- **"fysieke intakes en behandelingen"** — in de plugin-beschrijving en de URL-slug `/toestemming-fysieke-intakes/`
- **"testen"** — in de pop-uptekst, letterlijk zo door de klant aangeleverd

Gelijktrekken raakt de pop-up, de plugin-beschrijving en de slug (met een redirect voor de oude). Dat is een aparte klus.

## Let op: "welkomstmail" is dubbelzinnig

Het woord wordt voor twee verschillende mails gebruikt:

- **De uitnodigingsmail** van de Azure Function `ixly-aanmelding` (`bouw_uitnodiging()` in `grovia_mail.py`): de links naar de Ixly-games (`login_url`) plus de Action Type-test. Alleen voor `KA`/`SU`.
- **De bevestigingsmail voor SVW-proeftrainingen**, door Max in FunnelKit ingericht (buiten deze repo, inhoud niet in git).

Gebruik in docs en tickets de specifieke naam, niet "welkomstmail".
