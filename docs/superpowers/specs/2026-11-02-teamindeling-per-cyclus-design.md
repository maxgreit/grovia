# Teamindeling per cyclus — ontwerp

**Datum:** 2026-11-02 · **Classificatie:** Bounded (uitbreiding van de bestaande teamindeling, ADR-015) · **Besluit:** ADR-022

## Probleem

De teamindeling (Teams.gs, stap 8 van de dagelijkse run) maakt per vereniging één indeling voor het hele seizoen. Iedereen die dit seizoen iets kocht telt mee, ook een kind dat alleen C1 had. Grovia traint per cyclus (C1, C2, C3), met per cyclus andere kinderen, dus de groepen op papier kloppen niet met wie er op het veld staat. Grovia heeft ingestemd met een indeling per cyclus (2026-11-02).

## Gedrag

**Welke cycli heeft een kind.** Stap 6 haalt de orderregels van het seizoen al op; elke regel heeft `pa_inschrijving` (`cyclus-1`, `cyclus-2`, `cyclus-3`, of een seizoenkaart). Een Deelnemers-rij heeft zijn `order_ids`. De cycli van een kind zijn de inschrijvingen van de regels van zijn eigen orders, vertaald met `bepaalInschrijvingType()` (Financieel.gs); een seizoenkaart geldt voor C1, C2 en C3. Koppelen gebeurt op order-ID, niet op naam, zodat een anders gespelde naam niet uitmaakt.

**Indeling.** Rangschikking en leeftijd/rol-segmenten blijven zoals ze zijn. Per segment en per cyclus worden de kinderen van die cyclus over de groepen verdeeld, met dezelfde groepsnamen (Config `AE`) en hetzelfde aantal groepen per segment (Config `AG:AJ`) als nu. Een kind zonder herkenbare cyclus gaat naar "Zonder indeling" met reden `cyclus onbekend`.

**Werkboek per vereniging.**

| Tabblad | Inhoud |
|---|---|
| Jong voetbal, Oud voetbal, Jong keeper, Oud keeper | Alle kinderen van het seizoen in dat segment, met scores en ranking zoals nu. Nieuw: kolom `cycli` (bijv. `C1,C2`) en per cyclus `voorgestelde_groep_c1` / `definitieve_groep_c1` (idem c2, c3). Een cyclus die het kind niet heeft blijft leeg. |
| Teamindeling cyclus 1, 2, 3 | Leesbaar overzicht per cyclus, zelfde vorm als het huidige tabblad "Teamindeling": per segment de namen per groep met totaalscore. Elke run opnieuw opgebouwd. |
| Zonder indeling | Zoals nu, plus reden `cyclus onbekend`. |

De tabbladnamen zeggen "cyclus 1" en niet "C1", omdat de groepen zelf C3/C2/C1 heten (Config `AE`, door Max zo gehouden).

**Handmatige groep per cyclus.** De trainer vult `definitieve_groep_cN` in het segmenttabblad; die waarde blijft per kind (`naam_slug`) en per cyclus bewaard, zoals `definitieve_groep` nu. Een waarde voor een cyclus die het kind niet (meer) heeft, vervalt.

**Overgang.** Staat een segmenttabblad nog in de oude vorm (kolom `definitieve_groep`), dan leest het script die vorm, neemt een ingevulde `definitieve_groep` over in elke cyclus van dat kind, en schrijft het tabblad in de nieuwe vorm. Het oude tabblad "Teamindeling" wordt niet meer bijgewerkt; Max of Berry verwijdert het.

**Orderregels vanaf 1 mei.** Stap 6 haalt de regels nu vanaf 1 juni op (Financieel). De teamindeling heeft ook de mei-orders nodig, dus de ophaling begint bij de vroegste van beide datums. Financieel filtert al op zijn eigen venster; MiniMove (stap 7) krijgt alleen de regels vanaf 1 juni, zoals nu, zodat daar niets verschuift.

**Als de orderregels ontbreken.** Mislukt stap 6, dan zijn de cycli onbekend. Stap 8 werkt dan de teamwerkboeken niet bij (wel de scores) en meldt dat in het runlog, in plaats van iedereen naar "Zonder indeling" te schuiven.

## Consequenties

- Drie extra tabbladen per werkboek; het oude tabblad "Teamindeling" blijft staan tot iemand het verwijdert.
- De segmenttabbladen worden breder (6 groepskolommen in plaats van 2).
- Stap 6 haalt een maand meer orders op (mei); dat is een handvol orders.
- `teamSeizoenVanDeelnemer()` blijft voorlopig: na de migratie van ADR-021 is hij overbodig maar onschuldig.

## Aannames en defaults

- V1 (vorm): één overzicht per cyclus + segmenttabbladen met een kolom `cycli` — akkoord Max.
- V2 (handmatige groep): per cyclus apart — Max. Uitgewerkt als drie kolommenparen in hetzelfde segmenttabblad (Claude); terug te draaien naar één kolom door `definitieve_groep_cN` weer samen te voegen.
- V3 (groepsnamen): C3/C2/C1 blijven — Max. Daarom heten de overzichtstabbladen "cyclus N".
- V4 (onbekende cyclus): naar "Zonder indeling" — akkoord Max.
- V5 (aantal groepen): zelfde instelling voor elke cyclus — Max.
- Overgang van de oude `definitieve_groep` naar alle cycli van het kind, en niet verwijderen van het oude tabblad — Claude.
- Teamindeling overslaan als stap 6 mislukt — Claude.

## Documentatie

ADR-022 in DECISIONS.md; doc-signal voor ARCHITECTURE.md (werkboek-indeling teamindeling).
