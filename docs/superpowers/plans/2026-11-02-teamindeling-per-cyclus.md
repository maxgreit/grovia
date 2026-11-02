# Teamindeling per cyclus Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** De teamindeling deelt per cyclus (C1, C2, C3) alleen de kinderen in die die cyclus of een seizoenkaart hebben, met een handmatige groep per cyclus.

**Architecture:** De cycli van een kind komen uit de orderregels van stap 6, gekoppeld via `order_ids`. `bouwSegmenten` blijft de segmenten maken; per segment wordt per cyclus over de groepen verdeeld. De segmenttabbladen krijgen per cyclus een groepskolommenpaar, en elk werkboek krijgt drie overzichtstabbladen "Teamindeling cyclus N".

**Tech Stack:** Google Apps Script (V8), tests met `node --test tests/gs/*.test.js`.

**Spec:** `docs/superpowers/specs/2026-11-02-teamindeling-per-cyclus-design.md`

## Global Constraints

- Cycluscodes: `'C1'`, `'C2'`, `'C3'`; `bepaalInschrijvingType()` geeft `'SEIZOENKAART'` → telt als alle drie.
- Reden voor een kind zonder cyclus: exact `'cyclus onbekend'`.
- Overzichtstabbladen heten exact `'Teamindeling cyclus 1'`, `'Teamindeling cyclus 2'`, `'Teamindeling cyclus 3'`.
- Nieuwe kolommen: `cycli` (tekst, bijv. `'C1,C2'`), `voorgestelde_groep_c1`, `definitieve_groep_c1`, idem `_c2`, `_c3`. Ze vervangen `voorgestelde_groep` en `definitieve_groep`.
- Koppelen van cycli gebeurt op order-ID, nooit op naam.
- Pure logica zonder SpreadsheetApp/UrlFetchApp, zodat node hem kan testen (patroon van het project).

## Review Focus

- Stap 6 mislukt (`regels` leeg door een fout): de teamwerkboeken mogen niet bijgewerkt worden; iedereen naar "Zonder indeling" zou de handmatige indeling wissen → test in Task 6 (`moetTeamindelingOverslaan`).
- Order-ID's als tekst in de rij en als tekst in de regels, maar een rij met een corrupte `order_ids`-cel (`'935.9359351147'`): moet gewoon geen match geven, geen fout → test in Task 1.
- Een segment waar in een cyclus 0 kinderen zitten: geen groepen, geen lege blokken in het overzicht → test in Task 3 en Task 5.
- Oud tabblad met `definitieve_groep` voor een kind dat nu alleen C2 heeft: de waarde komt alleen in `definitieve_groep_c2` → test in Task 4.
- Een kind met C1 én seizoenkaart: cycli zonder dubbelingen, in vaste volgorde `C1,C2,C3` → test in Task 1.

---

### Task 1: Cycli per kind bepalen

**Files:**
- Modify: `google-apps-script/deelnemers/Teams.gs` (nieuwe functies + exports)
- Test: `tests/gs/teams.test.js` (requiret ook `bepaalInschrijvingType` uit `Financieel.gs` en zet hem op `global`, zoals `minimove.test.js` met `bepaalSeizoen` doet)

**Interfaces:**
- Produces: `bepaalCycli(orderIds: string[], regels: Object[], fases: Object) → string[]` (subset van `['C1','C2','C3']`, gesorteerd); `voegCycliToe(deelnemers: Object[], regels: Object[], fases: Object) → Object[]` (kopieën met `cycli: string[]`).

- [ ] **Step 1: Failing tests** — `bepaalCycli`:
  - regels `[{order_id:'1100', inschrijving:'cyclus-1'}, {order_id:'1600', inschrijving:'cyclus-2'}]`, orderIds `['1100','1600']` → `['C1','C2']`
  - seizoenkaartregel (`'seizoenkaart-zonder-tenue'` → fases `SZT`) → `['C1','C2','C3']`
  - C1 + seizoenkaart → `['C1','C2','C3']` (geen dubbelingen)
  - regel van een ander order-ID telt niet mee; orderIds `['935.9359351147']` → `[]`
  - onbekende inschrijving → `[]`
  - `voegCycliToe` muteert de invoer niet en zet `cycli` op elke kopie.
- [ ] **Step 2:** `node --test tests/gs/teams.test.js` → FAIL (`bepaalCycli is not a function`).
- [ ] **Step 3:** Implementeren. `voegCycliToe` bouwt één keer een index `order_id → regels[]`.
- [ ] **Step 4:** Tests → PASS.
- [ ] **Step 5:** Commit `feat(teams): cycli per kind uit de orderregels`.

### Task 2: Kind zonder cyclus naar "Zonder indeling"

**Files:** Modify `Teams.gs` (`bouwSegmenten`, `_teamRij`); Test `tests/gs/teams.test.js`.

**Interfaces:**
- Consumes: `deelnemer.cycli` uit Task 1.
- Produces: segmentrijen met `cycli: string[]`; `_teamRij` zet ook `cycli`.

- [ ] **Step 1:** De testhelper `deelnemer()` krijgt standaard `cycli: ['C1','C2','C3']`, zodat bestaande tests hun betekenis houden. Nieuwe tests:
  - `cycli: []` met volledige score en geboortedatum → in `zonderIndeling` met `reden === 'cyclus onbekend'`, niet in een segment
  - een kind met `cycli: ['C2']` komt in zijn segment met `cycli` `['C2']`
  - een kind zonder score én zonder cyclus houdt de reden `'nog geen score bekend'` (score gaat vóór: die reden is de echte blokkade)
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Cycluscheck in `bouwSegmenten` ná de scorecheck en vóór de leeftijdscheck.
- [ ] **Step 4:** Alle tests in `tests/gs/` → PASS.
- [ ] **Step 5:** Commit `feat(teams): kind zonder cyclus naar Zonder indeling`.

### Task 3: Groepen per cyclus

**Files:** Modify `Teams.gs`; Test `tests/gs/teams.test.js`.

**Interfaces:**
- Consumes: `rangschik()`, `deelInGroepen()` (bestaand).
- Produces: `deelInGroepenPerCyclus(gerangschikt: Object[], groepsnamen: string[], aantalGroepen) → Object[]`: elke rij krijgt `voorgestelde_groep_c1/_c2/_c3` (leeg als het kind die cyclus niet heeft); ranking blijft die van het hele segment.

- [ ] **Step 1: Failing tests:**
  - 4 kinderen met C1, twee daarvan ook C2, groepsnamen `['C3','C2']`: in C1 de twee sterkste `'C3'`, de twee zwakste `'C2'`; in C2 de sterkste van de twee `'C3'`, de ander `'C2'`; `voorgestelde_groep_c3` overal `''`
  - geen enkel kind in C3 → geen fout, alle `_c3` leeg
- [ ] **Step 2:** FAIL. **Step 3:** Per cyclus de rijen filteren, `deelInGroepen` aanroepen, resultaat terugzetten op `naam_slug`. **Step 4:** PASS.
- [ ] **Step 5:** Commit `feat(teams): groepsindeling per cyclus`.

### Task 4: Handmatige groep per cyclus en overgang van de oude vorm

**Files:** Modify `Teams.gs` (`behoudDefinitieveGroep`); Test `tests/gs/teams.test.js`.

**Interfaces:**
- Produces: `behoudDefinitieveGroep(bestaandeRijen, nieuweRijen) → Object[]` zet `definitieve_groep_c1/_c2/_c3`. Een bestaande rij in oude vorm (heeft `definitieve_groep`, geen `_cN`) geldt voor elke cyclus van het kind. Een waarde voor een cyclus die het kind niet heeft vervalt.

- [ ] **Step 1: Failing tests:**
  - nieuwe vorm: bestaand `{naam_slug:'a', definitieve_groep_c2:'C3'}`, nieuw kind `a` met `cycli ['C1','C2']` → `_c2 === 'C3'`, `_c1 === ''`
  - oude vorm: bestaand `{naam_slug:'a', definitieve_groep:'C1'}`, nieuw `cycli ['C2']` → `_c2 === 'C1'`, `_c1 === ''`, `_c3 === ''`
  - waarde voor een vervallen cyclus: bestaand `_c1: 'C3'`, nieuw `cycli ['C2']` → `_c1 === ''`
  - bestaande test(s) van `behoudDefinitieveGroep` omzetten naar de `_cN`-velden.
- [ ] **Step 2:** FAIL. **Step 3:** Implementeren. **Step 4:** PASS.
- [ ] **Step 5:** Commit `feat(teams): handmatige groep per cyclus`.

### Task 5: Overzicht per cyclus

**Files:** Modify `Teams.gs`; Test `tests/gs/teams.test.js`.

**Interfaces:**
- Consumes: `bouwGroepsoverzicht(blokken)` (bestaand, ongewijzigd).
- Produces: `bouwGroepsoverzichtVoorCyclus(blokken, cyclus: 'C1'|'C2'|'C3') → Array[]`: filtert per blok op kinderen met die cyclus en geeft `bouwGroepsoverzicht` rijen met `voorgestelde_groep`/`definitieve_groep` uit de `_cN`-velden. `TABBLADEN_OVERZICHT_PER_CYCLUS = {C1:'Teamindeling cyclus 1', C2:'Teamindeling cyclus 2', C3:'Teamindeling cyclus 3'}`.

- [ ] **Step 1: Failing tests:** kind met alleen C1 staat in het C1-overzicht en niet in het C2-overzicht; `definitieve_groep_c2` wint van `voorgestelde_groep_c2` in het C2-overzicht; blok zonder kinderen in die cyclus levert geen titel op.
- [ ] **Step 2–4:** FAIL → implementeren → PASS.
- [ ] **Step 5:** Commit `feat(teams): overzichtstabblad per cyclus`.

### Task 6: Wegschrijven en de dagelijkse run

**Files:** Modify `Teams.gs` (`TEAM_KOLOMMEN`, `_schrijfWerkboek`, `_schrijfTabblad`, `_leesTabblad`), `Dagelijks.gs` (stap 6/7/8); Test `tests/gs/teams.test.js`.

**Interfaces:**
- Consumes: alles uit Task 1–5.
- Produces: `OUDE_TEAM_KOLOMMEN` (de huidige lijst, letterlijk bewaard); `TEAM_KOLOMMEN` met `cycli` en de zes groepskolommen op de plek van `voorgestelde_groep`/`definitieve_groep`; `moetTeamindelingOverslaan(regelsOpgehaald: boolean) → boolean`; `startdatumOrderregels(financieelStart: string, teamStart: string) → string` (de vroegste).

- [ ] **Step 1: Failing tests:** `startdatumOrderregels('2026-06-01','2026-05-01') === '2026-05-01'`; `moetTeamindelingOverslaan(false) === true`; `TEAM_KOLOMMEN` bevat `cycli` en de zes groepskolommen en niet meer `definitieve_groep`.
- [ ] **Step 2–4:** FAIL → implementeren → PASS.
  - `_leesTabblad`: kopregel gelijk aan `OUDE_TEAM_KOLOMMEN` → lees in oude vorm (rijen houden `definitieve_groep`), anders `controleerKopregel` tegen `TEAM_KOLOMMEN` zoals nu. `_schrijfTabblad` schrijft altijd de nieuwe kopregel.
  - `cycli` wegschrijven als `'C1,C2'`; staat in de platte-tekstkolommen van dit tabblad.
  - `_schrijfWerkboek`: per segment `deelInGroepenPerCyclus`, daarna per cyclus `_schrijfOverzicht` naar het eigen tabblad (parameter voor de tabbladnaam toevoegen). Het oude tabblad "Teamindeling" niet meer aanraken.
  - `Dagelijks.gs` stap 6: ophalen vanaf `startdatumOrderregels(seizoenStartdatum(seizoen), '20' + bepaalTeamSeizoen(vandaag).slice(0,2) + '-05-01')`; een vlag `regelsOpgehaald` alleen `true` na geslaagd ophalen. Stap 7 krijgt alleen regels met `datum >= seizoenStartdatum(seizoen)`. Stap 8: `voegCycliToe(rijen, regels, config.mapping.fases)` vóór `bouwSegmenten`; bij `moetTeamindelingOverslaan(regelsOpgehaald)` scores wel ophalen, werkboeken niet schrijven, runlogregel `'Stap 8: teamindeling overgeslagen, orderregels ontbreken (stap 6 mislukt).'`.
- [ ] **Step 5:** Volledige suite `node --test tests/gs/*.test.js` → alle tests PASS.
- [ ] **Step 6:** ADR-022 in `docs/DECISIONS.md`, doc-signal voor ARCHITECTURE.md, TODO-item "Teamindeling per cyclus" vervangen door de live-stappen voor Max. Commit `feat(teams): teamindeling per cyclus wegschrijven (ADR-022)`.

**Handmatige controle na plakken (Max):** "Alles nu verversen" draaien; runlog toont per vereniging drie overzichtsregels; een kind met alleen C1 staat alleen in "Teamindeling cyclus 1"; handmatige groepen uit het oude tabblad staan in de `_cN`-kolommen.
