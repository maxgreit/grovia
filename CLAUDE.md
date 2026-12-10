# Grovia Automations — CLAUDE.md

## Quick Facts

- **Project:** Grovia Automations
- **Klant:** Grovia (voetbalschool)
- **Project Type:** Coding
- **Status:** MVP in progress
- **GitHub:** `git@GreitMax:maxgreit/grovia.git` (SSH-alias: GreitMax)
- **Notion Coding Project:** https://app.notion.com/p/729693b72ec6832586a801e0e7aae74c
- **Notion Project (Automatisering):** https://app.notion.com/p/331b8e171c1380a18f8afd2a6ba3132c
- **Notion Workspace:** greit
- **Notion-connector:** finnit (de Greit-databases met de GRO-tickets staan in de finnit-workspace; config in `.claude/notion.md`). De Aard'g-connector heeft alleen een oudere kopie.
- **Build:** `func start` (Azure Functions)
- **Run:** `func start`

## Key People

- **Max Rood:** Developer

## Beschrijving

Automatiseringen voor Grovia, een voetbalschool die voetbaltrainingen aanbiedt. Het project omvat drie pijlers:

1. **E-mailautomatisering** — via FunnelKit Automations in combinatie met zelfgeschreven PHP-plugins voor WordPress (MVP in progress)
2. **Assessment aanmeldingen** — Azure Functions voor het aanmelden bij Ixly Assessments (nog uit te denken)
3. **Data warehouse** — mogelijk later: WooCommerce-data via de WCAPI inladen in Azure SQL Database met PowerBI-visualisaties

## Tech Stack

| Onderdeel | Technologie |
|---|---|
| Frontend | Geen (nog niet) |
| Backend | PHP (WordPress plugins), Azure Functions |
| Database | Azure SQL Database (mogelijk later) |
| Hosting | WordPress (bestaand), Azure |
| Automatisering | FunnelKit Automations |
| Externe services | Ixly Assessments API, WooCommerce API (WCAPI), PowerBI |

## Voertaal

- **Code:** Nederlands
- **Docs / commits / UI:** Nederlands

## Kritieke Regels

- **NOOIT secrets, API-sleutels, wachtwoorden of tokens in code opslaan.** Gebruik altijd omgevingsvariabelen of een secrets manager. Als ik dit zie of dreig te doen, moet ik Max hier actief op wijzen en corrigeren.
- Gebruik `.env`-bestanden lokaal en zorg dat deze nooit gecommit worden (`.gitignore`).

## Superpowers

Dit project gebruikt de **Superpowers plugin**. Gebruik sessie-instructies en geheugen via de Superpowers-workflow.

## Sessie starten

Gebruik `/start-session` om elke nieuwe sessie te starten. Dit laadt de relevante context en bevestigt begrip van de huidige staat.

## Documentatie

| Bestand | Inhoud |
|---|---|
| `docs/HANDOFF.md` | Overdracht tussen sessies — wat werkt, wat open staat |
| `docs/TODO.md` | Actielijst — Next Up, Later, Ideeën |
| `docs/DECISIONS.md` | Architectuurbeslissingen (ADR's) |
| `docs/ARCHITECTURE.md` | Technische opzet en componentenoverzicht |
| `docs/CONVENTIONS.md` | Naamgeving, stijl, patronen |
| `docs/GLOSSARY.md` | Projectspecifieke termen en afkortingen |
