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
