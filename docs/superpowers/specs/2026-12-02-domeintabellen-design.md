# Domeintabellen van de beheerapp — ontwerp (concept)

**Datum:** 2026-12-02 · **Ticket:** GRO-127 (B: eerst dit plan) · **Na:** GRO-104, GRO-116 · **Classificatie:** Architectural

> Concept vóór GRO-104. De kern (kind, ouder, academie, periode, les) hangt niet af van de betaalstroom. Wat daar wel van afhangt, staat apart onder *Open tot GRO-104*. Er is nog geen migratie geschreven. Max besliste V1–V4 op 2 december (zie *Besluiten*).

## Probleem

De Sheet gebruikt de naam als sleutel. Daardoor ontstaan dubbele rijen en verkeerde koppelingen (zie ADR-016 en ADR-021). Project 2 (scope 2.1) vraagt een eigen database waarin elk kind een vast nummer heeft en waaraan abonnementen, lessen, verrekeningen en betalingen hangen. De realisatiepagina (`docs/voorstel-abonnementen/realisatie.html`, §2) geeft het datamodel op hoofdlijnen. Dit ontwerp maakt het concreet genoeg voor migraties.

## Ontwerp

### Uitgangspunten

- **Eigen sleutels.** Elke tabel heeft een eigen `id` (integer, identity). WooCommerce-ID's (`woo_klant_id`, `woo_abonnement_id`, `woo_order_id`) zijn **unieke koppelvelden**, geen primaire sleutel. Zo kan een rij al bestaan voordat WooCommerce hem kent (import, handmatig), en verandert er niets als we ooit van winkel wisselen. Dit wijkt bewust af van de realisatiepagina, die `woo_abonnement_id` en `woo_order_id` als PK tekende.
- **Geld in centen** (`INT`, kolomnaam eindigt op `_cent`). Geen afrondingsfouten, en hetzelfde als Mollie en de WooCommerce-API.
- **Datums als echte `DATE`/`DATETIME`** (UTC, zonder zone), nooit als tekst (ADR-016).
- **Status als tekst met een CHECK-constraint**, zoals `gebruiker.rol`. Leesbaar in SQL en in de app, en een nieuwe status kost één migratie.
- **Historie als gebeurtenissen.** Pauze, hervatten en opzeggen worden rijen in `abonnement_gebeurtenis`; `abonnement.status` is de stand van nu. Zo kan "Aandacht nodig" (GRO-119) zien wat er wanneer gebeurde.
- **Geen persoonsgegevens buiten de database.** Namen, e-mail en telefoon staan alleen in `ouder` en `kind`; logs en exports gebruiken het `id`.

### Tabellen

**Ouder en kind**

| Tabel | Kolommen | Sleutels |
|---|---|---|
| `ouder` | `id`, `woo_klant_id` (null tot er een account is), `voornaam`, `achternaam`, `email`, `telefoon`, `aangemaakt_op`, `bijgewerkt_op` | PK `id`; uniek `woo_klant_id` (gefilterd: waar gevuld); index `email` |
| `kind` | `id`, `ouder_id`, `voornaam`, `achternaam`, `geboortedatum` (DATE), `club`, `team`, `naam_slug` (alleen voor de koppeling met de Sheet), `actief`, `aangemaakt_op`, `bijgewerkt_op` | PK `id`; FK `ouder_id` → `ouder`; index `naam_slug` |

Een kind heeft één ouder (het account dat betaalt). Een tweede ouder met inzage valt buiten deze stap.

**Academie, periode en lessen**

| Tabel | Kolommen | Sleutels |
|---|---|---|
| `academie` | `code` (KA, SU, SVW, MM), `naam`, `trainingsdag` (1–7), `trainingstijd` (TIME), `locatie`, `actief` | PK `code` |
| `tarief` | `id`, `academie_code`, `soort` (speler, keeper), `bedrag_cent`, `afdracht_cent`, `geldig_vanaf` (DATE) | PK `id`; FK `academie_code`; uniek (`academie_code`, `soort`, `geldig_vanaf`) |
| `periode` | `id`, `seizoen` ('2627'), `maand` (eerste dag van de kalendermaand, DATE), `factureren` (bit; nee in de zomerstop) | PK `id`; uniek `maand`; index `seizoen` |
| `les` | `id`, `academie_code`, `datum`, `status` (gepland, gegeven, uitgevallen), `reden_uitval`, `periode_id` | PK `id`; FK's; uniek (`academie_code`, `datum`) |

Tarieven staan in een eigen tabel met `geldig_vanaf`, zodat een prijswijziging de historie niet herschrijft. `bedrag_cent` is het **maandbedrag** (V1). Een periode is een kalendermaand: daarop rekent Financieel de afdracht af en daaraan hangen de lessen.

**Abonnement en geld**

| Tabel | Kolommen | Sleutels |
|---|---|---|
| `abonnement` | `id`, `woo_abonnement_id`, `kind_id`, `academie_code`, `soort` (speler, keeper), `status` (zie open punt), `start_op`, `eind_op`, `volgende_betaling_op`, `aangemaakt_op`, `bijgewerkt_op` | PK `id`; uniek `woo_abonnement_id` (gefilterd); FK's; index (`kind_id`, `status`) |
| `abonnement_gebeurtenis` | `id`, `abonnement_id`, `moment`, `soort` (gestart, gepauzeerd, hervat, opgezegd, gewisseld, verlengd, mislukt), `door` (ouder, grovia, systeem), `tot_op` (bij pauze), `reden` | PK `id`; FK `abonnement_id`; index (`abonnement_id`, `moment`) |
| `betaling` | `id`, `woo_order_id`, `abonnement_id`, `periode_id`, `bedrag_cent`, `korting_cent`, `status`, `mollie_betaling_id`, `betaald_op` | PK `id`; uniek `woo_order_id` (gefilterd); FK's |
| `verrekening` | `id`, `abonnement_id`, `les_id`, `bedrag_cent`, `betaling_id` (null tot verrekend), `aangemaakt_op` | PK `id`; uniek (`abonnement_id`, `les_id`); FK's |

De unieke sleutel (`abonnement_id`, `les_id`) maakt een verrekening idempotent: een uitgevallen les levert per abonnement precies één korting op, hoe vaak de taak ook draait.

**Koppeling met Ixly (bestaat al, GRO-126)**

- `ixly_kandidaat.kind_id` en `ixly_score.kind_id` worden nullable FK's naar `kind`. Het koppelen zelf (op order of op seizoen + naam-slug) is een apart ticket. Daarna kan de scheiding tussen API- en import-scores weg.

**Buiten deze stap** (realisatie W10–W11): `assessment` (Action Type), `groepsindeling`, MiniMove-strippenkaart.

### Relaties

```
ouder 1─n kind 1─n abonnement n─1 academie 1─n les
                        │                       │
                        ├─n abonnement_gebeurtenis
                        ├─n betaling n─1 periode
                        └─n verrekening n─1 les
                              └─(0..1) betaling waarop verrekend
academie 1─n tarief      kind 1─n ixly_kandidaat / ixly_score (nullable)
```

### Open tot GRO-104 (betaalstroom)

Deze velden en regels hangen af van hoe Subscriptions en Mollie samen werken. Ze staan klaar als kolom, maar de toegestane waarden en de regels leg ik pas vast na de spike:

1. **Statussen van `abonnement`** — Subscriptions kent `pending`, `active`, `on-hold`, `pending-cancel`, `cancelled`, `expired`. Spiegelen we die letterlijk, of vertalen we ze naar Nederlands (actief, gepauzeerd, opgezegd, …)? Voorstel: letterlijk opslaan, vertalen in de app.
2. **Statussen van `betaling`** — de WooCommerce-orderstatus van de verlengingsorder, de Mollie-status, of allebei?
3. **Mandaat** — hoort het Mollie-mandaat bij de ouder of per abonnement? Per kind een eigen incasso (realisatie §4) wijst op per abonnement; dan komt `mollie_mandaat_id` op `abonnement`.
4. ~~Periode versus factuurmoment~~ — besloten: per kalendermaand (V1). `betaling.periode_id` is verplicht. Nog open bij GRO-104: valt de incasso op een vaste dag per maand of op de startdatum van het abonnement (Subscriptions synchroniseert verlengingen alleen met de instelling "Synchronise renewals").
5. **Korting bij uitval** — verrekenen we op de eerstvolgende verlenging (korting op de order) of met een terugbetaling? Dat bepaalt of `verrekening.betaling_id` naar de volgende of de vorige betaling wijst.

### Besluiten van Grovia (1 en 2 december) — gaan vóór wat hieronder over tarieven staat

- **Prijs per training**, per abonnementsvorm: maand (speler € 12,75, keeper € 14,75), jaar (€ 11,50 en € 13,50, × 40 = € 460 en € 540), los op verzoek (€ 16 en € 18,50). `tarief` krijgt kolom `vorm` (`maand`, `jaar`, `los`); uniek wordt (academie, soort, vorm, geldig_vanaf).
- **Maandbedrag = geplande trainingen in die maand × prijs**; in de startmaand de resterende trainingen. Dus wisselend per maand; de betaalstroom (GRO-104) moet dat ondersteunen.
- **Jaarabonnement** start op elk moment, loopt 12 maanden vanaf de start, zonder verrekening bij uitval; overstappen van maand naar jaar zonder verrekening.
- **Lessen:** 40 per seizoen, waarvan twee testdagen; `les` krijgt `soort` (`training`, `testdag`).
- **Pauze** alleen op aanvraag met een reden, goedgekeurd door Grovia; geen incasso tijdens de pauze; duur in overleg. `abonnement_gebeurtenis` krijgt daarvoor `aangevraagd` en `goedgekeurd`/`afgewezen`.
- **Afdracht per club per training**, instelbaar (rond € 1,50): een eigen tabel `afdracht` (academie, bedrag_cent per training, geldig_vanaf) in plaats van `tarief.afdracht_cent`.

### Besluiten (Max, 2 december)

- **V1 · Facturatieritme:** per kalendermaand. Een periode is een maand; het tarief is een maandbedrag; de zomerstop is een maand met `factureren = nee`. De realisatiepagina en het voorstel noemen nog "per 4 weken"; die tekst is verouderd (doc-signal).
- **V2 · Sleutels:** eigen `id` per tabel; WooCommerce-ID's zijn unieke koppelvelden.
- **V3 · Ouders:** één ouder per kind (het betalende account). Een tweede ouder later via een koppeltabel `ouder_kind`.
- **V4 · Statussen:** letterlijk uit Subscriptions opslaan (`active`, `on-hold`, …) en in de app vertalen.

## Plan (na GRO-104)

1. ✅ Migratie `0004_basis_domein` (2 december): `academie`, `tarief`, `periode`, `les`, `ouder`, `kind`. Getest tegen SQLite en SQL Server, `compare_metadata` leeg.
2. Migratie `0005_abonnement`: `abonnement`, `abonnement_gebeurtenis`, `betaling`, `verrekening`, met de statussen uit GRO-104.
3. Migratie `0006_ixly_koppeling`: `kind_id` op `ixly_kandidaat` en `ixly_score` (nullable FK).
4. ✅ Startdata voor `academie` en de maanden van `periode` via `python -m app.beheer startdata 2627`, niet in de migratie, zodat ze per omgeving kunnen verschillen.
5. ✅ Schemabeschrijving in `beheerapp/README.md` en ADR-025.

Geschat: M (1 dag), waarvan stap 2 de meeste tijd kost. Stap 1 kan al vóór GRO-104; stap 2 wacht op de spike.

## Consequenties

- Alle volgende schermen (GRO-119 t/m 123) en de koppeling met WooCommerce (GRO-117) bouwen op deze tabellen.
- Persoonsgegevens van ouders en kinderen komen in Azure SQL. Alleen Entra-authenticatie, versleuteling standaard aan; de firewall-afweging uit ADR-024 geldt dan voor gevoeliger data. Bij de livegang van W5 opnieuw bekijken (vast IP of private endpoint).
- Basic (2 GB) is ruim genoeg: enkele duizenden kinderen en jaren aan betalingen zijn samen enkele tientallen MB.

## Documentatie

- ADR-025 bij de implementatie, niet nu.
- `beheerapp/README.md`: schema per tabel.

## Aannames en defaults

- Eigen `id` per tabel; WooCommerce-ID's uniek waar gevuld (V2, besloten).
- Geld in centen; datums als DATE/DATETIME in UTC.
- Eén ouder per kind (V3, besloten).
- Facturatie per kalendermaand (V1, besloten); welke maanden in de zomerstop vallen, bepaalt Grovia per academie (GRO-122).
- Statussen letterlijk uit Subscriptions (V4, besloten).
- `naam_slug` op `kind` alleen voor de overgang vanuit de Sheet; geen sleutel.
