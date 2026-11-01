---
description: Start een nieuwe sessie — laad context en bevestig begrip
---

Voer de volgende stappen in deze volgorde uit:

-1. **Mappen van deze sessie.** Een sessie kan meerdere mappen bevatten: de werkmap plus de extra werkmappen die het systeem meldt (additional working directories, `--add-dir`). Elke map met een eigen `CLAUDE.md` is een **project**; een map zonder `CLAUDE.md` noem je in de samenvatting en sla je verder over.
   - **Eén project** (de normale situatie): ga door met stap 0; er verandert niets.
   - **Meer projecten:** doorloop stap 0–9 per project, in zijn eigen map (`git -C <map>`), en geef in stap 10 per project een blok. Commands en skills komen alleen uit de `.claude/` van de werkmap: heeft een andere map geen `.claude/.template-version`, of een andere waarde dan die van de werkmap, meld dat (niets kopiëren).
   - Een klant-repo is één project in deze lijst; stap 0 bepaalt daarbinnen `<P>`.
0. **Klant-repo?** Lees de Quick Facts van `CLAUDE.md` in de huidige map. Staat daar `- **Repo-vorm:** Klant-repo`, volg dan `.claude/rules/klant-repo.md`:
   - Bepaal het actieve project `<P>` (argument van dit command, `.claude/actief-project`, één project in het register, of vragen) en schrijf het naar `.claude/actief-project`. Meerdere submappen of *beide* / *alle* als argument: meerdere actieve projecten, één per regel in `.claude/actief-project`; voer de stappen hieronder dan per project uit en geef de samenvatting per project (zie *Meerdere projecten tegelijk* in `.claude/rules/klant-repo.md`).
   - Staat de repo onder OneDrive (pad bevat `OneDrive` of `Finn it - Klanten - Documenten`)? Meld het bovenaan de samenvatting: Git en OneDrive op één map beschadigen de repo.
   - Draai `git pull`. Lukt dat niet (conflict, geen verbinding), meld het en ga verder met de lokale stand.
   - Laad de skill `bi-werkwijze`.
   - **Afhankelijkheden**: staat bij `<P>` in de kolom *Hangt af van* van het register een ander project `<L>`, zoek dan de datum van de laatste handoff van `<P>` (eerste `## YYYY-MM-DD`-kop in `<P>/docs/HANDOFF.md`) en toon `git log --since=<datum> --oneline -- <L>/`. Noem in de samenvatting welke commits `<L>/docs/CONTRACT.md` of een daarin genoemd object raken; die kunnen dit project beïnvloeden.
   - **Vanaf hier betekent `CLAUDE.md` het projectbestand `<P>/CLAUDE.md` en `docs/…` de map `<P>/docs/…`** (zie de tabel in `.claude/rules/klant-repo.md`). Lees in stap 1 beide: eerst de `CLAUDE.md` van de hoofdmap (klant, Area, klantdata, register), dan `<P>/CLAUDE.md`. Lees ook de klantbesluiten in `docs/DECISIONS.md` van de hoofdmap (als die bestaat): die gelden voor elk project van de klant. Voer ook project-specifieke sessiestart-checks uit die `<P>/CLAUDE.md` noemt.

   Geen klant-repo: `<P>` = `.`; deze stap doet verder niets.
1. Lees `CLAUDE.md` volledig. Lees `- **Project Type:**` uit de Quick Facts: `Coding` of `BI`; **ontbreekt het veld → `Coding`**. Waar hieronder **[Coding]** of **[BI]** staat, geldt dat alleen voor dat type. Bij meerdere projecten bepaal je het type per project.
1b. **[Coding] Ticket bepalen.** De ticket-modus (product-owner-werkwijze, zie `~/.claude/CLAUDE.md`) geldt alleen voor Coding. Een **ticket-ID** is letters-streepje-nummer (`CT-405`), hoofdletterongevoelig gezocht en daarna in hoofdletters gebruikt; `ADR`, `K`, `UTF`, `SHA`, `ISO` en `RFC` als prefix zijn geen tickets. Zoek het in deze volgorde:
   1. argument van dit command (`/start-session CT-405`);
   2. omgevingsvariabele `$TOWER_TICKET`;
   3. de sessienaam (`<ID> <titel>`, zoals `/dispatch` die zet);
   4. de branchnaam (`CT-405`, `worktree-CT-405`, `claude/…ct-405…`).

   Geen treffer: gewone modus, verder niets. Treffer en `notion-*`-tools beschikbaar:
   - Lees eerst de Notion-config zoals in stap 5 (punt 1–4) voor de taken-database, en gebruik de Notion-connector die die workspace kan lezen.
   - Zoek het ticket in die Taken-database (titel begint met het ID) en lees de properties `Autonomie`, `Status`, `Sessie`, `Branch` en uit de pagina-inhoud doel, scope, acceptatiecriteria en beslisruimte. De properties zijn leidend; een statusregel in de inhoud kan verouderd zijn.
   - Noemt "Repo en startpunt" een andere repo dan de projecten in deze sessie? Meld dat bovenaan de samenvatting en werk niet aan het ticket tot de juiste map in de sessie zit.
   - Staat `Status` op **Refinement**, dan haalt het ticket de DoR niet: zet niets, behandel het als autonomie C (wachten) en noem bovenaan de samenvatting wat er ontbreekt (`/refine`).
   - Staat `Status` op Ready of To do **en** is `Sessie` leeg: zet `Status` op **Agent bezig** en vul `Sessie` met `<sessienaam, anders 'desktop'> · <ID> <titel> · <datum>`. Is `Sessie` al gevuld, dan heeft `/dispatch` het ticket gestart: niets overschrijven.

   Geen `notion-*`-tools (achtergrondsessie): gebruik de ticketinhoud uit de startprompt en sla de Notion-stap over zonder foutmelding.
2. Bepaal wie er aan het werk is (identiek aan de `notion.md`-aanpak: globaal als standaard, project overschrijft):
   a. Lees `~/.claude/developer` als die bestaat — dit is de standaard developer-identiteit voor deze machine (formaat: `naam:` / `email:` / `notion_id:`; één kale regel = alleen naam). Bestaat in het huidige project óók `.claude/developer`? → lees dat ook; project-waarden overschrijven de globale **per veld**. Gebruik de resulterende `naam` — geen vraag nodig. `KORTE_NAAM` = eerste woord van `naam`.
   b. Bestaat geen van beide en staan er meerdere mensen in `## Key People` / `Kernpersonen` van `CLAUDE.md`? Vraag wie er nu werkt. (Tip: draai `/setup-machine` of maak `~/.claude/developer` aan om deze vraag voortaan te skippen.)
   c. Lees `docs/TODO.md` (één bestand met secties `## Gedeeld` + `## <naam>` per persoon). Toon bij de samenvatting zowel de gedeelde als de eigen sectie van de actieve developer.
3. Lees `docs/HANDOFF.md` volledig
4. Als `CLAUDE.md` een `Notion Coding Project` URL bevat: fetch die pagina via `notion-fetch` en lees het **Sessielogboek** (laatste entry) en de **Tech Stack** sectie. Dit geeft aanvullende context bovenop HANDOFF.md.
5. Als `CLAUDE.md` een `Notion Coding Project` URL bevat: **Notion Taken synchroniseren**
   **Notion-config lezen:**
   1. Controleer of `~/.claude/notion.md` bestaat → nee: sla stap 5 volledig over
   2. Lees `~/.claude/notion.md`; bestaat `.claude/notion.md` ook in het huidige project? → lees dat ook; project-level waarden overschrijven globale waarden per database-sleutel
   3. Lees het `Notion Workspace:` veld uit `CLAUDE.md` (onder Quick Facts) → dit is de actieve workspace-naam
      → Geen `Notion Workspace:` veld aanwezig: sla stap 5 over
   4. Zoek onder `## Workspace: <naam>` het `tasks:` veld op → gebruik die collection ID als taken-database
   **[Coding] Open tickets:**
   - Haal de tickets van dit project op uit de taken-database: `Project` bevat dit project — match op het **page-ID** (de 32 hex-tekens aan het eind van de `Notion Coding Project`-URL), niet op de volledige URL: de relatiekolom gebruikt een andere URL-vorm dan `CLAUDE.md`; `Status` niet Done en niet Won't do (`notion-query-data-sources`, of `notion-search` op de data source met filter op het project als query niet beschikbaar is).
   - Groepeer ze per status (Agent bezig, Wacht op mij, Review, Ready, Refinement, To do, In progress) voor de samenvatting. `docs/TODO.md` wordt niet gesynchroniseerd: tickets zijn de bron.

   **[BI] Taken synchroniseren** (ongewijzigd):
   - Zoek taken van dit project via `notion-search`
   - Voor elke taak met Status "Done" die nog als open item in `docs/TODO.md` staat (in welke sectie dan ook): verplaats naar `## Done (recent)` met `(YYYY-MM-DD, naam)`.
   - Vermeld open Notion-taken die nog niet in `docs/TODO.md` staan in de samenvatting (zodat de developer ze kan oppakken)
6. **Template versiecheck** (alleen als `.claude/.template-version` en `.claude/.template-source` bestaan):
   - Lees `.claude/.template-version` (geïnstalleerde versie)
   - Lees `.claude/.template-source` (pad naar template-repo)
   - Lees `<template-pad>/VERSION`, waarbij `<template-pad>` de inhoud is van `.template-source` (huidige template-versie)
   - Als de versies verschillen: voeg toe aan de samenvatting: `⚠️ Template is bijgewerkt (geïnstalleerd: X, actueel: Y) — run /sync-template vanuit de template-repo`
   - Als de versies gelijk zijn of de bestanden niet bestaan: geen melding
6b. **Check `docs/DOC-SIGNALS.md`** (als die bestaat). Tel het aantal entries: regels die beginnen met `## `, **na** de eerste `---` en buiten codeblokken (zo telt de voorbeeldkop in de header niet mee). Als > 0: noteer "**N onverwerkte doc-signals — overweeg `/dag-afsluiting` aan einde werkdag**" voor in de samenvatting (stap 10). Als 0 of file bestaat niet: geen vermelding. **Niet zelf verwerken.**
7. Run `git status` — check of er uncommitted changes zijn. In een klant-repo: noem wijzigingen buiten `<P>/` apart (ander project).
8. Run `git log -3 --oneline` — laatste 3 commits (klant-repo: `git log -3 --oneline -- <P>/`)
9. Run het build command uit `CLAUDE.md` — evidence-based build status, geen aanname. Welk commando: de regel *Build* of *Test* in `## Build & Run` van `CLAUDE.md`; staat daar een tabel met meerdere commando's, neem de test-regel (anders de build-regel). Geen van beide of "geen build": meld `Build: n.v.t.` in plaats van te gokken.
10. Geef een bondige samenvatting (max 10 regels per project) met:
   - Meerdere projecten: één blok per project, met map en type in de kop; mappen zonder `CLAUDE.md` en afwijkende template-versies apart
   - Klant-repo: klant en actief project `<P>`, en of `git pull` nieuwe commits opleverde
   - Actieve developer (indien meerdere developers in project)
   - Huidige project status
   - Laatste commit
   - Build status (green/red)
   - Uncommitted changes (indien aanwezig)
   - **[Coding] met ticket:** het ticket (ID, doel, acceptatiecriteria, autonomie) in plaats van de TODO-items
   - **[Coding] zonder ticket:** top 1-3 items uit TODO Next Up
   - **[Coding]:** open tickets per status (uit stap 5)
   - **[BI]:** top 1-3 items uit TODO Next Up en eventuele open Notion-taken die nog niet in TODO staan
   - **Onverwerkte doc-signals** (als > 0, uit stap 6b)
   - Voorstel voor deze sessie

BELANGRIJK:
- Als er uncommitted changes zijn: vraag of die gecommit of gediscarded moeten worden. Uitzondering: ticket met autonomie A of B en de wijzigingen staan op de branch van dat ticket — dan is het lopend werk; noem ze en ga door
- Als Superpowers actief is (zie CLAUDE.md): laat skills activeren voor features en bugs — ga niet zelf direct implementeren
- Wanneer je doorgaat, hangt af van het ticket:

  | Situatie | Na de samenvatting |
  |---|---|
  | Geen ticket, ticket met autonomie **C**, of een BI-project | Begin NOG NIET met code wijzigen — wacht op mijn bevestiging |
  | Ticket met autonomie **A** | Werk direct aan het ticket; vragen bundel je, aannames leg je vast |
  | Ticket met autonomie **B** | Maak het plan en stop één keer met het plan als overdracht |

  Bij meerdere projecten bepaalt het ticket het gedrag (het hoort bij één project); andere mappen, ook BI-mappen, houden dat niet tegen. Zonder ticket: wachten.
