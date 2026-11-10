# Prototype mijn-account-pagina voor ouders — ontwerp

**Datum:** 2026-11-10 · **Classificatie:** Spike (visualisatie, geen productiecode) · **Bron:** Notion-meeting "WooCommerce overleg" (2026-11-10)

Stap 2 van 4. Zie [stap 1](2026-11-10-abonnementen-beheerapp-prototype-design.md) voor de beheerkant.

## Probleem

In de meeting vroegen Berry en Jeffry hoe het voor ouders eruitziet: kunnen ze zelf opzeggen en pauzeren, en kunnen ze daar ook losse producten kopen, zoals een LED-event? Het naamprobleem (een ouder spelt de naam van het kind bij elke bestelling anders) moet ook verdwijnen. Een klikbaar prototype van de accountomgeving laat dat zien.

## Ontwerp

**Vorm.** `docs/voorstel-abonnementen/account.html`, één los HTML-bestand, zelfde opzet als stap 1. Mobiel eerst, omdat ouders vooral op hun telefoon kijken. Verzonnen gezin: één ouder met twee kinderen, elk een eigen abonnement op dezelfde bankrekening.

**Huisstijl.** Zelfde tokens als stap 1. De kopbalk is olijfgroen `#454B1B` met het witte Grovia-logo, de inhoud staat op een lichte basis en oranje wordt gebruikt voor de acties.

**Schermen:**

| Scherm | Inhoud |
|---|---|
| Overzicht | Per kind een kaart: status, volgende training en volgende incasso (met korting bij uitval). Meldingen, zoals "les van 2 nov uitgevallen, € 9,75 korting". Uitgelichte evenementen. Knop "Kind aanmelden" |
| Kind | Abonnement en kindprofiel, de komende trainingen (vakanties en uitval zichtbaar) en de betalingen. Acties: pauzeren, hervatten, opzeggen |
| Pauzeren | Reden (blessure, vakantie, anders), vanaf wanneer en tot wanneer (datum of "tot ik hervat"). Tijdens een pauze is er geen incasso |
| Opzeggen | Een eenvoudige stap met de knop zichtbaar op de kindpagina. Het scherm toont de laatste training en de laatste incasso, rekening houdend met de minimale looptijd. Pauzeren wordt als alternatief genoemd, maar er wordt niets verstopt |
| Kind aanmelden | Kindprofiel (naam, geboortedatum, club, team), academie en speler of keeper. Daarna een samenvatting met het bedrag per 4 weken, de minimale looptijd en de eerste betaling via iDEAL, die meteen de machtiging voor de incasso afgeeft |
| Evenementen | Losse producten (LED-event, Zomerspektakel, keepersclinic) met abonneekorting |
| Betalingen | Facturen per periode, verrekeningen en de betaalmethode |
| Gegevens | Gegevens van de ouder, adres, wachtwoord en mailvoorkeuren |

## Consequenties

- Een ouder kan niet meer als gast bestellen. Het profiel van het kind is de koppeling, niet de getypte naam.
- In het echt kun je de schermen bouwen op de mijn-account-templates van WooCommerce Subscriptions in het child-theme. Of dat kan, en hoeveel werk het is, komt in stap 3.

## Realisme binnen WooCommerce

Het prototype is de mijn-account-pagina van WooCommerce, met templates in het child-theme overschreven (`woocommerce/myaccount/*.php`) en eigen endpoints (`add_rewrite_endpoint` + filter `woocommerce_account_menu_items`). Een aparte portal buiten WordPress is niet nodig.

| Onderdeel | Standaard (WooCommerce + Subscriptions + Mollie) | Maatwerk |
|---|---|---|
| Account verplicht, abonnementenlijst, detail, facturen | Ja | Opmaak in Grovia-stijl |
| Opzeggen, pauzeren (instelling "customer suspensions"), hervatten | Ja | Pauze met reden en einddatum die vanzelf afloopt (Action Scheduler) |
| Speler ↔ keeper wisselen | Ja ("switching" tussen variaties) | — |
| Rekening wijzigen, eerste betaling via iDEAL met machtiging | Ja (Mollie) | — |
| Kindprofielen die je bij een volgende aankoop kiest | Nee | Endpoint "Mijn kinderen" + keuzeveld op product/checkout; het profiel komt als meta op het abonnement |
| Overzicht met kaarten per kind en meldingen | Nee (standaard dashboard) | Template `dashboard.php` |
| Trainingen, uitval, afmelden | Nee | Vraagt een lessenkalender als bron (beheerapp, stap 1) |
| Korting bij uitval, geen incasso in vakanties en zomer | Nee | Verlengingsbedrag aanpassen en `next_payment` verschuiven |
| Abonneekorting op evenementen | Nee | Korting in de winkelwagen als de klant een actief abonnement heeft |

**Incasso per kind.** Elk abonnement krijgt bij WooCommerce Subscriptions een eigen verlengingsorder. Twee kinderen betekenen dus twee incasso's. Eén gecombineerde incasso kan alleen met één abonnement voor meerdere kinderen, maar dan kun je niet één kind pauzeren. Het prototype toont daarom twee incasso's (gecorrigeerd op 2026-11-10).

## Aannames en defaults

- Zelfde voorbeeldbedragen als stap 1: speler € 39 en keeper € 44 per 4 weken, minimaal 2 periodes, daarna per periode opzegbaar.
- Abonneekorting op evenementen is € 5 (uit de meeting genoemd als voorbeeld).
- Opzeggen kan altijd online, met één bevestigingsstap. De juridische toets van de voorwaarden doet Grovia.
- Geen echte namen of gegevens: alles is verzonnen.
