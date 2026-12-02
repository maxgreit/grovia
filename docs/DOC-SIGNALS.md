# Doc-drift signals — buffer voor /dag-afsluiting

Append-only door `/handoff`. Geleegd door `/dag-afsluiting` in dezelfde commit als de doc-updates.

---

## 2026-10-15 — ARCHITECTURE.md: WhatsApp-route in FunnelKit
- De WhatsApp-uitnodiging loopt via FunnelKit-automation "Groepsapp Uitnodiging" (#6): trigger-tags `WA_<school>_<type>` → tak per tag → `WAGroep_`-check → HTTP-request → `WAGroep_`-tag → WA-tag verwijderen. ARCHITECTURE noemt alleen het endpoint. Neem de checklist "nieuwe academie = trigger-tags + tak per type + WAGroep-tags" op (zie aanvulling ADR-017).

## 2026-11-01 — GLOSSARY.md: seizoensgrenzen na ADR-021
- De tabel "drie seizoensgrenzen" klopt niet meer: Deelnemers (`bepaalInschrijfSeizoen()`) kantelt nu op 1 mei; 1 augustus (`bepaalSeizoen()`) geldt alleen nog voor MiniMove.gs en de seizoenkeuze van stap 6. De valkuil-alinea over `Teams.gs` vervalt grotendeels. Zie ADR-021.

## 2026-11-01 — ARCHITECTURE.md: één rij per kind per seizoen
- Leg vast dat Deelnemers één rij per kind per seizoen houdt, met alle cycli in `order_ids`, en dat het seizoen op 1 mei kantelt (ADR-021). De zin over `bepaalSeizoen()`'s 1 augustus bij Financieel (regel ~222) mag blijven, maar noem dat die functie niet meer voor Deelnemers geldt.

## 2026-11-02 — ARCHITECTURE.md: teamwerkboek per cyclus
- Het teamwerkboek per vereniging heeft nu vier segmenttabbladen met `cycli` en per cyclus `voorgestelde_groep_cN`/`definitieve_groep_cN`, drie overzichtstabbladen "Teamindeling cyclus N" en "Zonder indeling" (nieuwe reden `cyclus onbekend`). Stap 6 haalt orderregels vanaf 1 mei op en stap 8 gebruikt ze voor de cycli. Zie ADR-022.

## 2026-12-01 — GRO-101 — README.md

**Wat:** Testomgeving `https://test.grovia.nl` (Vimexx, DirectAdmin-subdomein `public_html/test`, Softaculous-staging van grovia.nl, eigen database `u67791p64528_931`). Afgeschermd met een mapwachtwoord (gebruiker `grovia`, wachtwoord bij Max); het IP van Max en de Mollie-webhookpaden (`/wp-json/mollie/`, `/wc-api/`) mogen zonder wachtwoord. In `wp-config.php` van de kopie: `DISABLE_WP_CRON` en `WP_ENVIRONMENT_TYPE=staging`.
**Code:** geen (alleen hostinginstellingen)
**Commit:** n.v.t.
**Voorgestelde plek:** README, sectie omgevingen/URL's: hoe je op de testomgeving komt en wat er anders is dan live.

## 2026-12-01 — GRO-101 — ARCHITECTURE.md

**Wat:** Op de testomgeving staan uit: FunnelKit Automations (+ Pro) en de plugin Grovia Automations (dus geen tags, Ixly, WhatsApp of Azure-aanroepen), WP Mail SMTP op "Niet verzenden", Mollie in testmodus (Test API). WooCommerce-webhooks: geen. Een testbestelling (#1799 op test) liep van iDEAL-testbetaling tot "In behandeling" zonder mail of koppelingen. Let op: de Mollie-webhook is `/wp-json/mollie/v1/webhook`; een mapwachtwoord blokkeert die, vandaar de uitzondering.
**Code:** geen
**Commit:** n.v.t.
**Voorgestelde plek:** ARCHITECTURE, onder hosting/omgevingen; ook noemen dat de Mollie-account op naam van Web-Logic Webdesign staat (begunstigde op de betaalpagina).

## 2026-12-01 — GRO-103 — ARCHITECTURE.md

**Wat:** Live draait nu WordPress 7.1.5, WooCommerce 11.0.1 en PHP 8.3 (CloudLinux PHP-selector, geldt voor het hele Vimexx-account: ook test.grovia.nl, slimmeriken.nl en kolpingacademie.nl). De tijdzone in WordPress is Europe/Amsterdam (was UTC+0); `get_date_created()->date()` en de datums in Woo.gs volgen daardoor de Nederlandse tijd. De PHP-opties per versie staan los van elkaar: bij een nieuwe PHP-versie eerst `memory_limit` 2048M, `post_max_size` 2048M, `upload_max_filesize` 16M, `max_execution_time` 120 en opcache 512 zetten, anders loopt Elementor vast op 128M. JetElements en JetTabs blijven op een oude versie zolang de Crocoblock-licentie niet levert.
**Code:** geen (hosting en WordPress-instellingen)
**Commit:** n.v.t.
**Voorgestelde plek:** ARCHITECTURE, onder hosting; de tijdzone ook bij de beschrijving van de orderdatums.

## 2026-12-01 — GRO-116 — ARCHITECTURE.md

**Wat:** Nieuw onderdeel "Beheerapp" (ADR-024): map `beheerapp/` met FastAPI (`/api/health`, `/api/leeft`, `/api/ik`, `/api/intern/*`) en een React-build in één container op Azure Container Apps, Azure SQL Basic via een user-assigned managed identity, Alembic-migraties bij het starten, uitrol via `.github/workflows/beheerapp.yml` (alleen als de repo-variabele `BEHEERAPP_UITROL` 'aan' is). Rollen in de tabel `gebruiker`; de login-header telt pas als `GROVIA_LOGIN_ACTIEF` aan staat (GRO-118). De Functions-workflow negeert `beheerapp/**`.
**Code:** `beheerapp/`, `.github/workflows/beheerapp.yml`
**Commit:** branch `GRO-116`
**Voorgestelde plek:** ARCHITECTURE, nieuw onderdeel 8 "Beheerapp" en de lege sectie Infrastructuur (resourcegroep `grovia-beheer`, kosten); de tabel Externe koppelingen (Azure SQL is nu de database van de beheerapp, niet meer alleen "data warehouse").

## 2026-12-02 — GRO-126 — ARCHITECTURE.md

**Wat:** Ixly-data wordt gespiegeld naar de beheerapp. Tabellen `ixly_kandidaat`, `ixly_taak`, `ixly_score` (migratie 0002); interne endpoints `/api/intern/ixly/{aanmelding,status,scores,scores-import}`, idempotent. De Functions ixly-aanmelding, ixly-status en ixly-scores sturen best effort een kopie via `grovia_shared/beheerapp.py` (app settings `BEHEERAPP_URL`, `BEHEERAPP_SLEUTEL`; leeg = uit). Historie via `beheerapp/scripts/importeer_ixly_scores.py` uit een CSV-export. De Sheet blijft bron.
**Code:** `beheerapp/backend/app/ixly.py`, `grovia_shared/beheerapp.py`, `ixly-*/__init__.py`, `.github/workflows/deploy.yml`
**Commit:** branch `GRO-126`
**Voorgestelde plek:** ARCHITECTURE, onderdeel "Beheerapp" (datastroom Functions → beheerapp) en bij de drie Ixly-functions een regel over de kopie.

## 2026-12-02 — GRO-127 — voorstel-abonnementen (realisatie.html, index.html)

**Wat:** Max besloot op 2 december dat abonnementen **per kalendermaand** factureren, niet per 4 weken. De realisatiepagina noemt nog "periode 4 weken per seizoen", "Financieel per periode van 4 weken" en "Bedrag per 4 weken"; het ontwerp van de domeintabellen gaat uit van maanden.
**Code:** `docs/superpowers/specs/2026-12-02-domeintabellen-design.md`
**Commit:** branch `GRO-128`
**Voorgestelde plek:** realisatie.html §2 (periode), §3 (Financieel) en §8 (open punten); eventueel een ADR bij de implementatie van GRO-127.

## 2026-12-02 — GRO-130 — ARCHITECTURE.md

**Wat:** Projectpagina in de beheerapp: tabellen `project`, `project_onderdeel`, `meerwerk`, `urenregel`, `factuur` (migratie 0005); scherm "Project" voor iedereen met een rol; `GROVIA_PROJECTBEHEER` voor boeken en registreren; Grovia accordeert meerwerk en de uren daarop; `POST /api/intern/uren` voor de agent. Afspraak € 70 per uur met maximum per project, € 750 per maand.
**Code:** `beheerapp/backend/app/project.py`, `beheerapp/frontend/src/ProjectScherm.tsx`
**Commit:** branch `GRO-130`
**Voorgestelde plek:** ARCHITECTURE, onderdeel "Beheerapp" (schermen en rechten); ADR-023 (afspraak met Grovia) kan naar de projectpagina verwijzen.
