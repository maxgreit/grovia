# Doc-drift signals — buffer voor /dag-afsluiting

Append-only door `/handoff`. Geleegd door `/dag-afsluiting` in dezelfde commit als de doc-updates.

---

## 2026-12-02 — GRO-130 — ARCHITECTURE.md

**Wat:** Projectpagina: `project.zichtbaar` (migratie 0006); verborgen project 3 "Overgang Sheet naar Beheer App" alleen voor projectbeheer en buiten de totalen; urenregels verplaatsen naar een ander project of naar meerwerk; uren op voorgesteld meerwerk staan ter akkoord. Interne aanroepen `GET/PUT /api/intern/uren`, `POST /api/intern/meerwerk`.
**Code:** `beheerapp/backend/app/project.py`, `migraties/versions/0006_project_zichtbaar.py`
**Commit:** `9fa436b`, `960cda0`
**Voorgestelde plek:** ARCHITECTURE, onderdeel 8 Beheerapp (schermen en interne API); verwijs naar ADR-026.

## 2026-12-02 — GRO-130 — GLOSSARY.md

**Wat:** Nieuwe term "Verborgen project": werk voor een later project, alleen zichtbaar voor projectbeheer en buiten de totalen (nu project 3 "Overgang Sheet naar Beheer App").
**Code:** `beheerapp/backend/app/beheer.py`
**Commit:** `9fa436b`
**Voorgestelde plek:** GLOSSARY, bij Meerwerk en Projectbeheer.

## 2026-12-02 — sessie 2026-12-02 — CONVENTIONS.md

**Wat:** Een downgrade die een kolom met `server_default` verwijdert, moet op SQL Server eerst de default-constraint laten vallen (`op.drop_column(..., mssql_drop_default=True)`); SQLite via `batch_alter_table`. Migratie 0006 faalde hierop in CI omdat hij niet vooraf tegen Azure SQL Edge was getest.
**Code:** `beheerapp/backend/migraties/versions/0006_project_zichtbaar.py`
**Commit:** `960cda0`
**Voorgestelde plek:** CONVENTIONS, blok Beheerapp, bij "Elke migratie test-first … ook tegen SQL Server".

## 2026-12-02 — sessie 2026-12-02 — README.md

**Wat:** De Functions-workflow (`deploy.yml`) negeert nu ook `docs/**` en `**/*.md`; een push met alleen documentatie rolt de Functions niet meer uit.
**Code:** `.github/workflows/deploy.yml`
**Commit:** afsluitbranch `afsluiting-2026-12-02`
**Voorgestelde plek:** README, sectie Deploy.

## 2026-12-07 — GRO-107 — ARCHITECTURE.md

**Wat:** Nieuwe WordPress-plugin `grovia-abonnementen` (maandbedrag per training via `wcs_renewal_order_created`, start-up fee als sign-up fee, lesdata in optie `grovia_abo_lessen`); zes abonnementsproducten op test (#1806–#1811); Subscriptions-instellingen First billing = next billing date, manual en early renewal uit.
**Code:** `plugins/grovia-abonnementen/`, `tests/php/test_abonnementen_rooster.php`
**Commit:** branch `GRO-107`
**Voorgestelde plek:** ARCHITECTURE, componentenoverzicht (WordPress-plugins) en de infrastructuurregel van test.grovia.nl; verwijs naar ADR-027.

## 2026-12-07 — GRO-108 — ARCHITECTURE.md

**Wat:** Kind per abonnement op de productpagina, per regel een eigen abonnement (`woocommerce_subscriptions_recurring_cart_key`), abonnementen apart afrekenen; nieuwe filter `grovia_checkout_vraagt_kind` in het child-theme; `functions.php` en de plugin moeten samen live.
**Code:** `plugins/grovia-abonnementen/kind.php`, `plugins/grovia-abonnementen/grovia-abonnementen.php`, `plugins/hello-elementor-child/functions.php`
**Commit:** branch `GRO-108`
**Voorgestelde plek:** ARCHITECTURE, WordPress-plugins en child-theme; verwijs naar ADR-028.

## 2026-12-07 — GRO-109 — ARCHITECTURE.md

**Wat:** Kindprofielen in user meta `grovia_kinderen` (uuid per kind, `_grovia_kind_id` op order- en abonnementsregel), pagina "Kinderen" in Mijn account (`/my-account/kinderen/`), kind kiezen op de productpagina; plugin-assets `assets/grovia-abonnementen.css`.
**Code:** `plugins/grovia-abonnementen/profielen.php`, `plugins/grovia-abonnementen/account.php`
**Commit:** branch `GRO-109`
**Voorgestelde plek:** ARCHITECTURE, WordPress-plugins en datamodel (kind in WordPress tegenover tabel `kind` in de beheerapp); verwijs naar ADR-029.

## 2026-12-07 — GRO-109 — GLOSSARY.md

**Wat:** Nieuwe term "Kindprofiel": vast profiel per kind bij het account van de ouder (naam, geboortedatum, vereniging, team), met een vaste id.
**Code:** `plugins/grovia-abonnementen/profielen.php`
**Commit:** branch `GRO-109`
**Voorgestelde plek:** GLOSSARY.

## 2026-12-07 — GRO-111 — ARCHITECTURE.md

**Wat:** Mijn account: overzicht vervangt `myaccount/dashboard.php` (plugin-template), kindpagina `/my-account/kinderen/?kind=<id>`, prijs per training via filters van Subscriptions (`woocommerce_subscriptions_product_price_string`, `woocommerce_cart_subscription_string_details` + `woocommerce_subscription_price_string`, `woocommerce_get_formatted_subscription_total`), opmaak van Mijn account via plugin-CSS (alleen `body.woocommerce-account`).
**Code:** `plugins/grovia-abonnementen/overzicht.php`, `mijnaccount.php`, `templates/dashboard.php`, `assets/grovia-abonnementen.css`
**Commit:** branch `GRO-111`
**Voorgestelde plek:** ARCHITECTURE, WordPress-plugins (Mijn account); verwijs naar ADR-029 en de README van de plugin.


## 2026-12-07 — GRO-133 — ARCHITECTURE.md

**Wat:** Abonnementspagina per academie: eigen sjabloon voor abonnementsproducten (`template_include`), keeperproduct stuurt door naar de spelerpagina met `?soort=keeper`, één bestelformulier waarin de browser het product en plan wisselt; jaarprijs (40 trainingen) alleen getoond.
**Code:** `plugins/grovia-abonnementen/pagina.php`, `academiepagina.php`, `templates/abonnement.php`, `assets/grovia-abonnementen.css`
**Commit:** branch `GRO-133`
**Voorgestelde plek:** ARCHITECTURE, WordPress-plugins (productpagina's); verwijs naar ADR-025 (prijzen) en de README van de plugin.

## 2026-12-08 — GRO-129 — ARCHITECTURE.md

**Wat:** Beheerapp: scherm en API "Academies" (`/api/academies`), tarief per training per soort en vorm met ingangsdatum (migratie 0007, `tarief.vorm`); alleen beheerder wijzigt.
**Code:** `beheerapp/backend/app/academies.py`, `beheerapp/backend/migraties/versions/0007_tarief_vorm.py`, `beheerapp/frontend/src/AcademiesScherm.tsx`
**Commit:** branch `GRO-129`
**Voorgestelde plek:** ARCHITECTURE, beheerapp (schermen en API); verwijs naar de aanvulling op ADR-025.

## 2026-12-08 — GRO-122 — ARCHITECTURE.md

**Wat:** Lessenkalender in de beheerapp: `les` uit trainingsdag min lesvrije periodes (`lesvrij`, migratie 0008) min zomerstop (`periode.factureren`); API `/api/academies/{code}/lessen` en `/api/lesvrij`; blok in het scherm Academies. Scope 2.7 anders ingevuld (ADR-030).
**Code:** `beheerapp/backend/app/lessen.py`, `beheerapp/backend/app/academies.py`, `beheerapp/backend/migraties/versions/0008_lesvrij.py`, `beheerapp/frontend/src/AcademiesScherm.tsx`
**Commit:** branch `GRO-122`
**Voorgestelde plek:** ARCHITECTURE (beheerapp, datamodel), realisatiepagina scope 2.7; verwijs naar ADR-030.

## 2026-12-08 — GRO-132 — ARCHITECTURE.md

**Wat:** Koppeling beheerapp → WordPress: `GET /api/intern/wordpress` (eigen sleutel `GROVIA_WORDPRESS_SLEUTEL`), plugin haalt elk uur en voor een verlenging een kopie op (opties `grovia_abo_lessen`, `grovia_abo_tarieven`, `grovia_abo_jaartarieven`), startwaarde als vangnet; Bicep-parameter `wordpressSleutel`; `wp-config.php` met `GROVIA_BEHEER_URL` en `GROVIA_BEHEER_SLEUTEL`.
**Code:** `beheerapp/backend/app/wordpress.py`, `plugins/grovia-abonnementen/sync.php`, `plugins/grovia-abonnementen/koppeling.php`, `beheerapp/infra/main.bicep`
**Commit:** branch `GRO-132`
**Voorgestelde plek:** ARCHITECTURE (integraties, secrets), aanvulling op ADR-027 (de optie wordt nu gevuld) en ADR-030.

## 2026-12-08 — GRO-121 — ARCHITECTURE.md

**Wat:** Verrekening bij uitval in de plugin (meta `_grovia_gefactureerd`, `_grovia_verrekend`, `_grovia_korting_datums`; pagina "Tegoed uit uitval"), uitgevallen lessen in `/api/intern/wordpress`, `les.lesvrij_id` (migratie 0009), kalender twee maanden terug. ADR-031.
**Code:** `plugins/grovia-abonnementen/verrekening.php`, `verrekening-wp.php`, `beheerapp/backend/app/lessen.py`, `beheerapp/backend/app/wordpress.py`
**Commit:** branch `GRO-121`
**Voorgestelde plek:** ARCHITECTURE (WordPress-plugin, beheerapp-koppeling); realisatiepagina scope 2.6.

## 2026-12-08 — GRO-134 — ARCHITECTURE.md

**Wat:** Startdatum kiezen op de academiepagina (nu of per de 1e van de volgende maand met trainingen); startbedrag en eerste incasso per winkelwagenregel via productmeta `_grovia_start_keuze`; abonnementsregel `_grovia_start`; Mijn account toont de start.
**Code:** `plugins/grovia-abonnementen/rooster.php` (startopties), `grovia-abonnementen.php`, `academiepagina.php`, `templates/abonnement.php`, `mijnaccount.php`
**Commit:** branch `GRO-134`
**Voorgestelde plek:** ARCHITECTURE (WordPress-plugin, afrekenen); aanvulling op ADR-027 (startbedrag bij een latere start).

## 2026-12-08 — GRO-112 — ARCHITECTURE.md

**Wat:** Pauze en opzeggen: tabel `pauze` (migratie 0010), `POST /api/intern/wordpress/pauze` (WordPress-sleutel), `GET/PUT /api/pauzes`, scherm Pauzes; `pauzes` in `/api/intern/wordpress` en optie `grovia_abo_pauzes`; verlenging en verrekening zonder pauzetrainingen; opzeggen met een maand opzegtermijn (einddatum Subscriptions), intrekken; `GROVIA_PAUZE_MAIL` in `wp-config.php`. ADR-032.
**Code:** `beheerapp/backend/app/pauzes.py`, `beheerapp/frontend/src/PauzesScherm.tsx`, `plugins/grovia-abonnementen/pauze.php`, `pauze-wp.php`, `sync.php`, `verrekening-wp.php`, `mijnaccount.php`
**Commit:** branch `GRO-112`
**Voorgestelde plek:** ARCHITECTURE (WordPress-plugin, beheerapp-schermen en interne API); realisatiepagina scope 2.5.

## 2026-12-10 — GRO-114 (135–137) — ARCHITECTURE.md, GLOSSARY.md

**Wat:** Teamindeling in de beheerapp: tabellen `cyclus` (0012) en `indeling_weging`, `indeling_grens`, `indeling_groepsnaam`, `indeling_segment`, `indeling_groep` (0013); `deelnemers_op` en `bereken_indeling` in `app/teamindeling.py`; `/api/teamindeling/*` (indeling, groep, export CSV, cycli, instellingen); scherm Teamindeling. Vervangt de teamindeling in de Sheet (Teams.gs) zodra live. ADR-035.
**Code:** `beheerapp/backend/app/teamindeling.py`, `teamindeling_api.py`, `beheerapp/frontend/src/TeamindelingScherm.tsx`
**Commit:** branch `claude/project-thread-iws48h`
**Voorgestelde plek:** ARCHITECTURE (beheerapp: teamindeling, naast de Sheet-sectie "Werkboeken per vereniging"); GLOSSARY "Cyclus" aanvullen met de cyclusperiodes per academie en de 1-meigrens voor de teamindeling.

## 2026-12-10 — GRO-113 — ARCHITECTURE.md, README.md

**Wat:** Keten herkent abonnementen (fase `AB`, naam kind per orderregel) en verlengingen (geen WA-tag, test alleen bij nieuw seizoen); router leest SVW en stuurt `AB` naar Ixly; `Woo.gs` slaat verlengingen over. Grovia Automations 2.0, router 4.1. ADR-033. README: PHP-tests draaien met `php tests/php/<bestand>.php` (o.a. `test_keten.php`, `test_tag_callback.php`).
**Code:** `plugins/grovia-automations/grovia-keten.php`, `grovia-automations.php`, `grovia-assessment-router.php`, `google-apps-script/deelnemers/Woo.gs`
**Commit:** branch `GRO-113`
**FunnelKit-automations op live (gelezen 2026-12-10, alleen lezen):**
- *Welkomstmail* (#1) — order-status → In behandeling, elke order; vertakt op categorie (Schagen United, MiniMove, Proeftraining, Kolping, SVW'27) naar een welkomstmail. Reageerde ook op verlengingen. Op 2026-12-10 is op live (met akkoord van Max) bovenaan één voorwaarde toegevoegd: *Is Renewal = Yes* → *Exit Automation*; *No* loopt door naar de bestaande categorie-vertakking, die ongewijzigd is.
- *Product Tagging* (#2) — order-status → In behandeling, elke order; custom callback `grovia_generate_ixly_tag`. Verlengingen worden in PHP afgehandeld (ADR-033).
- *Test Router* (#3) — Tag is Added; custom callback `grovia_test_router`.
- *Groepsapp Uitnodiging* (#6) — Tag is Added; vertakt op `WA_*`-tags naar een HTTP POST naar de Azure-functie `whatsapp-uitnodiging`.
Router en plugin op live zijn gelijk aan `main` vóór GRO-113 (sha256 gelijk).
**Voorgestelde plek:** ARCHITECTURE (FunnelKit-keten met bovenstaande inventaris, tagformaat met SVW en AB); README (sectie Tests).

## 2026-12-10 — GRO-125 — ARCHITECTURE.md

**Wat:** Jaarabonnement als tweede plan (jaarlijks) op de abonnementsproducten; herkenning aan facturatieperiode `year`; prijs 40 × jaarprijs in winkelwagen en verlenging; geen start-up fee, verrekening of pauze; opzeggen uiterlijk een maand voor de verlengdatum. ADR-036.
**Code:** `plugins/grovia-abonnementen/jaar.php`, `jaar-wp.php`, `grovia-abonnementen.php`, `academiepagina.php`, `templates/abonnement.php`, `mijnaccount.php`, `pauze-wp.php`, `verrekening-wp.php`
**Commit:** branch `claude/project-thread-1omr17`
**Voorgestelde plek:** ARCHITECTURE (WordPress-plugin, afrekenen); GLOSSARY: term "Jaarabonnement" en "Jaarplan".


## 2026-12-11 — GRO-145 — ARCHITECTURE.md

**Wat:** Nieuwe WordPress-plugin `grovia-export`: pagina WooCommerce → Deelnemers exporteren (per product of academie, xlsx en CSV, alleen beheerders). Bij abonnementen is het abonnement de bron, niet de verlengingsorders (ADR-041).
**Code:** `plugins/grovia-export/`
**Commit:** zie PR van GRO-145
**Voorgestelde plek:** ARCHITECTURE, bij de WordPress-plugins; verwijs naar ADR-041.

## 2026-12-22 — GRO-149 — ARCHITECTURE.md

**Wat:** Een vervroegde verlenging betaalt de maand van de geplande betaaldatum en schuift die een maand door; order-meta `_grovia_maand` en `_grovia_vervroegd` (ADR-044).
**Code:** `plugins/grovia-abonnementen/verlenging-wp.php`, `rooster.php`, `grovia-abonnementen.php`
**Commit:** zie PR van GRO-149
**Voorgestelde plek:** ARCHITECTURE, bij de verlenging van abonnementen.
