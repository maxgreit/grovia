# Architectuurbeslissingen — Grovia Automations

Beslissingen worden vastgelegd als ADR's (Architecture Decision Records).

## Formaat

```
## ADR-001: [Titel]
**Datum:** YYYY-MM-DD
**Status:** Voorgesteld / Geaccepteerd / Vervallen

**Context:** Waarom moest er een beslissing genomen worden?
**Beslissing:** Wat is er besloten?
**Gevolgen:** Wat zijn de trade-offs en consequenties?
```

---

## ADR-043: Echte bestellingen in de beheerapp via een tijdelijke, losse plugin
**Datum:** 2026-12-22
**Status:** Geaccepteerd (keuze Max, GRO-148)

**Context:** Max wil de echte bestellingen van grovia.nl in de beheerapp zien vóór de livegang van de abonnementen, zonder gevolgen voor de site en de Sheet. De verzendcode zit in `grovia-abonnementen`, en die plugin verandert ook de checkout en Mijn account.

**Beslissing:** Een aparte plugin `grovia-beheer-vulling` met een pagina in wp-admin: tellen en versturen. Hij leest alleen, heeft geen cron en geen haken op bestellingen, en vraagt de sleutel per keer zonder hem te bewaren. De opname is gelijk aan die van `beheer-sync-wp.php` (een test bewaakt dat). Na gebruik gaat de plugin van live af.

**Alternatieven:** *grovia-abonnementen nu al op live* — verandert de checkout. *Export via de WooCommerce REST API en een importcommando* — loopt tegen de WAF van Vimexx (ADR-034) en zet klantgegevens in een los bestand. *Wachten op de livegang* — dan komen fouten in de beheerapp pas aan het licht als hij echt nodig is.

**Gevolgen:** Namen en contactgegevens van ouders en kinderen staan nu al in Azure SQL; de firewall-afweging uit ADR-024 komt daarmee naar voren. De gegevens zijn een momentopname tot er opnieuw verstuurd wordt. De livegang (GRO-106) werkt dezelfde rijen bij. De opnamecode staat tijdelijk dubbel in de repo.

---

## ADR-042: Abonnement én cyclus op de academiepagina, per academie aan te zetten
**Datum:** 2026-12-16
**Status:** Geaccepteerd (GRO-146)

**Context:** Max wil dat SVW naast abonnementen ook cycli aanbiedt. Op test.grovia.nl stonden alleen de standaard cyclusproducten. Er waren drie vormen: één pagina met een keuze bovenaan, twee pagina's die naar elkaar linken, of een keuzepagina met twee tegels.

**Beslissing:** Eén pagina (keuze Max, 2026-12-16): de abonnementspagina van de academie krijgt bovenaan de schakelaar Abonnement / Per cyclus. Per cyclus toont het gewone WooCommerce-variatieformulier van het cyclusproduct (speler of keeper), zodat cyclus, tenuematen, het kind op de checkout, de tags en de afdracht werken zoals bij Kolping en Schagen United. Het formulier verstuurt naar de academiepagina; de productpagina van het cyclusproduct stuurt door naar `?vorm=cyclus`. De keuze staat per academie aan in `GROVIA_ABO_MET_CYCLUS` (nu alleen SVW). Een cyclusproduct is een variabel product in de academiecategorie met `voetbaltraining` of `keeperstraining`, zonder `abonnement`, `proef-training`, `evenement` of `minimove`. Prijzen gelijk aan Kolping (Max).

**Alternatieven:** *Twee gelinkte pagina's* — minder werk, maar twee links voor ouders en de cyclus in de oude themastijl. *Keuzepagina met tegels* — extra klik en een extra pagina om te onderhouden. *Automatisch voor elke academie met een cyclusproduct* — dan veranderen de pagina's van Kolping en Schagen United ongevraagd.

**Gevolgen:** De pillen van het child theme werken nu voor elk variatieformulier op een pagina, niet alleen het eerste. Abonnement en cyclus gaan nog steeds apart door de checkout (GRO-108). Een academie erbij = de code toevoegen aan `GROVIA_ABO_MET_CYCLUS` en cyclusproducten aanmaken.

---

## ADR-041: Deelnemersexport als eigen plugin, abonnementen via het abonnement zelf
**Datum:** 2026-12-11
**Status:** Geaccepteerd (GRO-145)

**Context:** Max wil per evenement (cyclus, abonnement, los evenement, filterbaar op academie) een lijst met ouder, kind, contact, adres, vereniging, team, geboortedatum, speler of keeper en klantnotitie, als Excel of CSV. De gegevens staan verspreid: factuurgegevens op de order, kindvelden op de order of de regel, en het kindprofiel bij de ouder (`grovia_kinderen`). Abonnementen hebben elke maand een verlengingsorder met dezelfde regel.

**Beslissing:** Een aparte plugin `grovia-export`, geen module van `grovia-abonnementen`: de export geldt voor alle producten (ook MiniMove en evenementen), staat los van de abonnementslogica en heeft zo een eigen versienummer naast de open PR's. Bij een abonnementsproduct is het abonnement de bron (één regel per kind), niet de start- of verlengingsorder. Het kindprofiel gaat voor op de velden van de regel en de order, net als bij de koppeling met de beheerapp (`beheer-sync-wp.php`). Excel wordt zelf geschreven (minimaal SpreadsheetML met ZipArchive), zonder externe bibliotheek. Alleen beheerders (`manage_options`), met een logboek zonder persoonsgegevens.

**Alternatieven:** *Module in grovia-abonnementen* — dan moet elke exportwijziging mee in de versie van de abonnementsplugin, en de export is niet abonnement-specifiek. *Export via de beheerapp* — die kent alleen wat WordPress stuurt (geen adres, klantnotitie of evenementen), en Max wil het in wp-admin. *PhpSpreadsheet* — zware afhankelijkheid zonder Composer op de hosting.

**Gevolgen:** Kleine dubbeling van de academie- en soortbepaling met `beheer-opname.php` (bewust, zodat de plugins los van elkaar werken). Een nieuwe academie = de categorie toevoegen aan `GROVIA_EXPORT_ACADEMIES`. Zonder PHP-extensie `zip` alleen CSV.

---

## ADR-040: Mijn account in de clubkleuren, menu via de hook in plaats van een sjabloon
**Datum:** 2026-12-10
**Status:** Geaccepteerd

**Context:** Mijn account voelde als een scherm in een scherm: een licht vlak op de donkere site, een donker menu en standaardpagina's van WooCommerce in een andere stijl (GRO-142). Max wil de kleuren per club, zoals de mock-up van 1 december.

**Beslissing:** Op alle pagina's van Mijn account is de hele pagina licht, met een donkere titelbalk onder de kop van de site, een licht menu met de kinderen eronder en dezelfde kaarten, ook op Abonnementen, Bestellingen, Adressen en Accountgegevens (alleen CSS). De clubkleuren (besluit Max 2026-12-11): heel Mijn account in één kleur, die van de academie van het eerste kind op alfabet met een abonnement, ook op de kindpagina's van andere kinderen; geen abonnement = Grovia-huisstijl. Kinderen zitten vrijwel altijd bij één club. De kleuren staan in `academiestijl.php`, gedeeld met de abonnementspagina (GRO-141). Het menu vervangt `navigation.php` via de hook `woocommerce_account_navigation`, niet door het sjabloon te overschrijven.

**Consequenties:** Geen sjabloon van WooCommerce dat bij een update kan breken (alleen `dashboard.php`, al sinds GRO-111). De stijl van de standaardpagina's hangt af van klassen van WooCommerce en Subscriptions; na een grote update even nakijken.

---

## ADR-039: Testgegevens in dezelfde beheerapp, herkend aan een eigen sleutel voor test.grovia.nl
**Datum:** 2026-12-11
**Status:** Geaccepteerd (keuze Max, 10 en 11 december; GRO-144)

**Context:** test.grovia.nl en grovia.nl sturen abonnementen, orders en pauzes naar dezelfde beheerapp (ADR-034). Na de livegang mogen testabonnementen niet in de echte cijfers zitten, en ze moeten in één keer weg kunnen. test.grovia.nl is een kopie van live: klant-, abonnement- en ordernummers en kind-uuid's kunnen op beide sites gelijk zijn, dus zonder scheiding zou een testopname een echte rij overschrijven.

**Beslissing:** Een testvlag, geen aparte omgeving (Max, 10 december). De WordPress-**sleutel** bepaalt de omgeving (Max, 11 december): test.grovia.nl krijgt een eigen sleutel (`GROVIA_WORDPRESS_TEST_SLEUTEL`); wat daarmee binnenkomt, krijgt `test = 1` op `ouder`, `kind`, `abonnement`, `betaling`, `inschrijving` en `pauze` (migratie 0015). De unieke sleutels op de WooCommerce-ID's gelden per omgeving (`test`, woo-id), en elke site krijgt alleen zijn eigen pauzes terug. De schermen tonen standaard alleen echte gegevens; de schakelaar "Toon testgegevens" toont alleen testgegevens, nooit door elkaar. `python -m app.beheer verwijder-testdata` telt en verwijdert (met `--ja`) alleen testrijen. Bestaande rijen worden bij de migratie als test gemarkeerd: live stuurde toen nog niets (plugin 0.14 stond alleen op test).

**Alternatieven:** *Aparte omgeving test.intern.grovia.nl* (tweede Container App en database) — dubbele kosten en uitrol; afgewezen door Max. *Header of veld uit `wp-config.php` (`GROVIA_OMGEVING`)* — vraagt een pluginwijziging, en een vergeten regel laat testgegevens als echt binnenkomen; een eigen sleutel faalt veilig (zonder sleutel komt test er niet in).

**Gevolgen:** Geen pluginwijziging; op test.grovia.nl de sleutel in `wp-config.php` vervangen. De koppeling met test verbreken = het secret weghalen. Een ouder of kind van test en dezelfde van live zijn twee rijen. Terugdraaien van migratie 0015 kan pas als er geen testrij meer een nummer deelt met een echte rij (eerst `verwijder-testdata`). Is de aanname over de bestaande rijen fout, dan per tabel `UPDATE … SET test = 0` voor de echte rijen.

---

## ADR-038: Overstap maand → jaar als eigen wissel op hetzelfde abonnement
**Datum:** 2026-12-10
**Status:** Geaccepteerd (besluiten Max, 10 december; GRO-139)

**Context:** Een ouder met een maandabonnement moet kunnen overstappen naar het jaarabonnement (ADR-036). Subscriptions kan van plan wisselen (switch), maar rekent dan zelf naar rato en maakt een aparte wisselorder. Max besloot op 10 december: het jaar begint op de 1e van de eerstvolgende maand, de lopende (al betaalde) maand loopt als maand af; bij de overstap direct 40 × de jaarprijs incasseren, min het open tegoed uit uitval (GRO-121), als aparte regel die de ouder vóór het bevestigen ziet. Dit wijkt af van ADR-025 (Grovia 1–2 december: "er wordt niets verrekend, het jaar loopt vanaf de overstap").

**Beslissing:** Eigen wissel in de plugin (`overstap-wp.php`): hetzelfde abonnement krijgt periode `year`, de volgende verlenging wordt de start van het jaar + 12 maanden, het open tegoed wordt als verrekend gemarkeerd, en er komt direct een verlengingsorder (`wcs_create_renewal_order`) van 40 × de jaarprijs met een kortingsregel voor het tegoed. De betaalmethode van het abonnement incasseert die meteen (Mollie via het mandaat). Plan wisselen via Subscriptions staat uit. Heeft de volgende maandincasso een latere datum (start-up fee betaalde al een latere maand, GRO-134), dan begint het jaar op die datum. Een openstaande opzegging, pauze(aanvraag) of openstaande betaling blokkeert de knop.

**Alternatieven:** *Switch van Subscriptions met proratie uit* — maakt een wisselorder (type switch) en past de datums naar eigen regels aan; meer instellingen om dicht te zetten en lastiger te sturen. *Nieuw jaarabonnement afsluiten en het maandabonnement opzeggen* — nieuwe checkout, nieuw mandaat, en de keten (GRO-113) ziet een nieuwe bestelling en stuurt uitnodigingen.

**Gevolgen:** De overstaporder is een verlengingsorder: de keten stuurt geen groepsapp-uitnodiging en start de Ixly-test alleen bij een nieuw seizoen, net als bij elke verlenging (ADR-033); de deelnemerssheet slaat hem over. Mislukt de incasso, dan loopt het als GRO-110 (In de wacht, betaallink); het abonnement blijft dan wel een jaarabonnement. Uitval in de resterende maandperiode na de overstap wordt niet meer verrekend. Terug van jaar naar maand kan niet.

---

## ADR-037: Mislukte incasso: niet opnieuw proberen, ouder betaalt via de betaallink
**Datum:** 2026-12-10
**Status:** Geaccepteerd (V1–V5 Max, 10 december)

**Context:** Scope 1.5 (GRO-110): mislukt een SEPA-incasso, dan moet de ouder bericht krijgen en Grovia het zien. Een SEPA-incasso mislukt pas na enkele dagen, of wordt tot 8 weken later teruggeboekt (storno). Subscriptions kan mislukte betalingen automatisch opnieuw proberen (retry-systeem).

**Beslissing:** Geen automatische nieuwe pogingen (filter `wcs_is_retry_enabled` op false). Bij een mislukte incasso staat de order op Mislukt en het abonnement op In de wacht: geen nieuwe incasso tot de ouder betaald heeft. De ouder krijgt de standaardmail van Subscriptions met een betaallink en ziet in Mijn account het bedrag met een knop Nu betalen (iDEAL). Een storno (betaalde Mollie-order naar In de wacht) zet de plugin op Mislukt, zodat die hetzelfde verloopt. Grovia krijgt per mislukte order één mail (adres van de pauzeaanvragen). Opzeggen kan ook als het abonnement In de wacht staat; een pauze aanvragen niet. Het abonnement stopt nooit automatisch.

**Alternatieven:** *Retry-systeem van Subscriptions* — elke SEPA-poging duurt dagen en kost bij een mislukking opnieuw stornokosten; de standaardschema's zijn gemaakt voor kaartbetalingen. *Storno als aparte status* — de ouder kan een order In de wacht niet zelf betalen.

**Gevolgen:** Zolang het abonnement In de wacht staat, telt het kind als niet betaald (Max: dan wordt er ook niet getraind). Het kind uit de deelnemerslijst halen hoort bij GRO-114. Maanden die verstrijken terwijl het abonnement In de wacht staat, worden niet gefactureerd; na betalen gaat de incasso verder vanaf de volgende 1e.

---

## ADR-034: WordPress stuurt abonnementen en orders naar de beheerapp, niet andersom
**Datum:** 2026-12-10
**Status:** Geaccepteerd (Max, GRO-117)

**Context:** De beheerapp heeft abonnementen, betalingen en losse aankopen nodig voor de schermen (GRO-119, 120, 123) en de teamindeling (GRO-114, wens Max: alle WooCommerce-data, niet alleen abonnementen). Het ticket noemde webhooks van WooCommerce en een nachtelijke controle via de REST API vanuit Azure.
**Beslissing:** De plugin `grovia-abonnementen` stuurt momentopnames naar `POST /api/intern/wordpress/abonnementen` en `/orders` (WordPress-sleutel): bij elke wijziging via een losse WP-cron-taak, en elke nacht alles. De beheerapp verwerkt idempotent (upsert op de WooCommerce-ID's en de kind-uuid) en slaat een oudere stand over. Tabellen `abonnement`, `abonnement_gebeurtenis`, `betaling` en `inschrijving` (migratie 0011). Een kind zonder uuid (losse order) wordt herkend op ouder, naam en geboortedatum (ADR-029, punt 3).
**Alternatieven:** *Standaardwebhooks van WooCommerce* — sturen de verborgen regelmeta (`_grovia_kind_id`) en het kindprofiel uit user meta niet mee. *Controle via de REST API vanuit Azure* — loopt tegen de WAF van Vimexx aan (403, zie `Woo.gs`).
**Gevolgen:** WordPress blijft de bron; de beheerapp is een kopie die uiterlijk de volgende ochtend klopt. WP-cron draait bij paginabezoek: voor "binnen een minuut" op een stille site is een echte cron bij Vimexx nodig. Persoonsgegevens van ouders en kinderen staan nu in Azure SQL; de firewall-afweging uit ADR-024 opnieuw bekijken bij de livegang. De beheerapp de bron van de kinderen maken (ADR-029, punt 6) is een apart ticket.

---

## ADR-035: Teamindeling in de beheerapp, voor wie bij de eerstvolgende training kan zijn

**Datum:** 2026-12-10 · **Status:** Voorgesteld (GRO-114, deel a) · **Classificatie:** Architectural

**Context:** De teamindeling staat in de Sheet (Teams.gs, ADR-015, ADR-022) en leidt de cycli van een kind af uit `pa_inschrijving`. Abonnementen hebben die niet, en Max wil de indeling op elk moment in de beheerapp kunnen maken, voor iedereen die bij de eerstvolgende training kan zijn (2026-12-10). GRO-117 brengt daarvoor alle WooCommerce-data naar de beheerapp: abonnementen, pauzes en losse aankopen (`inschrijving`).

**Beslissing:** Een kind kan bij een training zijn als het op die datum een lopend abonnement heeft (status `active` of `pending-cancel`, gestart, einde niet vóór de datum) zonder goedgekeurde pauze over die datum, of een betaalde (`processing`/`completed`) inschrijving die de datum dekt. De cyclusperiodes staan in een nieuwe tabel `cyclus` (academie, seizoen, C1 t/m C4, van t/m tot, migratie 0012), die Grovia invult. Een cyclusproduct hoort bij de eerstvolgende cyclus met die code die op de besteldatum nog niet voorbij is; een seizoenkaart bij het seizoen van de eerste cyclus die nog niet voorbij is, en dekt dat seizoen van begin tot eind. Strippenkaart en proeftraining tellen niet. Een betaalde inschrijving zonder bekend kind komt apart terug in plaats van stil te verdwijnen. De logica staat in `app/teamindeling.py` (`deelnemers_op`, `eerstvolgende_training`).

**Alternatieven:** *Cyclus afleiden uit de lessenkalender* (vast aantal trainingen per cyclus) — Grovia hanteert geen vast aantal en de lesvrije periodes verschuiven het. *De Sheet uitbreiden met cyclusdata en abonnementen* — Max kiest voor de beheerapp; de Sheet stopt met de teamindeling zodra de pagina live is.

**Rekenregel (GRO-136):** dezelfde als Teams.gs: gewogen Ixly-totaalscore (wegingen in `indeling_weging`, standaard de negen schalen op 1 en de leveltellingen op 0), jong of oud op geboortejaar met een grens per soort en een override per academie (`indeling_grens`), ranking met gelijke plaats bij gelijke score, genummerde groepen van sterk naar zwak, #1 tot en met #N (geen C-namen zoals in de Sheet, die Max verwarrend vond; 2026-12-10), met het aantal per segment in `indeling_segment` (per academie of voor alle, standaard 3) en de rest naar de bovenste groepen. Seizoen met de 1-meigrens. De score van een kind komt uit een Ixly-order van dat kind in dat seizoen (via `inschrijving` of `betaling`), anders uit de Sheet-import op seizoen en naam_slug; nooit uit een ander seizoen. De handmatige groep staat per academie, seizoen en kind (`indeling_groep`, migratie 0013) en blijft staan bij herberekenen. Wie niet in te delen is, staat in "Zonder indeling" met de reden.

**Gevolgen:** Zonder ingevulde cyclusperiodes telt geen enkel cyclusproduct mee; de pagina meldt dat. De instellingen uit de Config van de Sheet moeten één keer worden overgenomen (GRO-137 maakt ze bewerkbaar).

---

## ADR-036: Jaarabonnement als tweede plan op hetzelfde product
**Datum:** 2026-12-10
**Status:** Geaccepteerd (besluiten V1–V5 Max, 10 december; GRO-125)

**Context:** Grovia biedt naast het maandabonnement een jaarabonnement: 40 trainingen × € 11,50 / € 13,50, twaalf maanden vanaf de start, geen verrekening bij uitval (ADR-025). Max besloot op 10 december: in één keer vooraf (V1), automatisch verlengen (V2), opzeggen = niet verlengen, uiterlijk een maand voor de verlengdatum, niets terug (V3), overstap maand → jaar apart in GRO-139 (V4), geen pauze (V5).

**Beslissing:** Het jaarabonnement is een tweede abonnementsplan (jaarlijks, niet uitgelijnd, prijs van het product) op de bestaande speler- en keeperproducten. De plugin herkent het aan de facturatieperiode `year` (abonnement) of het gekozen plan (winkelwagen) en zet het bedrag zelf: 40 × de jaarprijs uit de beheerapp, bij het afrekenen en bij elke verlenging. Alle maandlogica (start-up fee, verlenging op de 1e, verrekening, pauze) stapt vroeg uit voor een jaarabonnement. Het rekendeel staat in `jaar.php` (getest).

**Alternatieven:** *Aparte jaarproducten per academie en soort* — zes extra producten, en de keten, de koppeling en de kindcontrole zouden twee producten per academie en soort moeten kennen. *De jaarprijs vast in het plan* — dan werkt een prijswijziging in de beheerapp niet door en lopen pagina en afrekenen uit elkaar. *Gespreid betalen* — afgewezen (V1).

**Gevolgen:** Elk product moet een jaarplan krijgen (bij de livegang ook op grovia.nl, GRO-106). Zonder jaarplan toont de pagina "binnenkort" zoals voorheen. Een jaarverlenging valt altijd in een ander seizoen en start dus een Ixly-test (ADR-033), geen groepsapp. De koppeling met de beheerapp (GRO-117) stuurt de vorm `jaar` al mee (`grovia_abo_beheer_vorm`).

---

## ADR-033: Keten herkent abonnement aan de categorie en verlenging aan Subscriptions
**Datum:** 2026-12-10
**Status:** Geaccepteerd (V1 en V2 Max, 8 december)

**Context:** Abonnementsproducten hebben geen `pa_inschrijving`, dus de tagfunctie gaf ze geen fase en de router las SVW als `SV`. Een verlengingsorder neemt `Naam kind` over en zou de groepsapp-uitnodiging, de Ixly-test en een nieuwe rij in de deelnemerssheet opnieuw starten (ADR-023, gevolgen).

**Beslissing:** Een orderregel met productcategorie `abonnement` krijgt fase `AB`; `AB` gaat direct naar Ixly, zonder betaallink. De naam kind komt per orderregel (regel-meta `Naam kind`, anders de order-meta), zodat twee kinderen in één bestelling elk een eigen tag krijgen. Een verlenging (`wcs_order_contains_renewal`) krijgt nooit een groepsapp-tag, en alleen een testtag als haar seizoen anders is dan dat van de vorige betaalde order van hetzelfde abonnement (V1); zonder vorige order geen test. SVW krijgt de test net als KA en SU (V2). De router leest de school als langste bekende code (`SVW`, `SU`, `KA`, `MM`). De deelnemerssheet slaat orders met `created_via = subscription` of `_subscription_renewal` over. De pure logica staat in `grovia-keten.php`.

**Alternatieven:** *Een eigen productattribuut voor abonnementen* — vraagt aanpassing van elk product; de categorie bestaat al. *Elke verlenging de test laten starten en de seizoensguard laten remmen* — de guard hangt aan de naam-slug en vangt een anders getypte naam niet; liever een expliciete regel. *Verlengingen in FunnelKit uitsluiten* — FunnelKit kent die voorwaarde niet in elke automation; de PHP-regel geldt overal.

**Gevolgen:** Een handmatig aangemaakt abonnement zonder ouderorder krijgt bij een seizoenswissel geen test (veilige kant). Grovia Automations 2.0 en router 4.1 vereisen geen Subscriptions (`function_exists`-checks).

---

## ADR-032: Pauze als goedgekeurde periode; opzeggen met een maand opzegtermijn
**Datum:** 2026-12-08
**Status:** Geaccepteerd (V1–V3 Max, 8 december)

**Context:** Scope 2.5: een ouder moet een abonnement kunnen pauzeren (blessure, omstandigheden) en opzeggen. Subscriptions kent "on-hold" en "cancel", maar on-hold stopt de verlenging zonder einddatum en cancel stopt per de volgende betaaldatum zonder opzegtermijn. Met de prijs per training (ADR-027) is een pauze eenvoudiger te zien als trainingen die niet meetellen.

**Beslissing:** Pauze: de ouder vraagt in Mijn account een periode van 1 tot en met 13 weken aan; Grovia beslist in de beheerapp (tabel `pauze`, migratie 0010, scherm Pauzes) en krijgt een mail. Het abonnement blijft actief; WordPress krijgt de besluiten met de synchronisatie en laat trainingen in een goedgekeurde pauze weg bij de verlenging; al betaalde trainingen worden verrekend als uitval (ADR-031). Opzeggen: de ouder zegt zelf op; einddatum de 1e van de maand na de volgende (een maand opzegtermijn), intrekken kan tot dan. De opzegknop van Subscriptions staat uit.

**Alternatieven:** *Subscriptions on-hold* — stopt ook de incasso na de pauze tot iemand hem handmatig hervat, en kent geen einddatum. *Pauze per hele maand* — Max wil weken (max. 3 maanden). *Opzeggen via Grovia* — Max: dat moet een ouder zelf kunnen.

**Gevolgen:** Een goedgekeurde pauze is niet terug te draaien in de beheerapp. De ouder ziet de pauze overal in Mijn account (Max: "visueel moet de klant wel zien dat er een pauze is").

## ADR-031: Verrekening bij uitval in de plugin, per abonnement bijgehouden
**Datum:** 2026-12-08
**Status:** Geaccepteerd (V1–V3 Max, 8 december)

**Context:** Scope 2.6: valt een les uit door de club of het weer, dan krijgt de ouder die één keer terug op de eerstvolgende incasso, ook na de zomer. Met de prijs per training (ADR-027) telt uitval vóór de incasso al niet mee; het gaat om uitval in een maand die al betaald is. De beheerapp kent de abonnementen nog niet (GRO-120/127).

**Beslissing:** De plugin houdt per abonnement bij welke lesdatums gefactureerd zijn (`_grovia_gefactureerd`) en welke al verrekend zijn (`_grovia_verrekend`). Bij een verlenging gaan de gefactureerde datums die inmiddels uitgevallen zijn (uit de kopie van de beheerapp, met reden) als negatieve regel van de order, hoogstens zoveel als de maand trainingen heeft; de rest schuift door. Een lesvrije periode in een al gefactureerde maand zet de lessen op uitgevallen (`les.lesvrij_id`, migratie 0009) zodat ze ook verrekend worden, ook achteraf. Zonder volgende incasso: geen vergoeding, wel op de lijst "Tegoed uit uitval".

**Alternatieven:** *Verrekening in de beheerapp* — die kent de abonnementen en betalingen nog niet. *Korting op basis van tijdstip van uitval* — vraagt een tijdstempel per les en per incasso; vastleggen wat gefactureerd is, is eenvoudiger en robuust bij het opnieuw opbouwen van een order.

**Gevolgen:** Een geannuleerde verlengingsorder geeft zijn korting terug. Een les die door een lesvrije periode uitvalt, kan niet los worden teruggezet (eerst de periode aanpassen).

## ADR-030: Lessenkalender in de beheerapp; zomerstop en vakantie als lesvrije periode
**Datum:** 2026-12-08
**Status:** Geaccepteerd (agent, GRO-122; zomerstopmaanden te bevestigen)

**Context:** Scope 2.7 vroeg om bij een zomerstop of vakantie de betaaldatum van lopende abonnementen op te schuiven. Sinds de prijs per training (addendum ADR-025, ADR-027) is de incasso van een maand het aantal trainingen in die maand × de prijs; een maand zonder trainingen kost dus niets en een vakantieweek minder. Wat ontbrak, is een vaste plek waar staat op welke dagen er training is.

**Beslissing:** De beheerapp houdt per academie de lessen bij in `les`, afgeleid van de trainingsdag (GRO-129) min de lesvrije periodes (tabel `lesvrij`, migratie 0008; per academie of voor alle academies) en min de maanden die in `periode` niet gefactureerd worden (zomerstop). Bijwerken is idempotent en raakt alleen geplande lessen vanaf vandaag; gegeven en uitgevallen lessen blijven (GRO-121). Het gebeurt bij het opslaan van een academie, bij een wijziging van een lesvrije periode, bij `startdata` en bij het openen van de lessen. GRO-132 stuurt de lessen naar WordPress (optie `grovia_abo_lessen`).

**Alternatieven:** *Betaaldatum opschuiven in Subscriptions* (oude scope) — overbodig bij een bedrag per training en foutgevoelig bij abonnementen die midden in een stop starten. *Lessen alleen berekenen, niet opslaan* — dan kan GRO-121 er geen uitval met reden aan hangen.

**Gevolgen:** De zomerstop staat in `periode.factureren` (startdata: juli en augustus), de WordPress-plugin kent tot GRO-132 alleen juli. Welke maanden het zijn, bevestigt Grovia; daarna zijn beide gelijk via GRO-132.

## ADR-029: Kindprofielen voorlopig in WordPress (user meta), met vaste id; beheerapp wordt de bron
**Datum:** 2026-12-07
**Status:** Geaccepteerd

**Context:** Scope 1.6–1.8: account verplicht voor een abonnement, per kind een vast profiel waaruit de ouder kiest, en een ouder ziet alleen de eigen kinderen. Het kind stond sinds GRO-108 per orderregel, maar werd elke keer opnieuw ingetypt. De beheerapp heeft al een tabel `kind`, maar die is nog niet met WordPress gekoppeld.

**Beslissing (GRO-109, besluiten Max 7 december):** (1) profielen per ouder in user meta `grovia_kinderen` met een uuid per kind; die id gaat als `_grovia_kind_id` op de orderregel en het abonnement; (2) de eigenaarscontrole is het zoeken in de eigen lijst: een id van een andere ouder bestaat niet voor deze ouder, ook niet met een gemanipuleerd verzoek; elke wijziging met nonce; (3) zelfde naam en geboortedatum = hetzelfde kind; (4) account aanmaken bij het afrekenen doet Subscriptions al; (5) de pagina "Kinderen" in Mijn account komt meteen in Grovia-stijl (mock-up), GRO-111 vult die aan met abonnement en betalingen; (6) uiteindelijk wordt de tabel `kind` in de beheerapp de bron en WordPress een kopie (GRO-117).

**Alternatieven:** *Eigen tabel in WordPress* — meer werk en een tweede schema naast Azure SQL, terwijl het profiel klein is. *Meteen de beheerapp als bron* — WordPress zou bij elke productpagina en checkout afhankelijk zijn van de beheerapp, en de koppeling (GRO-117) bestaat nog niet. *Kale pagina nu, opmaak later* — dubbel werk (besluit Max).

**Gevolgen:** Tot GRO-117 staan kinderen op twee plekken (WordPress en, later, de beheerapp); de koppeling moet de uuid's overnemen. Bestaande klanten worden niet overgezet. Bij een gast-checkout kiest Subscriptions zelf gebruikersnaam en wachtwoord (mail met inloglink; mail staat op test uit).

## ADR-028: Per kind een eigen abonnement; kind per regel en abonnementen apart afrekenen
**Datum:** 2026-12-07
**Status:** Geaccepteerd

**Context:** Scope 1.3: elk kind een eigen abonnement en incasso, ook bij twee kinderen in één bestelling, zodat het ene kind kan pauzeren of stoppen terwijl het andere doorloopt. Subscriptions groepeert regels met hetzelfde schema in één abonnement. De kindgegevens stonden tot nu toe één keer per bestelling op de checkout (child-theme `functions.php`), dus er was niets om per kind op te splitsen. Kindprofielen (GRO-109) komen later.

**Beslissing (GRO-108, besluiten Max 7 december):** (1) bij abonnementen vraagt de productpagina naam en geboortedatum van het kind; die gaan als `Naam kind` en `Geboortedatum kind` op de orderregel en de abonnementsregel; (2) de plugin `grovia-abonnementen` maakt per abonnementsregel een eigen terugkerende winkelwagen (filter `woocommerce_subscriptions_recurring_cart_key`), dus een eigen abonnement; aantal per regel is 1; (3) abonnementen worden apart afgerekend, niet samen met andere producten; (4) het kindblok op de checkout vervalt bij abonnementen via de filter `grovia_checkout_vraagt_kind` in `functions.php`; (5) bij precies één kind blijft het ook op de bestelling staan voor de bestaande keten.

**Alternatieven:** *Na het afrekenen splitsen (abonnement kopiëren per regel)* — dubbele administratie en kans op een verkeerd gekoppeld mandaat. *Kind op de checkout per regel* — het formulier groeit mee met het aantal regels en sluit slecht aan op GRO-109 (kiezen per regel). *Gemengde winkelwagen toestaan* — dan gelden twee manieren van kindgegevens in één bestelling en raakt de bestaande keten in de war.

**Gevolgen:** `functions.php` en de plugin moeten samen live. Bij twee of meer kinderen leest de keten (Sheet, Ixly, WhatsApp) de kinderen nog niet per regel (GRO-113). Of Mollie één eerste iDEAL-betaling voor meerdere abonnementen goed afhandelt, test GRO-131. GRO-109 vervangt het intikken door kiezen uit een profiel, per regel.

## ADR-027: Maandabonnement per training in een eigen plugin `grovia-abonnementen`
**Datum:** 2026-12-07
**Status:** Geaccepteerd

**Context:** Grovia rekent per training (addendum ADR-025): het maandbedrag is het aantal geplande trainingen in die maand × de prijs, in de startmaand de resterende trainingen. WooCommerce Subscriptions rekent een vast bedrag per periode en naar rato op dagen. Spike GRO-104 liet zien dat het bedrag van een verlengingsorder aan te passen is met `wcs_renewal_order_created`. Subscriptions 9.4 werkt met abonnementsplannen op gewone producten. Het aantal trainingen hoort uiteindelijk uit de beheerapp te komen (tabel `les`).

**Beslissing:** Een nieuwe plugin `plugins/grovia-abonnementen` (GRO-107), los van Grovia Automations: (1) een abonnementsproduct herkent de plugin aan de categorie `abonnement` plus een academiecategorie, de soort aan `keeperstraining`; (2) bij elke verlenging zet een filter op `wcs_renewal_order_created` de regel op aantal trainingen in de maand × prijs; het abonnement houdt een basisbedrag van 4 trainingen; (3) de start-up fee is de *sign-up fee* (`woocommerce_subscriptions_product_sign_up_fee`) = resterende trainingen vanaf vandaag × prijs, met *First billing behavior* op *Charge on the next billing date*; (4) de lesdata komen uit de optie `grovia_abo_lessen` met hetzelfde model als de tabel `les` (academie → datums), voorlopig gegenereerd uit een vaste trainingsdag per academie en zomerstop juli; GRO-132 vult de optie vanuit de beheerapp. Geen beheerscherm in WordPress.

**Alternatieven:** *Variabele producten met een variatie per aantal trainingen* — Subscriptions kan niet per maand van variatie wisselen. *Naar rato op dagen (standaard)* — wijkt af van het besluit van Grovia. *Aanroep naar de beheerapp op het moment van verlengen* — maakt de incasso afhankelijk van de beschikbaarheid van de beheerapp; een kopie in WordPress is robuuster (spike GRO-104). *Rooster in een WordPress-beheerscherm* — dubbel beheer naast de beheerapp.

**Gevolgen:** Accept manual renewals en Early renewal moeten uit staan. Mijn account en mails tonen het basisbedrag tot GRO-111. Zolang GRO-132 er niet is, betekent een wijziging van trainingsdag of uitval een nieuwe upload van de plugin. Een maand zonder trainingen geeft een verlenging van € 0. Inrichting in `plugins/grovia-abonnementen/README.md`.

**Aanvulling (2026-12-07, besluit Max):** heeft de lopende maand geen trainingen meer, dan betaalt de start-up fee de eerstvolgende maand met trainingen. De eerste verlenging valt altijd op de 1e ná de maand die de start-up fee betaalt (filter `wcs_recurring_cart_next_payment_date`, vangnet bij `woocommerce_checkout_subscription_created`); dat voorkomt ook een dubbele betaling bij afsluiten op de 1e.

## ADR-026: Projectpagina in de beheerapp — uren, meerwerk en facturen zichtbaar voor Grovia
**Datum:** 2026-12-02
**Status:** Geaccepteerd

**Context:** De afspraak met Grovia (HANDOFF 2026-11-26, ADR-023) is werkelijke uren tegen € 70 met een maximum per project (36 en 39 uur), uren boven het maximum voor Max, betaald als € 750 per maand. Dat stond alleen in Notion, dat Grovia niet ziet, en meerwerk had geen vaste plek of akkoord.

**Beslissing:** Een pagina "Project" in de beheerapp (GRO-130), zichtbaar voor iedereen met een rol. Per project de scope-onderdelen met status, geboekte uren tegenover het maximum, factureerbaar (afgetopt op het maximum), facturen en nog te factureren, in uren en euro's excl. btw. Meerwerk is werk buiten 1.1–1.15 en 2.1–2.8; het verhoogt het maximum pas na akkoord van Grovia, en ook de uren erop tellen pas na akkoord. Alleen adressen in `GROVIA_PROJECTBEHEER` (Max) boeken en registreren; accorderen kan een beheerder die níet in projectbeheer staat, zodat niemand zijn eigen meerwerk goedkeurt. Werk voor een later project staat in een verborgen project dat alleen projectbeheer ziet en buiten de totalen valt. De agent boekt alleen na akkoord van Max, via `/api/intern/uren`.

**Alternatieven:** *Uren in Notion of een spreadsheet delen* — Grovia heeft geen toegang tot Notion en een gedeelde sheet heeft geen akkoordflow. *Rollen in plaats van een aparte instelling* — Berry en Jeffry worden beheerder, maar mogen geen uren boeken; een rol "projectbeheer" zou het rollenmodel vervuilen. *Meerwerk zonder akkoord laten meetellen* — eenvoudiger, maar Grovia moet vooraf kunnen zeggen of extra werk betaald wordt.

**Gevolgen:** Grovia ziet live wat er geboekt en gefactureerd is. De uren tot nu toe zijn geschat (mensequivalent plus de eigen tijd van Max), niet gemeten; Max stemt met Grovia af dat zo geboekt wordt. Bij een Bicep-uitrol moet `projectBeheer` mee. Migraties 0005 en 0006.

## ADR-025: Domeintabellen van de beheerapp — eigen sleutels, geld in centen, maanden
**Datum:** 2026-12-02
**Status:** Geaccepteerd (stap 1 gebouwd; abonnement en betaling na GRO-104)

**Context:** De Sheet gebruikt de naam als sleutel; dat gaf dubbele rijen en verkeerde koppelingen (ADR-016, ADR-021). Project 2 vraagt tabellen met een vast nummer per kind waaraan abonnementen, lessen, verrekeningen en betalingen hangen (GRO-127, ontwerp `docs/superpowers/specs/2026-12-02-domeintabellen-design.md`).

**Beslissing:** Elke tabel heeft een eigen `id`; WooCommerce-ID's (`woo_klant_id`, later `woo_abonnement_id` en `woo_order_id`) zijn unieke koppelvelden, gefilterd op gevuld. Eén ouder per kind (het betalende account). Geld in hele centen (`INT`, kolom `…_cent`), datums als `DATE`/`DATETIME` in UTC. Er wordt **per kalendermaand** gefactureerd: `periode` is een maand, `tarief.bedrag_cent` is een maandbedrag met `geldig_vanaf`, de zomerstop is een maand met `factureren = nee`. Statussen van Subscriptions worden letterlijk opgeslagen en in de app vertaald. Besluiten V1–V4 van Max, 2 december.

**Alternatieven:** *WooCommerce-ID's als primaire sleutel* (zoals de realisatiepagina tekende) — een rij kan dan niet bestaan voordat WooCommerce hem kent (import, handmatig). *Per 4 weken factureren* — sluit aan op de oude cycli, maar ouders denken in maanden en Subscriptions rekent standaard per maand. *Bedragen als `DECIMAL`* — werkt ook, maar centen sluiten aan op Mollie en de WooCommerce-API en voorkomen afrondingsverschillen in sommen.

**Aanvulling (besluiten Grovia, 1 en 2 december):** het tarief is een **prijs per training**, niet een maandbedrag.
- Maandabonnement: speler € 12,75, keeper € 14,75 per training. Het maandbedrag is **het aantal geplande trainingen in die maand × de prijs**, dus wisselend; in de startmaand de trainingen die nog over zijn.
- Jaarabonnement: 40 trainingen × € 11,50 = € 460 (speler) en 40 × € 13,50 = € 540 (keeper). Start op elk moment en loopt **12 maanden vanaf de start**; geen verrekening bij uitval (daarom de korting). Overstappen van maand naar jaar mag; er wordt niets verrekend, het jaar loopt gewoon vanaf de overstap.
- Losse training (alleen op verzoek, niet communiceren): speler € 16, keeper € 18,50.
- 40 trainingen per seizoen, waarvan twee testdagen tegen hetzelfde tarief; testdagen zichtbaar als testdag.
- Pauzeren alleen **op aanvraag met een reden** (langdurige blessure, bijzondere omstandigheden), goedgekeurd door Grovia; geen incasso tijdens de pauze; de duur in overleg.
- Afdracht per club **per training**, instelbaar per club (rond € 1,50), in plaats van € 20 per cyclus.
Gevolgen voor het model: `tarief` krijgt een abonnementsvorm (`maand`, `jaar`, `los`) en `bedrag_cent` betekent prijs per training; de afdracht wordt een eigen instelling per academie per training; `les` krijgt een soort (`training`, `testdag`). Een wisselend maandbedrag is geen standaardgedrag van Subscriptions; dat onderzoekt GRO-104.

**Aanvulling (2026-12-08, GRO-129):** migratie 0007 voegt `tarief.vorm` toe (`maand`, `jaar`, `los`, standaard `maand`) en neemt de vorm op in de unieke sleutel. `bedrag_cent` en `afdracht_cent` zijn nu per training. De afdracht blijft op de tariefregel staan in plaats van een aparte instelling per academie: zo heeft ook de afdracht een ingangsdatum en historie, en kan hij per soort verschillen als dat ooit nodig is. Vult Grovia overal dezelfde afdracht in, dan is het in de praktijk één bedrag per academie; GRO-123 leest hem per tarief. `les.soort` volgt met GRO-121.

**Gevolgen:** Stap 1 (migratie 0004: `ouder`, `kind`, `academie`, `tarief`, `periode`, `les`) staat; startdata via `python -m app.beheer startdata 2627`. De realisatiepagina noemt nog "per 4 weken" (doc-signal). Een tweede ouder vraagt later een koppeltabel `ouder_kind`. Abonnement, gebeurtenis, betaling en verrekening volgen na GRO-104; de koppeling van de Ixly-tabellen aan `kind` is een eigen stap.

## ADR-024: Beheerapp als één container op Azure Container Apps (FastAPI, React, Azure SQL)
**Datum:** 2026-12-01
**Status:** Geaccepteerd

**Context:** Project 2 (ADR-023) vraagt een beheerapp met database, login met tweestapsverificatie en rollen, in de Azure-omgeving van Max (Grovia heeft geen tenant), binnen 39 uur en met lage maandkosten. De spike GRO-115 zou de stack kiezen; Max koos zelf.

**Beslissing:** Eén container op Azure Container Apps (consumption): FastAPI levert de API en serveert de gebouwde React-app (Vite, TypeScript). Database: Azure SQL Basic met SQLAlchemy en Alembic; migraties draaien bij het starten van de container. Images in Azure Container Registry Basic. De app benadert de database met een managed identity, zonder wachtwoord. Login via Microsoft Entra External ID (een externe tenant onder de tenant van Max) met MFA, via de ingebouwde login van Container Apps; rollen in een tabel in de database. Infra als code in Bicep, uitrol via GitHub Actions. Ontwerp: `docs/superpowers/specs/2026-12-01-beheerapp-basis-design.md`.

**Alternatieven:** *Static Web Apps met Functions* — overbodig naast een container die de frontend zelf kan serveren. *PostgreSQL Flexible Server* — prettiger om mee te werken, maar ± € 13 à 15 per maand tegen ± € 4,50. *Eigen login met TOTP in FastAPI* — meer werk en meer risico dan External ID. *GitHub Container Registry* — gratis, maar Max koos voor alles binnen Azure.

**Gevolgen:** ± € 9 à 10 per maand voor Grovia (SQL en ACR; Container Apps en logging binnen het gratis tegoed). Koude start van enkele seconden na stilte; van 06:00 tot 23:00 houdt een cron-regel één replica warm (± € 3,50 per maand extra, besloten 2 december), 's nachts schaalt de app naar 0. Lokaal en in CI is een SQL Server-container nodig om migraties te testen. De Ixly-data wordt eerst gespiegeld naar de database; de Sheet blijft bron voor de teamindeling. De SQL-server staat open voor verkeer vanuit Azure (firewallregel "Azure-diensten toestaan"); alleen Entra-authenticatie houdt anderen buiten. Een vast uitgaand IP of een private endpoint kan later, als de kosten dat waard zijn. Eén replica, omdat de migraties bij het starten draaien zonder vergrendeling. Bij de eerste uitrol (1 december) nam West Europe geen nieuwe SQL-servers aan; de SQL-server staat daarom in North Europe, de app in West Europe (± 10 ms ertussen). De app haalt het token van zijn managed identity zelf op (azure-identity) en geeft het aan de ODBC-driver, omdat de driver in Container Apps zelf geen identiteit vindt.

---

## ADR-023: Abonnementen via WooCommerce Subscriptions, beheer in een eigen app
**Datum:** 2026-11-26
**Status:** Voorgesteld (voorstel ligt bij Grovia; akkoord op de uren van 19 november, project 2 daarna verhoogd)

**Context:** Grovia verkoopt drie losse cycli per jaar. Na cyclus 1 zakt de inschrijving in, trainers moeten elke cyclus op- of afschalen en een anders getypte kindnaam geeft dubbele inschrijvingen. Grovia wil een doorlopend abonnement per kind, te beginnen met de nieuwe academie SVW (6 maart 2027).

**Beslissing:** Twee projecten. *Project 1 (max 36 uur):* WooCommerce Subscriptions met Mollie (eerste betaling iDEAL, daarna SEPA-incasso per 4 weken), een vast kindprofiel per ouderaccount, één abonnement per kind, Mijn account in Grovia-stijl met pauzeren (met einddatum) en opzeggen, en de bestaande keten die verlengingen herkent. Ouders krijgen de standaardmails van Subscriptions, geen eigen FunnelKit-mails; geen automatische korting op evenementen. *Project 2 (max 39 uur):* een eigen beheerapp op Azure met een database, gevoed door WooCommerce-webhooks en een nachtelijke controle, login met tweestapsverificatie en rollen, dashboard, abonnementen en deelnemers, lessen met automatische verrekening bij uitval, zomerstop en een financieel overzicht met afdracht. De Google Sheet blijft draaien voor cycli, Ixly, teamindeling en MiniMove. Scope per punt in het voorstel (artifact KRU3vzceSKEePA5LL8mSXo).

**Alternatieven:** *Project 2 als beheerpagina's in WordPress (24 uur)* — paste in het eerste akkoord, maar Max koos voor de volledige app en verhoogde het maximum naar het midden van zijn eigen schatting (26–52 uur). *Alles in één keer, inclusief de Sheet uitfaseren* — te groot voor de pilot; kan later een eigen project worden.

**Gevolgen:** Twee kinderen in één bestelling moeten met maatwerk uit elkaar worden gehaald (Subscriptions groepeert ze standaard). Pauze met einddatum en minimale looptijd zijn maatwerk via de Action Scheduler. De testrouter moet SVW en abonnementen zonder `pa_inschrijving` leren herkennen. Extra kosten voor Grovia: licentie Subscriptions (± € 250 per jaar), Azure-hosting van de beheerapp, Mollie-transacties. Meer mail via het Vimexx-account, dat al tegen de verzendlimiet loopt.

---

## ADR-022: Teamindeling per cyclus
**Datum:** 2026-11-02
**Status:** Geaccepteerd (ontwerp besproken met Max; Grovia akkoord met indeling per cyclus)

**Context:** De teamindeling maakte één indeling per seizoen, met iedereen die dit seizoen iets kocht. Grovia traint per cyclus met per cyclus andere kinderen, dus de groepen klopten niet met wie er op het veld staat. Daarnaast heten de groepen C3/C2/C1, wat met de cyclusnamen verward werd.

**Beslissing:** De cycli van een kind komen uit de orderregels van zijn eigen orders (`pa_inschrijving`, gekoppeld op order-ID, seizoenkaart = alle drie). Per segment en per cyclus worden alleen de kinderen van die cyclus over de groepen verdeeld, met dezelfde groepsnamen en aantallen uit Config. De segmenttabbladen houden alle kinderen van het seizoen, met kolom `cycli` en per cyclus `voorgestelde_groep_cN` / `definitieve_groep_cN`; per cyclus komt een overzichtstabblad "Teamindeling cyclus N". Een kind zonder herkenbare cyclus gaat naar "Zonder indeling" (`cyclus onbekend`). Mislukt het ophalen van de orderregels, dan worden de teamwerkboeken die dag niet bijgewerkt. Spec: `docs/superpowers/specs/2026-11-02-teamindeling-per-cyclus-design.md`.

**Alternatieven:** *Alle tabbladen per cyclus (12 segmenttabbladen)* — volledig maar onoverzichtelijk. *Alleen de lopende cyclus* — vraagt startdatums per cyclus en de volgende cyclus is pas zichtbaar als hij begint. *Eén handmatige groep voor alle cycli* — Max koos per cyclus apart.

**Gevolgen:** Stap 6 haalt de orderregels nu vanaf 1 mei op (was 1 juni); MiniMove krijgt nog steeds alleen de regels vanaf 1 juni. Bestaande segmenttabbladen worden bij de eerste run omgezet; een ingevulde `definitieve_groep` gaat naar elke cyclus van dat kind. Het oude tabblad "Teamindeling" wordt niet meer bijgewerkt en mag met de hand weg. Groepsnamen blijven C3/C2/C1 (keuze Max), daarom heten de tabbladen "cyclus N".

---

## ADR-021: Deelnemers-rijen kantelen ook op 1 mei; dubbele rijen samengevoegd
**Datum:** 2026-11-01
**Status:** Geaccepteerd (keuze en samenvoegen besproken met Max)

**Context:** ADR-020 repareerde de guard-tags, maar het tabblad Deelnemers stempelde het seizoen nog met de 1-augustusgrens (`bepaalSeizoen()`). Een kind met een C1-order uit mei-juli had daardoor een 2526-rij; zijn C2-order in oktober maakte een tweede rij in 2627 met `action_type_af = NEE`. De dagelijkse run stuurde voor die rij Action Type-reminders voor een test die al gedaan was, en de teamindeling (die al op 1 mei rekent) zag beide rijen als 2627 en kon het kind twee keer indelen. Telling op 2026-11-01: 31 rijen in 2526, waarvan 30 met een order vanaf 1 mei; 8 kinderen hadden al een tweede rij.

**Beslissing:** Het seizoen van een Deelnemers-rij komt uit `bepaalInschrijfSeizoen()` (1 mei, gelijk aan ADR-014 en ADR-020). Eén rij per kind per seizoen blijft de regel, ook bij meerdere cycli: alle orders staan in `order_ids`. Eenmalig zet `migreerDeelnemersSeizoenMei()` bestaande rijen om en voegt dubbele rijen samen (`herstelSeizoenen()`): gegevens en reminder-schema van de vroegste rij, een test is af als hij in één van beide rijen af is, lege velden aangevuld uit de andere rij, twee verschillende `bedrag_correctie`s worden gemeld in plaats van opgeteld.

**Alternatieven:** *Rijen apart laten staan* — dan moet de 2627-rij de teststatus overnemen en moet de teamindeling het opgeslagen seizoen lezen; meer code, en de oude rij houdt een fout seizoen. *`bepaalSeizoen()` zelf naar 1 mei* — verworpen: MiniMove.gs en stap 6 (Financieel) gebruiken die functie ook en zouden mee verschuiven.

**Gevolgen:** Nog steeds drie grenzen: 1 mei (tags, Deelnemers, teamindeling), 1 juni (Financieel), 1 augustus (alleen nog `bepaalSeizoen()` voor MiniMove en de seizoenkeuze van stap 6). De omweg in `teamSeizoenVanDeelnemer()` (Teams.gs) is nu overbodig maar onschuldig; opruimen hoort bij het nalopen van de teamindeling. Live: Deelnemers.gs en Dagelijks.gs plakken en de migratie direct draaien (handwerk).

---

## ADR-020: Seizoencode van de FunnelKit-tags kantelt op 1 mei
**Datum:** 2026-10-23
**Status:** Geaccepteerd (keuze 1 mei door Claude, Max kan bij review terugzetten)

**Context:** Berry meldde dat een kind dat C1 meedeed bij inschrijving voor C2 een betaalverzoek "omdat je later instroomt" kreeg. De router (`grovia-assessment-router.php`) stuurt bij C2/C3 een Mollie-betaallink als het contact de guard-tag `Assessment{seizoen}_{naam_slug}` mist. `grovia-automations.php` bepaalde dat seizoen met een 1-augustusgrens op de orderdatum, terwijl de C1-voorverkoop voor het nieuwe seizoen in mei-juli loopt. Een C1-order uit juni kreeg daardoor `Assessment2526_…`, de C2-order in oktober zocht `Assessment2627_…` en vond niets. Telling in FunnelKit op 2026-10-23: alle 31 `Assessment2526`-guards zijn aangemaakt in mei-juli 2026, 2 C2-orders zijn al geraakt, 28 kinderen hebben alleen de 2526-guard en zouden bij hun volgende cyclus hetzelfde krijgen. Volgend jaar zou het andersom misgaan: een C1-order uit juni 2027 zou de guard van 2627 vinden en géén nieuwe games krijgen.

**Beslissing:** De seizoencode van de tags (ordertag én guard) kantelt op **1 mei**, Grovia's eigen seizoensomslag die ook de teamindeling gebruikt (ADR-014). De berekening staat in de pure functie `grovia_seizoen_code( $jaar, $maand )` met tests in `tests/php/test_seizoen_code.php` (draaien via Docker, geen PHP op de Mac). Eenmalige reparatie: contacten met alleen een `Assessment2526_X`-guard krijgen de bijbehorende `Assessment2627_X`.

**Alternatieven:** *1 juni, zoals het Financieel-rapport (ADR-009)* — de enige mei-guard zou dan in het oude seizoen blijven; 1 mei dekt de hele voorverkoop. *De router laten accepteren dat ook de guard van het vorige seizoen telt* — verworpen: verbergt de oorzaak en blokkeert dan terecht nieuwe metingen bij terugkeerders in het volgende seizoen.

**Gevolgen:** Het project kent nu drie seizoensgrenzen: 1 mei (tags, teamindeling), 1 juni (Financieel), 1 augustus (`bepaalSeizoen()` in Apps Script, het opgeslagen `seizoen`-veld). De Apps Script-kant leest deze tags niet, dus er verandert daar niets. **Correctie 2026-11-01:** dat laatste klopte niet: het `seizoen`-veld van Deelnemers had hetzelfde probleem en leverde onterechte Action Type-reminders op. Zie ADR-021. Plugin naar v1.8; live via de plugin-editor (handwerk).

---

## ADR-019: Keuze speler/keeper per product via categorie, alleen op de order
**Datum:** 2026-10-08
**Status:** Geaccepteerd

**Context:** Berry wil bij evenementen dat de deelnemer bij aanmelden kiest of hij speler of keeper is. Bij de reguliere cycli en seizoenskaarten zijn speler en keeper aparte producten (rol afgeleid uit de categorie, bijv. "Keeperstraining"); bij evenementen is dat niet zo.

**Beslissing:** Een verplichte radioknop Speler/Keeper op de productpagina, aan te zetten per product door het in de WooCommerce-categorie `keuze-speler-keeper` te zetten (zelfde patroon als de categorie `formulier`). De keuze wordt alleen als orderregelmeta "Speler of keeper" opgeslagen; geen koppeling met de Deelnemers-sheet, Ixly of FunnelKit (Max, 2026-10-08: "puur het kunnen aangeven van speler of keeper").

**Alternatieven:** Twee aparte producten per evenement (zoals bij cycli) — meer beheerwerk voor Berry. Een productattribuut/variatie — zou de prijs- en voorraadlogica raken.

**Gevolgen:** Berry beheert het zelf met één vinkje. De `rol` in Deelnemers blijft categorie-gebaseerd; gaan evenementen ooit door de keten, dan moet `Deelnemers.gs` deze ordermeta lezen. Code: `plugins/hello-elementor-child/functions.php`, blok "GROVIA - Keuze speler of keeper"; live via de Thema bestand editor (geen pipeline).

---

## ADR-018: Verse Ixly-afrondingscheck vlak vóór een reminder, i.p.v. vertrouwen op de Sheet's ixly_af
**Datum:** 2026-09-30
**Status:** Geaccepteerd

**Context:**
Lev Klaver (order 1450, KA) kreeg op 2026-09-26 een automatische reminder met "Ixly staat nog open", terwijl Ixly's eigen `completed_at` al 2026-09-24 aangaf — twee dagen eerder. Onderzoek (systematic-debugging, samen met Max in de live Sheet en het Log-tabblad) sloot de voor de hand liggende oorzaak uit: op dat moment stonden maar ~26 rijen op `ixly_af = NEE`, ruim onder `ixly_batch_per_run` (50), dus geen batch-rotatievertraging — elke openstaande rij werd al dagelijks gecontroleerd. De Ixly-statuscheck (`IxlyStatus.gs` → `ixly-status`) had dus op 25 en 26 september actief gevraagd of Lev klaar was en kreeg kennelijk "nee" terug, terwijl Ixly's eigen `completed_at` achteraf 24-9 aangeeft. De exacte oorzaak (vertraging aan Ixly's kant tussen afronden en opvraagbaar zijn, of een stil gemiste deelopvraging van één van de twee taken) is niet met zekerheid vast te stellen: Application Insights-logs zijn te kortlevend (bestaand, gedocumenteerd probleem, zie doc-signal 2026-08-12) om 25/26 september terug te halen.

**Beslissing:**
In plaats van de exacte historische oorzaak te blijven achterhalen, krijgt `grovia-herinnering` een vangnet: vlak vóór hij een "ixly"-reminder verstuurt, haalt hij zelf de actuele status van de betrokken taken op (`ixly_api.haal_taken_details`, hergebruikt `haal_assignment`/`haal_taak_status`) en past dezelfde afrondingsdefinitie toe (`ixly_api.bepaal_afronding`, verplaatst uit `ixly-status` naar `grovia_shared/ixly_api.py` zodat beide Functions exact dezelfde regel gebruiken). Blijkt bij die verse check alles al afgerond, dan vervalt de Ixly-uitnodiging in de mail stil (zelfde pad als "geen login-urls gevonden") — de Sheet's `ixly_af` wordt niet aangepast, dat blijft het werk van de volgende dagelijkse `ixly-status`-run. `_haal_login_urls` gebruikt voortaan `haal_alle_tokens()` (was: `haal_token()`, één token) omdat de statuscheck per-adviseur-zichtbare `candidate_task`s nodig heeft, niet alleen de org-brede assignment-data.

**Alternatieven overwogen:**
- *Dieper spitten in Azure-logs om de exacte oorzaak te vinden* — verworpen: App Insights-retentie is al eerder onbetrouwbaar gebleken voor dit soort terugkijken; tijd steken in een niet-reproduceerbare eenmalige log-analyse weegt niet op tegen een structureel vangnet dat het gevolg sowieso afdekt, ongeacht de precieze oorzaak.
- *`ixly_batch_per_run` verlagen of de rotatie-sortering aanpassen* — niet van toepassing: de batch was niet verzadigd, dus dit zou het probleem niet hebben opgelost.

**Gevolgen:**
- Eén extra reeks Ixly-aanroepen per verstuurde "ixly"-reminder (token-uitwisseling per adviseur + taakstatus per taak), waar `grovia-herinnering` voorheen alleen de assignment (voor de login_url) opvroeg. Verwaarloosbare extra belasting gezien het lage aantal dagelijkse reminders (`max_mails_per_run`, standaard 25).
- `ixly-status/__init__.py` behoudt `_bepaal_afronding`/`_haal_taken_voor_order`/`AFGERONDE_STATES` als dunne aliassen naar `grovia_shared/ixly_api.py`, zodat bestaande tests en call sites ongewijzigd blijven terwijl de afrondingsdefinitie nu op precies één plek staat.
- Dit lost het Lev Klaver-geval structureel op voor toekomstige gevallen, maar verklaart niet waarom de dagelijkse check het op 25/26 september miste — die vraag blijft open (zie context).

---

## ADR-017: Vierde academie SVW — schoolcode van 3 letters, WhatsApp- en assessment-uitsluiting losgekoppeld
**Datum:** 2026-09-25
**Status:** Geaccepteerd

**Context:**
Een vierde academie (SVW, WooCommerce-categorieslug `svw27-academie`) sluit aan en start met proeftrainingen. Twee bestaande aannames in `grovia-automations.php` bleken daardoor niet meer te kloppen: (1) de schoolcode werd overal gedocumenteerd als exact 2 letters (`KA`/`SU`/`MM`), terwijl SVW er van nature 3 nodig heeft; (2) de categorie `proef-training` zat in één gedeelde uitsluitlijst die zowel de WhatsApp-groepsuitnodiging als de Ixly/Action Type-assessmenttag blokkeerde. Voor SVW moet een proeftraining-deelnemer wél de WhatsApp-uitnodiging krijgen (Max heeft de groepslink al), maar nog geen assessment-uitnodiging — die volgt pas bij een echte inschrijving na de proeftraining.

**Beslissing:**
- Schoolcode is voortaan 2-3 letters (`ARCHITECTURE.md` bijgewerkt); geen enkele plek in de codebase nam een vaste lengte aan, dus dit is een documentatiewijziging zonder coderisico.
- `$uitsluit_categorieen` in `grovia-automations.php` is gesplitst in `$uitsluit_wa_categorieen` (`evenement`) en `$uitsluit_assessment_categorieen` (`evenement`, `proef-training`) — dezelfde constructie die al voor MiniMove bestond (een losse `'MM' === $school_code`-check t.o.v. de assessment-tag, zodat de WhatsApp-trigger onaangeroerd blijft).
- Deze splitsing geldt voor **alle** academies, niet alleen SVW — andere academies geven inmiddels geen proeftrainingen meer, dus dit heeft voor hen geen effect.
- `school_map` (`grovia-automations.php`, `grovia-retroactief.php`) en de `VERENIGINGEN`-arrays (`Dashboard.gs`, `Financieel.gs`) uitgebreid met `SVW`.

**Alternatieven overwogen:**
- *Een losse SVW-only uitzondering bouwen (zoals eerst voorgesteld)* — verworpen: technisch niet mogelijk zonder de WA/assessment-koppeling sowieso los te trekken, en de bredere aanname ("proeftraining ⇒ geen assessment maar wel WhatsApp") is voor élke toekomstige academie inhoudelijk juist, niet SVW-specifiek.

**Gevolgen:**
- Proeftraining-deelnemers bij elke academie triggeren voortaan een WhatsApp-groepsuitnodiging (als de categorie ook `voetbaltraining`/`keeperstraining` bevat) zonder een Ixly/Action Type-uitnodiging te krijgen.
- Live uitrol is handwerk buiten de repo: WooCommerce-categorie is al aangemaakt (`svw27-academie`), `grovia-automations.php` moet nog naar de Thema bestand editor, Config-tabblad D:E moet `svw27-academie → SVW` krijgen, en de FunnelKit-route (trigger `WA_SVW_VT`, groepslink, welkomstmail) is deze sessie door Max ingericht maar nog niet met een testorder geverifieerd.

**Aanvulling 2026-10-15 — FunnelKit-trigger en keepersroute:**
- *Probleem (gemeld door Berry):* niemand die zich aanmeldde voor de SVW-proeftrainingen kreeg de WhatsApp-uitnodiging. De code was in orde: de live `grovia-automations.php` is v1.7 met SVW, en beide producten hebben de juiste categorieën. Oorzaak: in FunnelKit-automation "Groepsapp Uitnodiging" (#6, trigger *Tag is Added*) stond `WA_SVW_VT` niet in de lijst met trigger-tags. De SVW-tak in de automation werd daardoor nooit bereikt.
- *Fix (live, buiten de repo):* `WA_SVW_VT` en `WA_SVW_KT` toegevoegd aan de trigger-tags. Daarnaast een keeperstak gebouwd achter de "Nee"-uitgang van de spelerscheck: `WA_SVW_KT`? → `WAGroep_SVW_KT`? (Ja: einde; Nee: HTTP-request naar `whatsapp-uitnodiging` → tag `WAGroep_SVW_KT` toevoegen → `WA_SVW_KT` verwijderen). De tag `WAGroep_SVW_KT` is daarvoor nieuw aangemaakt.
- *Keepers komen in dezelfde SVW-groep als de spelers* (dezelfde groepslink, gekopieerd van de spelerstak). Komt er een aparte keepersgroep, pas dan het veld `groepslink` aan in de HTTP-stap van de keeperstak.
- *Afwijking van de andere takken:* staat bij een keeper `WAGroep_SVW_KT` er al, dan eindigt de tak zonder `WA_SVW_KT` te verwijderen. De andere takken verwijderen de WA-tag in dat geval wel. Functioneel maakt het geen verschil.
- *Les:* een nieuwe academie vraagt in FunnelKit om drie dingen: de trigger-tags uitbreiden (`WA_<school>_VT` én `_KT`), een tak per type, en de bijbehorende `WAGroep_`-tags. Een tak bouwen zonder de trigger aan te vullen gaat stil mis.

---

## ADR-015: Seizoenskolom in "Ixly Scores" en bedrag_correctie in Deelnemers
**Datum:** 2026-08-22
**Status:** Geaccepteerd

**Context:**
Twee losse constateringen met dezelfde wortel — een sheet die stilzwijgend als sleutelloos of als niet-bron behandeld werd:
1. "Ixly Scores" sleutelde alleen op `naam_slug`. Bij de seizoenswissel (1 mei 2027) zou een terugkerend kind nooit opnieuw bevraagd worden (`kiesTeOphalenIndexen` ziet "heeft al een score") en zou de indeling op de meting van vorig jaar draaien.
2. Het Financieel-rapport leest elke run verse orderregels uit WooCommerce; een handmatig gecorrigeerd bedrag in Deelnemers deed niets ("WooCommerce is niet altijd de waarheid" — Max, 2026-08-22).

**Beslissing:**
- **"Ixly Scores" krijgt een `seizoen`-kolom (vooraan); de sleutel wordt `seizoen|naam_slug`** in `kiesTeOphalenIndexen`, `voegScoresSamen` en `bouwSegmenten`. Het seizoen van een deelnemersrij komt uit het gedeelde `teamSeizoenVanDeelnemer()` (1-meigrens op `uitgenodigd_op`, fallback op het opgeslagen veld) zodat ophalen en indelen nooit uit de pas lopen. Een scorerij zónder seizoen matcht bewust nergens mee. Oude rijen blijven staan als historie; eenmalige migratie `migreerIxlyScoresSeizoen()` stempelt ze met `2627`.
- **Deelnemers krijgt een handmatige kolom `bedrag_correctie` (direct na `bedrag`).** Leeg = WooCommerce telt. Gevuld = het getal is het seizoenstotaal van dat kind; `berekenFinancieel` verdeelt het naar rato van de WooCommerce-bedragen over zijn meetellende orderregels (gelijk verdeeld als die omzet nul is, zoals bij een 100%-kortingscode). `0` is een expliciete correctie naar nul; witruimte of tekst wordt genegeerd. Alleen deelnemersrijen binnen het financiële seizoensvenster (1 juni) tellen, anders zou de rij van vorig seizoen de orders van dit seizoen overrulen. De code schrijft deze kolom nooit.

**Alternatieven overwogen:**
- *Deelnemers-sleutel uitbreiden naar `seizoen|kind|cyclus` en Financieel op Deelnemers laten rekenen* — verworpen: reminders, Ixly-flow, dashboard en teamindeling nemen allemaal één rij per kind per seizoen aan; meerdere rijen per kind zou dubbele reminders en dubbele indeling geven.
- *Correcties op orderregelniveau in een Config-blok (order_id → bedrag)* — verworpen ten gunste van de Deelnemers-kolom: Max corrigeert per kind, niet per orderregel, en de kolom staat naast het automatische `bedrag` ter vergelijking.
- *De bestaande `bedrag`-kolom leidend maken* — verworpen: dan is "handmatig gewijzigd" niet te onderscheiden van "eerste-orderbedrag", en die kolom bevat maar één van mogelijk meerdere orders.

**Gevolgen:**
- Twee handmatige kolommen invoegen in het werkboek (zie TODO), .gs-bestanden opnieuw plakken, migratie één keer draaien.
- Volgend seizoen is er géén handwerk: nieuwe orders → nieuwe Deelnemers-rij → nieuwe Ixly-uitnodiging → nieuwe scorerij met het nieuwe seizoen → verse indeling.
- Handmatige scorerijen van legacy-kinderen gelden alleen voor 2627; speelt zo'n kind volgend seizoen opnieuw, dan wordt het gewoon via de API bevraagd.

**Addendum (2026-08-22) — eigen groepsnamenlijst per segment:**
Kolom 4 van het `AG:AJ`-blok accepteert naast een aantal (getal: de sterkste N namen uit de globale `AE`-lijst, zoals voorheen) nu ook een komma-gescheiden namenlijst, sterk → zwak, met vrije labels: `C3,C2a,C2b,C1` geeft vier groepen, `C2,C1` twee groepen zonder C3-niveau. Een lijst negeert de globale `AE`-lijst volledig; de "meer groepen dan namen"-waarschuwing geldt alleen voor de getal-variant. Wil je twee teams op hetzelfde niveau, geef ze onderscheidende labels (keuze van Max, optie B): identieke labels smelten in het Teamindeling-overzicht samen tot één blok. Bestaande Config met getallen blijft ongewijzigd werken.

**Addendum (2026-08-22) — totaalscore in het Teamindeling-tabblad en leeftijdsgrens per academie:**
Het tabblad "Teamindeling" toont de gewogen totaalscore als derde kolom naast naam en groep, zodat de trainer bij het schuiven ziet hoe dicht kinderen bij elkaar zitten. En de geboortejaargrens is per academie instelbaar via een nieuw Config-blok `AO2:AQ5` (vereniging | rol | geboortejaar) — een override met fallback op de globale grens per rol in `AB:AC`; een leeg blok verandert niets. Bewust een nieuw bereik en geen kolom invoegen in het bestaande blok: dat zou alle Config-bereiken rechts ervan verschuiven.

---

## ADR-016: Datum- en datumachtige kolommen als platte tekst; vangnet-tabblad Geboortedatums
**Datum:** 2026-09-17
**Status:** Geaccepteerd

**Context:**
De kolom `geboortedatum_kind` in Deelnemers liep sinds eind augustus herhaaldelijk leeg. Onderzoek van 2026-09-17 (versiegeschiedenis, uitvoeringslogs, live code) wees uit: de live Apps Script-code is identiek aan de repo en heeft nooit een `WACHTER:`-regel gelogd — elke run begon al met lege cellen. De datums verdwenen **tussen runs door**, tijdens handmatige rij-operaties van Berry en Jeffry (7 sep 16:47, 8 sep 09:24, 8 sep 20:54, 11 sep 08:16 — telkens hele rijen gewijzigd tot en met kolom AG). In dezelfde periode verdwenen ook `team`-waarden die Sheets als datum interpreteert ("14-1"), terwijl tekstwaarden ("JO10-4") bleven staan: het zijn dus **datum-getypeerde cellen** die sneuvelen bij die operaties, niet een schrijffout in het script. De exacte handeling van Berry/Jeffry is niet bekend; dat is een vraag aan hen, geen blokkade voor de oplossing. Max heeft de datums op 2026-09-17 hersteld met `vulGeboortedatumClubTeamVoorBestaandeRijen`.

**Beslissing:**
- `geboortedatum_kind` wordt overal gelezen en geschreven als platte tekst `yyyy-MM-dd`, niet als Date. `Woo.gs` normaliseert de ruwe checkouttekst naar dat formaat (`normaliseerGeboortedatum`); onherkenbare tekst blijft ongewijzigd staan, wordt nooit stil leeg.
- `Sheet.gs` zet vóór `setValues` het kolomformaat op platte tekst (`@`) voor `geboortedatum_kind`, `team` en `order_ids` in Deelnemers (`TEKST_KOLOMMEN`, `tekstKolomIndexen`, `_forceerTekstKolommen`), en `Teams.gs` doet hetzelfde voor `geboortedatum_kind`/`team` in de teamwerkboeken (`_schrijfTabblad`). Dit voorkomt dat Sheets deze kolommen zelf omzet naar datum- of getalcellen.
- Een nieuw verborgen tabblad **Geboortedatums** (`GEBOORTEDATUM_KOLOMMEN`, sleutel `naam_slug`) is de script-eigen bron van waarheid: `werkGeboortedatumsBij` schrijft elke gevulde datum erheen (upsert, nooit gewist), `vulUitGeboortedatums` vult in stap 1 van de dagelijkse run elke lege `geboortedatum_kind` terug uit dat tabblad. Het aantal herstelde cellen wordt gelogd ("VANGNET: N lege geboortedatum(s) teruggezet uit Geboortedatums.") in het runlog en als regel in het Log-tabblad, zodat leeglopen zichtbaar blijft ook als de oorzaak ooit terugkeert.

**Alternatieven overwogen:**
- *Alleen de tabbladbeveiliging aanscherpen* — verworpen: helpt niet als de beveiliging ooit uitgaat of tijdelijk wordt opgeheven, en lost het `team`-probleem in de teamwerkboeken niet op.

**Gevolgen:**
- Cellen tonen voortaan `2017-03-22` in plaats van een opgemaakte datum; bewust, want leesbaar en onafhankelijk van locale-instellingen. `yyyy-MM-dd` sorteert ook als tekst chronologisch.
- Lost tegelijk het bestaande TODO-item over de Nederlandse-getalnotatie-bug van `order_ids` op (dezelfde `@`-forcering).
- Bestaande `team`-cellen die Sheets al vóór deze fix naar een datum had omgezet, worden bij de eerste run teruggezet naar hun originele `d-M`-tekst (`_alsTeamTekst`, Sheet.gs).
- Uitrol is een eenmalige handmatige actie (zie TODO): bestanden plakken, verversen, tabblad "Overzicht" met filterweergaven aanmaken, Deelnemers en Geboortedatums beveiligen, Berry en Jeffry informeren en bevragen over 7/8/11 september.

## ADR-014: Teamindeling — instelbare wegingen, ongewogen leveltellingen, gescheiden voorstel/definitief, apart "Zonder indeling"-tabblad
**Datum:** 2026-08-18
**Status:** Geaccepteerd

**Context:**
De geautomatiseerde teamindeling (zie [design-spec](superpowers/specs/2026-08-18-teamindeling-ixly-scores-design.md)) rekent een gewogen totaalscore uit negen genormeerde Ixly-schalen (2 Blocks, 7 Rally) en deelt daarmee kinderen in groepen in. Vier deelbeslissingen waren nodig over hoe die score tot stand komt en hoe de uitkomst zich verhoudt tot het handwerk van de trainer.

**Beslissing:**
- **De wegingen per schaal staan in Config, niet in code.** Rally levert zeven genormeerde schalen en Blocks maar twee; een ongewogen gemiddelde van alle negen zou Rally daarmee ~78% van de totaalscore laten bepalen, puur als gevolg van hoeveel schalen elke game toevallig heeft — geen inhoudelijke keuze. De klant ("Ruben's formule") heeft bovendien nog geen definitieve formule vastgesteld; de huidige wegingen (1 voor elk van de negen genormeerde schalen) zijn een instelbare, expliciet voorlopige placeholder totdat die formule rond is. Config aanpassen is dan genoeg, geen deploy.
- **De ruwe leveltellingen (`levels_voltooid`, `levels_perfect`) worden getoond maar met gewicht 0 niet meegewogen.** Ze staan niet op de 1-10-schaal van de negen genormeerde `latent`-schalen — aantallen en een genormeerde schaal meemiddelen zou de totaalscore vertekenen zonder dat er een omrekening naar diezelfde schaal bestaat.
- **`voorgestelde_groep` en `definitieve_groep` zijn twee gescheiden kolommen.** De trainer mag de automatische indeling overrulen, en die keuze moet een dagelijkse herberekening overleven — `Teams.gs` leest `definitieve_groep` daarom eerst per `naam_slug` in en zet die na de herberekening terug, matchend op naam, nooit op rijnummer. Zonder deze scheiding zou elke run de trainer stil overschrijven.
- **De teamindeling gaat uitsluitend over het HUIDIGE seizoen, bepaald met de 1-MEIgrens (`bepaalTeamSeizoen()` in `Teams.gs`).** `Deelnemers` is gesleuteld op `seizoen|naam_slug` (één rij per kind per seizoen), terwijl "Ixly Scores" alleen op `naam_slug` sleutelt; zonder seizoensfilter kwam hetzelfde kind twee keer in één segment, werden kinderen van vorig seizoen mee ingedeeld en groeide "Zonder indeling" uit tot een historische ledenlijst van minderjarigen die met trainers gedeeld wordt. Het seizoen van een rij wordt afgeleid uit `uitgenodigd_op`, **niet** uit het opgeslagen `seizoen`-veld: dat veld is door `upsertDeelnemers` met `bepaalSeizoen()` op de orderdatum gestempeld (1 augustus), waardoor een inschrijving van juni/juli het vórige seizoenslabel draagt — precies de lichting die dit seizoen traint. Eerst stond hier de 1-augustusgrens; dat bleek de huidige lichting uit te sluiten en is op 2026-08-18 door Max gecorrigeerd naar 1 mei, de seizoensomslag die Grovia zelf hanteert. `bouwSegmenten()` eist het seizoen als verplicht argument, en kinderen die afvallen worden per seizoen geteld en in het runlog gemeld in plaats van stil weggelaten.
- **Kinderen zonder volledige scoreset (alle negen schalen) of zonder `geboortedatum_kind` belanden in een apart tabblad "Zonder indeling"**, met de reden erbij, in plaats van stil weggefilterd te worden. Een onvolledige set is niet eerlijk vergelijkbaar met een volledige, dus meedoen aan de ranking zou een vertekend beeld geven — maar stil verdwijnen is precies het patroon dat bij de eerdere backfill ("120 orders → 0 rijen") nooit verklaard raakte, en dat risico wilden we hier niet herhalen.

**Alternatieven overwogen:**
- *Vaste wegingen in code* — verworpen: de formule van de klant staat nog niet vast en zal naar verwachting nog wijzigen; een Config-wijziging is dan het juiste niveau, geen codewijziging en deploy.
- *Leveltellingen omrekenen naar een 1-10-schaal en meewegen* — verworpen (nog): er is geen vastgestelde normering voor die omrekening; ze worden voorlopig alleen getoond.
- *Eén kolom voor de groep, direct overschreven door de trainer* — verworpen: een dagelijkse herberekening zou dan elke handmatige correctie stilzwijgend wissen.
- *Onvolledige rijen gewoon overslaan (niet tonen)* — verworpen: dezelfde valkuil als de backfill die nooit verklaard raakte; "Zonder indeling" maakt zichtbaar wie er ontbreekt en waarom.
- *Geen seizoensfilter, of filteren op het opgeslagen `seizoen`-veld* — allebei verworpen: geen filter levert dubbele rijen en een ledenlijst van oud-deelnemers op, en het opgeslagen veld draagt de 1-augustusstempel van de orderdatum, waardoor de juni/juli-inschrijvingen van het lopende seizoen stil buiten de indeling vielen.

**Gevolgen:**
- Vier nieuwe Config-blokken (wegingen, geboortejaargrens per rol, aantal groepen + groepsnamen per segment, werkboek-ID per vereniging) moeten bij livegang handmatig gevuld worden — zie de uitrolstap in `docs/TODO.md`.
- Zodra Ruben's formule vaststaat, is het bijstellen van de Config-wegingen de enige wijziging die nodig is; er hoeft geen code aangepast te worden.
- De groepsnamen in Config staan in volgorde van sterk naar zwak; die volgorde moet bevestigd zijn vóór livegang (open vraag 2 in de design-spec) — een verkeerde volgorde zou de sterkste kinderen in de zwakste groep zetten.

---

## ADR-013: Ixly-statuscontrole probeert alle adviseur-tokens i.p.v. de eerste
**Datum:** 2026-08-12
**Status:** Geaccepteerd

**Context:**
De Ixly-terugkoppeling (`ixly-status`) bleek onbetrouwbaar: sommige kinderen die hun games echt hadden afgerond, bleven in de Sheet op `ixly_af = NEE` staan. Root cause #1 was een aparte statuswaarde-bug (`'completed'` i.p.v. het werkelijke `'finished'`, zie de fix in `ixly-status/__init__.py`). Na die fix bleef een deel van de kinderen ONVERKLAARBAAR wisselend wél/niet oplosbaar — dezelfde `assignment_uuid` gaf de ene keer 200, de andere keer 404 op `GET /candidate_tasks/{uuid}`. Live onderzoek (`managed_organizations/{uuid}`) toonde: de Ixly-organisatie heeft vier `api_user`-adviseurs (Max Rood, Berry Moolenaar, Jeffry Moolenaar, Ruben Mogge), elk met een eigen `access_grant`/token. Een `candidate_task` is alleen zichtbaar voor de adviseur die de betreffende kandidaat "bezit" — met andere adviseur-tokens getest, gaf exact dezelfde taak 404 bij drie van de vier en 200 bij precies één. `haal_token()` (`grovia_shared/ixly_api.py`) pakte altijd de EERSTE `api_user` uit de `included[]`-lijst, en die volgorde is niet gegarandeerd — elke run zag dus een willekeurige deelverzameling kandidaten, de rest leek stil "niet af". Dit verklaarde ook waarom een eerdere aanname ("404 = verouderde/verdwenen referentie", doorgevoerd als Controleren-melding in commit `bc7027e`) fout was: dezelfde referentie loste een moment later gewoon weer op met een ander token. Die aanpak is teruggedraaid (`2f9618d`).

**Beslissing:**
- `haal_taak_status()` probeert bij een 404 op `candidate_task` **alle vier de adviseur-tokens**, niet alleen het eerste, tot de taak oplost of alle tokens uitgeput zijn. Assignments zelf zijn org-breed zichtbaar (200 bij elk token, geverifieerd) — alleen `candidate_tasks` zijn adviseur-gebonden, dus de fix raakt alleen dat ene endpoint.
- Geen poging om de loterij bij de bron te repareren voor bestaande kandidaten: een candidate blijft bij de adviseur die Ixly er destijds toevallig aan toewees. Zie het losse, nog niet geïmplementeerde "Berry als vaste adviseur"-item (`docs/TODO.md`) voor het structureel voorkomen van nieuwe loterij-gevallen (via `user_uuid` meesturen bij het aanmaken van een candidate) — dat lost dit alleen voor NIEUWE kandidaten op, deze ADR blijft dus ook daarna nodig voor de bestaande ~35 rijen.

**Alternatieven overwogen:**
- *Eén vast token afdwingen voor alle bestaande kandidaten* (bijv. altijd Berry's token gebruiken) — verworpen: kandidaten zijn al verspreid aangemaakt onder vier verschillende adviseurs, een vast token zou de meerderheid van de bestaande rijen juist onoplosbaar maken in plaats van juist op te lossen.
- *Alleen Berry als vaste adviseur instellen bij het aanmaken van nieuwe candidates* (de "Berry als vaste adviseur"-fix) zonder de bestaande loterij op te lossen — onvoldoende als enige maatregel: lost niets op voor de ~35 al bestaande kandidaten, die de kern van het huidige betrouwbaarheidsprobleem vormen.

**Gevolgen:**
- Elke Ixly-taakstatuscontrole kan nu tot 4x zoveel HTTP-calls doen per taak (in het slechtste geval, als de eerste drie tokens allemaal 404 geven) — geen probleem gebleken bij de huidige volumes, wel iets om in de gaten te houden als het contactenbestand verder groeit.
- Live geverifieerd op de volledige set van 35 rijen met assignment-uuid's: met alle vier tokens is elke taak vindbaar (0 "niet gevonden"), tegen consequent enkele 404's met alleen het eerste token.
- Nauw verwant aan ADR-008 (Ixly-kandidaat-strategie, `_grovia_ixly_taken`-omweg) — deze ADR beschrijft een aanvullende, later ontdekte beperking van diezelfde constructie.

---

## ADR-012: MiniMove-strippenkaarten — productstructuur, checkout en aanwezigheidsregistratie
**Datum:** 2026-08-05
**Status:** Geaccepteerd

**Context:**
MiniMove verkocht een vaste cyclusprijs (Cyclus 1-4 à € 105, elk de hele cyclus van 8 trainingen). De klant wilde dit vervangen door strippenkaarten (4/6/8 keer, op te maken binnen één cyclus) én wilde kunnen bijhouden wie welke kaart heeft gekocht en wie bij welke training aanwezig was. Drie deelbeslissingen waren nodig: hoe de varianten in WooCommerce staan, wat er met de oude opties gebeurt, en hoe/waar aankopen en aanwezigheid worden vastgelegd.

**Beslissing:**
- **Eén samengestelde `pa_inschrijving`-waarde per combinatie, niet twee losse attributen.** 12 waarden (`cyclus-N-strippenkaart-M-keer`, N=1-4, M=4/6/8) i.p.v. het oorspronkelijk voorgestelde ontwerp met drie losse strippenkaartwaarden zonder cyclus. Gekozen op klantvoorstel: cyclus én aantal staan zo al in de aankoop-slug zelf, zonder dat de cyclus via de orderdatum afgeleid hoeft te worden.
- **De oude opties (Cyclus 1-4 los, Seizoenkaart – inclusief/zonder tenue, MiniMove proeftrainingen) zijn als koopoptie verwijderd** — zowel de variaties als de attribuutwaarden op het product, de onderliggende WooCommerce-termen blijven wel bestaan (gedeeld met Kolping/Schagen). Historische orders met deze slugs blijven wel herkend in de administratie (zie hieronder), want kinderen die ze eerder kochten trainen deze cyclus nog gewoon mee.
- **De maatvelden (shirt/broekje/sokken) zijn zichtbaar bij een tenue- of strippenkaart-aankoop, maar niet verplicht.** Eerst wél verplicht gemaakt (shirt+broekje) met een rood sterretje, dezelfde dag weer teruggedraaid: een kind dat via een eerdere cyclus al een tenue heeft ontvangen hoeft niet opnieuw maten door te geven.
- **Nieuwe Sheets-administratie, twee tabbladen in het bestaande "Grovia Deelnemers"-werkboek** (niet een apart werkboek): "MiniMove Deelnemers" (één rij per kind per cyclus, automatisch gevuld als nieuwe stap in de dagelijkse run, hergebruikt de orderregels die Stap 6/Financieel al ophaalt — geen extra WooCommerce-aanroep) en "MiniMove Aanwezigheid" (4 blokken onder elkaar met de echte trainingsdata als kolomkop, handmatig afgevinkt door de trainer na elke training). Aankooptype wordt puur via patroonherkenning op de slug bepaald (regex), niet via een Config-mappingtabel — robuuster tegen toekomstige wijzigingen.
- **De trainer krijgt voorlopig volledige toegang tot het hele werkboek** (dus ook Kolping/Schagen-gegevens en het Financieel-rapport) — expliciete, bewuste keuze omdat de trainer mede-eigenaar is; toegang beperken kan later alsnog als dat nodig blijkt.
- **Formules i.p.v. berekende waarden voor "gebruikt"/"over"** in het aanwezigheidstabblad (`=COUNTIF(...)`/`=gekocht-gebruikt`), zodat een aanvinkactie van de trainer meteen zichtbaar is zonder op de volgende dagelijkse run te wachten.

**Alternatieven overwogen:**
- *Drie losse strippenkaartwaarden zonder cyclus, cyclus afleiden uit de orderdatum* (oorspronkelijke aanbeveling) — verworpen op klantvoorstel; de samengestelde slug is expliciet en heeft geen kalenderlogica nodig om de cyclus te bepalen.
- *Eén aanwezigheidstabblad per cyclus (4 tabbladen)* i.p.v. 4 blokken in één tabblad — verworpen: te veel tabbladen voor het verwachte aantal aanmeldingen (geen duizenden).
- *Rode sterretjes + verplichte maatvelden houden* (zoals Vereniging/Team bij Kolping/Schagen) — verworpen na heroverweging: goed patroon in het algemeen, maar hier onjuist omdat een kind al een tenue kan hebben van een eerdere cyclus.

**Gevolgen:**
- De dagelijkse run heeft nu 7 stappen i.p.v. 6; Stap 7 (MiniMove) draait in zijn eigen try/catch en blokkeert Financieel (Stap 6) niet, en andersom.
- Geen deploy-pipeline voor Apps Script: `MiniMove.gs` (nieuw) en de wijzigingen in `Config.gs`/`Sheet.gs`/`Dagelijks.gs` moeten handmatig in de Apps Script-editor geplakt worden, en de twee nieuwe tabbladen + het Config-kalenderblokje (kolommen O:W, cyclus 1-4 in kolom O) moeten eenmalig handmatig aangemaakt worden.
- **`setFormula()` in Apps Script vereist het juiste argument-scheidingsteken voor de locale van het werkboek** (`;` i.p.v. `,` bij een Nederlandstalig werkboek) — anders geeft Sheets een `#ERROR!`. Ontdekt tijdens het live opzetten; de code bepaalt dit nu zelf via `SpreadsheetApp.getSpreadsheetLocale()`.
- De collapsible checkout-weergave en het maatuitvraag-mechanisme blijven, zoals eerder al het geval, buiten deze git-repo (child-theme `functions.php`, Weergave → Thema bestand editor) — niet via een deploy te volgen, alleen via dit ADR en het strippenkaartplan.
- Een terugkerende WAF-403 op de WooCommerce REST API (twee volledige orders-ophalingen kort na elkaar binnen één run) is verzacht met een retry-met-backoff, een herkenbare User-Agent en pauzes tussen aanroepen in `Woo.gs` — een blijvende oplossing (whitelisting) ligt bij de hostingpartij; supportticket opgesteld, nog niet verstuurd.

---

## ADR-011: Toestemmingsverklaring verbatim op een handmatig beheerde WP-pagina
**Datum:** 2026-08-04
**Status:** Geaccepteerd

**Context:**
De checkout toont sinds 2026-07-28 een toestemmingsvinkje dat linkt naar `/toestemming-fysieke-intakes/` — een pagina die nooit is aangemaakt en dus 404 gaf, omdat de inhoud van de klant moest komen. Op 2026-08-04 leverde Grovia de definitieve, door Berry en SMC Dijk en Waard goedgekeurde toestemmingsverklaring aan. Twee vragen: hoe verwerken we die tekst, en waar leeft de pagina?

**Beslissing:**
- **De tekst wordt verbatim overgenomen**, alleen omgezet naar HTML-koppen en -lijsten. Het is een toestemmingsverklaring waarop een derde partij bij de zorgverzekeraar declareert; elke herformulering is juridisch een nieuwe tekst en moet opnieuw langs beide partijen. Drie bewuste afwijkingen, gedocumenteerd in het bestand zelf: een zelfverwijzende zin over de aanmeldpagina is weggelaten, het contactblok van Grovia is ingekort (adres en site staan al in de sitefooter), en er is een sectie "Toestemming intrekken" toegevoegd die niet in de verklaring staat maar onder de AVG wel benoemd moet worden.
- **De vinkje-tekst in de plugin volgt de verklaring letterlijk.** Die verklaring benoemt exact met welke tekst het hokje wordt aangevinkt; de live tekst week daarvan af. `name`, `id` en de order-meta-sleutels blijven ongemoeid, dus bestaande orders zijn niet geraakt.
- **De pagina blijft een handmatig beheerde WordPress-pagina**, niet iets dat de plugin zelf serveert. De content staat als kale body-HTML in `plugins/grovia-fysio-toestemming/infopagina.html` en wordt in de WP-editor geplakt.
- **De opmaak zit in datzelfde bestand**, in een `<style>` gescoped op `.grovia-verklaring`. Niet de oorspronkelijke bedoeling — zie Gevolgen.

**Alternatieven overwogen:**
- *Een webversie schrijven op basis van de verklaring* — verworpen: leest prettiger, maar je verliest de goedgekeurde formulering en heropent de akkoordronde bij twee partijen.
- *De plugin de pagina laten serveren via een eigen route* — verworpen: elke tekstwijziging wordt dan een deploy en de klant kan er zelf niet bij. Voor een juridische tekst die de klant beheert is dat de verkeerde kant op.
- *De intrekprocedure zelf formuleren* — verworpen: de bewaring van al gedeelde gegevens is de wettelijke bewaarplicht van SMC als zorgverlener. We verwijzen naar hun eigen privacyverklaring in plaats van het te beschrijven.
- *De tekst als Breakdance Rich Text-element invoeren* i.p.v. een Code/HTML-blok — nog steeds een optie: dat laat de typografie wél erven, maar haalt de content uit één plakbaar blok.

**Gevolgen:**
- Het bestand in git is de bron, niet de spiegel: de tekst in WordPress kan ervan gaan afwijken zonder dat iets dat signaleert.
- **De aanname dat het sitethema de opmaak zou verzorgen bleek onjuist.** Een Code/HTML-blok in Breakdance rendert rauwe HTML zonder de typografie-instellingen die de builder op zijn eigen tekstelementen zet. Daardoor staat de tekstkleur nu hardgecodeerd op `#fff` in het contentbestand in plaats van mee te bewegen met de thema-instellingen. Kleuren volgen het sitethema (`#171A09` / `#FF5C00`), net als de pop-up in de plugin al deed.
- **De `<h1>` staat in de content, niet in het template.** Het titel-element van het template viel achter de sticky header; dat staat op deze pagina uit. Voordeel: de afstand is beheersbaar vanuit hetzelfde bestand en de pagina houdt precies één `<h1>`.
- Drie plekken zijn nu juridisch aan elkaar gekoppeld: de verklaring, `infopagina.html` en de vinkje-tekst in de plugin. Wijzigt één, dan moeten de andere twee mee. Staat als waarschuwing in de docblock boven `grovia_fysio_render_vinkje`.
- De WordPress-plugins hebben geen deploy-pipeline: de wijziging is pas live na een handmatige upload.

---

## ADR-010: `reminder_anker` als apart schema-ankerveld i.p.v. `uitgenodigd_op` herschrijven
**Datum:** 2026-08-04
**Status:** Geaccepteerd

**Context:**
De reminder-drempels (`config.reminder_dagen`, cumulatieve dagen) werden altijd geteld vanaf `uitgenodigd_op`. Voor rijen waarvan de uitnodiging weken oud is zijn álle drempels al gepasseerd: zo'n rij vuurt dan elke twee dagen een reminder af (alleen geremd door het 1-dagsvenster) tot het maximum bereikt is — ~5 mails in 9 dagen. Dat gebeurt ongeacht wat `reminders_verzonden` op staat, dus de teller handmatig op 1 zetten lost het niet op. Nodig was een manier om het schema per rij bewust te herstarten.

**Beslissing:**
- Nieuwe kolom `reminder_anker` in het Deelnemers-tabblad. Leeg = val terug op `uitgenodigd_op` (nieuwe deelnemers werken dus ongewijzigd); gevuld = tel de drempels vanaf die datum.
- `uitgenodigd_op` blijft ongemoeid als brondata. Die kolom wordt ook gebruikt door het Dashboard (doorlooptijdstatistieken, "dagen open") en door `_sindsDatum` (het WooCommerce-sync-venster); overschrijven zou rapportage én ordersynchronisatie vervuilen.
- De `config.startdatum`-grens vergelijkt vanaf nu het **anker**, niet `uitgenodigd_op`: een bewust herstart schema is een expliciete opt-in voor die rij, ook al ligt de oorspronkelijke uitnodiging vóór de startdatum.

**Alternatieven overwogen:**
- *`uitgenodigd_op` rebasen naar een recente datum* — verworpen: corrumpeert Dashboard-doorlooptijden en het sync-venster.
- *Drempels herinterpreteren als tussenpozen sinds `laatste_reminder_op`* — verworpen: geeft voor het gelukkige pad exact hetzelfde schema, maar verandert de semantiek voor élke rij en maakt het lastiger te voorspellen wanneer iemand klaar is met de reeks.

**Gevolgen:**
- Een rij met een gevuld anker is zichtbaar "handmatig bijgestuurd" — dat is expliciet en controleerbaar in de sheet.
- De startdatum-grens is nu een grens op het anker, niet op de uitnodiging. Wie de achterstand alsnog wil uitsluiten moet de startdatum boven de ankerdatum zetten, niet boven de uitnodigingsdatum.
- Eenmalig toegepast op de ~27 backlog-rijen (anker 2026-07-31, teller 1), zodat de handmatige reminder van 2026-08-03 als reminder #1 op drempeldag 3 geldt.

---

## ADR-009: Financieel-rapport op orderregelniveau met eigen seizoensgrens (1 juni)
**Datum:** 2026-08-04
**Status:** Geaccepteerd

**Context:**
De klant vroeg om afdracht-rapportage per vereniging × cyclus (€20 per deelnemer per cyclus, excl. btw), met omzet incl./excl. btw en aparte tellingen voor keepers/spelers via cyclusproduct dan wel seizoenkaart. Twee problemen met de bestaande datastructuur: (1) het Deelnemers-tabblad bewaart per kind alleen product/bedrag van de **eerste** order, dus een kind dat losse orders voor cyclus 1 én cyclus 2 plaatst zou maar in één cyclus meetellen; (2) `bepaalSeizoen()` kantelt op 1 augustus, terwijl cyclusverkoop voor het nieuwe seizoen al in juni/juli begint — die vroege orders zouden dan bij het vórige seizoen worden opgeteld.

**Beslissing:**
- Het Financieel-rapport rekent op **orderregelniveau** (`haalOrderRegels` in `Woo.gs`), niet op de samengevatte Deelnemers-rij. Losse cyclusaankopen door hetzelfde kind tellen daardoor in elke betreffende cyclus mee.
- `Financieel.gs` gebruikt een **eigen seizoensgrens van 1 juni t/m 1 juni**, volledig los van `bepaalSeizoen()`'s 1-augustusgrens. Het bestand roept `bepaalSeizoen()` nergens aan; de twee seizoensbegrippen bestaan bewust naast elkaar.
- Cyclus/seizoenkaart wordt bepaald uit de variatie-attribuutmeta **`pa_inschrijving`** (ruwe slug, bijv. `cyclus-1`), vertaald via de al bestaande maar tot nu toe ongebruikte `mapping.fases` in het Config-tabblad (G:H).
- Een seizoenkaart telt in alle drie de cycli mee als deelnemer; de omzet wordt door 3 gedeeld over de cycli. Btw vast op 9%.

**Alternatieven overwogen:**
- *Rekenen vanuit het Deelnemers-tabblad* — verworpen om reden (1) hierboven; de samenvatting per kind is fundamenteel ongeschikt voor cyclus-rapportage.
- *Cyclus als productcategorie behandelen* (eerste aanname) — onjuist gebleken: het zijn WooCommerce-**variaties**, geen categorieën, en de API-sleutel is `pa_inschrijving` met de slug als waarde, niet het zichtbare label.
- *`bepaalSeizoen()` naar 1 juni verschuiven* — verworpen: dat zou de seizoenindeling van het hele Deelnemers-tabblad en de reminder-administratie retroactief verschuiven.

**Gevolgen:**
- Twee verschillende seizoensdefinities in één codebase (1 juni voor financiën, 1 augustus voor deelnemersadministratie). Bewust en gedocumenteerd in beide bestanden, maar wél een valkuil bij toekomstige wijzigingen.
- Het Financieel-tabblad is een puur afgeleid, read-only rapport: Stap 6 van `dagelijkseRun` overschrijft het volledig, onafhankelijk van `dataBetrouwbaar`.
- `mapping.fases` is nu functioneel in gebruik; wijzigingen in de WooCommerce-variatieslugs vereisen een Config-aanpassing, geen codewijziging.

---

## ADR-008: Assignment-uuid bewaren als WooCommerce order-meta i.p.v. Ixly-lijst-endpoint
**Datum:** 2026-08-01
**Status:** Geaccepteerd

**Context:**
De Ixly-voltooiingscontrole (`ixly-status`) en de game-links in reminder-mails (`grovia-herinnering`) bleken altijd leeg/kapot: beide gingen ervan uit dat een candidate's assignments op te vragen zijn via een lijst-endpoint (`GET /assignments?candidate_uuid=...`). Bevestigd tegen `swagger.yaml`: dat endpoint bestaat niet publiek — alleen `POST /assignments` (aanmaken) en `GET /assignments/{uuid}` (één assignment via zijn eigen uuid) zijn gedocumenteerd. Dit brak stilletjes zowel de voltooiingscontrole als de game-links sinds de eerste implementatie.

**Beslissing:**
- `ixly-aanmelding` bewaart bij het aanmaken van assignments het paar `naam:assignment_uuid` per taak als WooCommerce order-meta (`_grovia_ixly_taken`), via een aparte, schrijfbare WooCommerce-sleutel (least-privilege: apart van Apps Script's bestaande alleen-lezen sleutel).
- `ixly-status` en `grovia-herinnering` gebruiken die bewaarde uuid's om per taak `GET /assignments/{uuid}` te bevragen — het enige endpoint dat wél werkt.
- Bestaande kandidaten van vóór deze fix (~31 rijen) worden **niet** met terugwerkende kracht bijgewerkt (Optie A) — er bestaat geen manier om hun assignment-uuid's achteraf op te halen (zelfde ontbrekende endpoint), dus die blijven op handmatige Ixly-controle staan.
- De Google Sheet (`ixly_taken`-kolom) en de reminder-logica sluiten rijen zonder bewaarde uuid's expliciet uit van automatische Ixly-verwerking, in plaats van te falen op een lege lijst.

**Gevolgen:**
- `code` (het WooCommerce order-ID) is gedegradeerd van functionele opzoeksleutel naar echo-sleutel — de assignment-uuid's dragen nu de betekenis. Dit maakt de Ixly-status-check ongevoelig voor een bekende, aparte `order_ids`-notatiebug in de sheet.
- Nieuw faalpunt ontdekt en opgelost tijdens livegang: de hosting van grovia.nl blokkeert schrijfverzoeken met de standaard `requests`-User-Agent (WAF-regel) — opgelost met een expliciete, eigen User-Agent-header op die ene aanroep.
- `grovia_shared.ixly_api.zoek_candidate`/`haal_assignments` (het kapotte lijst-pad) zijn na deze fix ongebruikt maar niet verwijderd — opruimen staat niet in scope van deze ADR.

---

## ADR-007: Fysio-toestemming als aparte plugin met opt-in productcategorie
**Datum:** 2026-07-28
**Status:** Geaccepteerd

**Context:** De fysiopraktijk vereist expliciete, vrijwillige toestemming van ouders voor fysieke intakes/behandelingen en declaratie bij de zorgverzekeraar. De conditie (welke producten) moet door de klant zelf beheersbaar zijn zonder code-wijziging.

**Beslissing:** (1) Eigen standalone plugin `grovia-fysio-toestemming` i.p.v. uitbreiding van `grovia-automations` — losse verantwoordelijkheid, los te (de)activeren. (2) Opt-in via productcategorie `toestemming-vereist` i.p.v. een uitsluitlijst — nieuwe producten krijgen het vinkje nooit per ongeluk en Berry stuurt het zelf in WooCommerce. (3) Order-meta-semantiek: afwezig = niet van toepassing, `nee` = bewust geweigerd — dit onderscheid is relevant voor de fysiopraktijk.

**Alternatieven overwogen:** uitsluitlijst op categorie (zoals `grovia-automations` doet) — verworpen omdat elk nieuw product dan stilzwijgend het vinkje krijgt; kant-en-klare checkout-field-plugin — verworpen (geen conditionele weergave + pop-up zonder betaalde versie, extra afhankelijkheid).

**Gevolgen:** Eén extra plugin om te deployen. De categorie moet per product bewust worden toegekend (nu alleen Zomerspektakel Kolping). Checkout-velden in fragmenten moeten `$_POST['post_data']` parsen om AJAX-refreshes te overleven (geldt ook voor toekomstige velden).

## ADR-006: Apart prepaid nummer voor WhatsApp Business API
**Datum:** 2026-06-02
**Status:** Geaccepteerd

**Context:**
Bij het koppelen van het bestaande Grovia WhatsApp Business-nummer aan de Meta Cloud API bleek dat dit een verplichte migratie vereist: het nummer verlaat de WhatsApp Business App en is daarna alleen nog via de API te gebruiken. Grovia gebruikt het bestaande nummer actief voor groepsbeheer (aanmaken/beheren van WhatsApp-groepen), wat verloren zou gaan.

**Beslissing:**
Een apart prepaid telefoonnummer (nieuwe SIM, ~€5 eenmalig via Lebara/Lycamobile) wordt gekoppeld aan de Meta Cloud API. Het bestaande Grovia-nummer blijft in de WhatsApp Business App voor dagelijks gebruik en groepsbeheer. De geautomatiseerde uitnodigingen worden verzonden vanuit het prepaid nummer.

**Gevolgen:**
- Klanten ontvangen WhatsApp-berichten van een onbekend nummer (niet het vertrouwde Grovia-nummer)
- Grovia behoudt volledige controle over het bestaande nummer en alle groepen
- Prepaid SIM is eenmalig nodig voor de verificatiestap — daarna op te bergen
- De groepsuitnodigingslink (uit de WhatsApp Business App) wordt meegestuurd via de API als template-parameter

---

## ADR-005: PHP maakt directe Azure Function calls — geen FunnelKit HTTP Request stappen
**Datum:** 2026-05-19
**Status:** Geaccepteerd

**Context:**
De originele architectuur gebruikte FunnelKit HTTP Request-stappen om data door te sturen naar Azure Functions. Dit vereiste dat merge tags (naam_kind, order_id) beschikbaar waren in de FunnelKit-flow, wat complex te configureren was en de flow-configuratie fragiel maakte. Bovendien was het onduidelijk of FunnelKit `tag_name` als dynamic trigger context beschikbaar stelde in HTTP Request-stappen.

**Beslissing:**
`grovia_assessment_router` (PHP, WordPress) roept de Azure Functions **direct** aan via `wp_remote_post()`. FunnelKit hoeft alleen te triggeren (Tag Added) en de Custom Callback aan te roepen. De PHP-code leest alle benodigde data zelf op via `wc_get_order($order_id)` — de `order_id` is ingebed in het tagformaat als laatste numeriek segment.

Tagformaat: `{school}{fase}{seizoen}_{naam_slug}_{order_id}` (bijv. `SUC22526_freddie-rood_935`)

**Gevolgen:**
- FunnelKit-flows zijn minimaal: trigger + één Custom Callback-stap, geen configuratie van payloads of merge tags
- `StuurAssessment` en `StuurBetaallink` tags zijn overbodig geworden
- PHP heeft directe WooCommerce-databasetoegang (geen API-call nodig voor orderdata)
- Nieuwe scholen/fases toevoegen = alleen PHP aanpassen, geen FunnelKit-configuratie
- Azure Function URLs (incl. functie-sleutels) moeten als WordPress-constanten in `wp-config.php` worden gezet

---

## ADR-004: Ixly kandidaat-strategie — kind als candidate, order_id als api_identifier
**Datum:** 2026-05-19
**Status:** Geaccepteerd

**Context:**
Ouders kopen assessments voor kinderen, soms meerdere kinderen met hetzelfde ouder-e-mailadres. Ixly bevestigde (Jan-Willem, mei 2026) dat het `api_identifier`-veld de unieke sleutel is per candidate. E-mail is geen verplicht veld op candidates en wordt in een toekomstige API-versie geweigerd. Jan-Willem bevestigde (19 mei 2026) dat er geen loginomgeving is — elke assignment levert een directe link op waarmee het assessment gestart kan worden.

**Beslissing:**
- `api_identifier` = `order_id` (uniek per WooCommerce-bestelling)
- Candidate aangemaakt op naam van het kind (`kind_voornaam`, `kind_achternaam`)
- E-mailveld op candidate tijdelijk ingevuld met ouder-e-mail (voor nu, per advies Jan-Willem)
- Elke assignment heeft een eigen `login_url` — uitnodigings-e-mail bevat één link per game
- Uitnodigings-e-mail gaat naar ouder-e-mailadres, geadresseerd aan het kind

**Gevolgen:**
- Twee kinderen van dezelfde ouder → twee losse candidates, elk met eigen assignments en links
- Duplicate guard toegevoegd: bestaande assignments worden niet opnieuw aangemaakt
- `_maak_assignments_aan_met_guard` retourneert lijst met `login_url` per item (niet één gedeelde URL)

---

## ADR-003: GitHub Secrets als secrets-beheer voor Azure
**Datum:** 2026-04-30
**Status:** Geaccepteerd

**Context:** Azure Function App heeft omgevingsvariabelen nodig (Mollie, SMTP, Ixly). Deze mogen niet in code of in de Azure Portal handmatig worden beheerd.

**Beslissing:** Alle secrets worden opgeslagen als GitHub Secrets en via de deploy workflow (`az functionapp config appsettings set`) in Azure gezet bij elke deployment.

**Gevolgen:** Eén plek voor secrets (GitHub). `GROVIA_DEBUG_EMAIL` staat bewust niet in de workflow — alleen lokaal in `.env` voor testdoeleinden.

---

## ADR-002: Mollie Payment Links API voor betaallinks
**Datum:** 2026-04-30  
**Status:** Geaccepteerd (bijgewerkt 2026-05-17)

**Context:** Workflow 3B vereist een betaallink die per e-mail verstuurd wordt. De Mollie Payments API geeft een checkout-URL die binnen ~15 minuten verloopt — ongeschikt voor e-mail.

**Beslissing:** Gebruik de Mollie Payment Links API (`POST /v2/payment-links`). Betaallink verloopt niet automatisch, hosted door Mollie, geen SDK nodig (puur `requests`).

**Gevolgen:** Geen extra dependency. `MOLLIE_WEBHOOK_URL` is optioneel — wordt gebruikt voor de feedback loop naar FunnelKit na geslaagde betaling.

**Addendum (2026-05-17) — metadata niet ondersteund op Payment Links:**  
De `/v2/payment-links` endpoint ondersteunt het `metadata`-veld **niet** (geeft 422: `"Non-existent body parameter"`). Dit staat in contrast met de reguliere Payments API die metadata wél ondersteunt. Klantidentificatie (email, wc_klant_id) wordt daarom ingebed als query params in de `webhookUrl`: `.../mollie-webhook?email=...&wc_klant_id=...`. Mollie behoudt deze query params bij het aanroepen van de webhook. Payment-objecten aangemaakt via payment links hebben `metadata: null`.

**Addendum (2026-05-17) — Mollie stuurt `pl_` ID voor payment links:**  
Geverifieerd in productie: de webhook voor een payment link ontvangt `id=pl_xxxxx` (payment link ID), niet `id=tr_xxxxx` (transactie ID). Om de betaalstatus te verifiëren moet `/v2/payment-links/{pl_id}/payments` worden aangeroepen. De `mollie-webhook` function handelt beide gevallen af: `pl_` via de payment-links endpoint, `tr_` direct via `/v2/payments/{id}`.

---

## ADR-001: API-sleutels via wp-config.php
**Datum:** 2026-04-28
**Status:** Geaccepteerd

**Context:** De FunnelKit REST API-sleutel wordt gebruikt in beide WordPress-plugins. Hardcoding in plugincode is een veiligheidsrisico en verstoort versiebeheer.

**Beslissing:** Secrets worden gedefinieerd in `wp-config.php` via `define()`, buiten de pluginbestanden. De plugins lezen de constante op via `GROVIA_FUNNELKIT_API_KEY`.

**Gevolgen:** Sleutels staan nooit in git. `wp-config.php` valt buiten de repo. Bij deployments moet de sleutel handmatig in `wp-config.php` worden gezet op de server.

### Addendum ADR-012 (2026-09-23) — maatvelden verplicht bij de voetbalscholen, niet bij MiniMove

Max, 2026-09-23: de maatvelden shirt/broekje/sokken worden **verplicht** bij Kolping, Schagen en
toekomstige voetbalscholen zodra de variatie "inclusief tenue" is (slug bevat `tenue`, niet `zonder`).
MiniMove blijft optioneel: een kind kan al een tenue hebben van een eerdere cyclus (oorspronkelijke
reden uit ADR-012). Onderscheid via productcategorie `minimove`. Tegelijk zijn de maatlijsten per
product gesplitst: MiniMove 98–152, voetbalscholen 98–164 plus S–XXL. Code:
`plugins/hello-elementor-child/functions.php`, blok 3 en 4; live in wp-admin (geen pipeline).
