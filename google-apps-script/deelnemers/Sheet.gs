/**
 * De enige plek die SpreadsheetApp aanraakt voor het lezen en schrijven van rijen.
 * De kolomvolgorde staat hier, en alleen hier.
 */

const KOLOMMEN = [
  'seizoen', 'naam_slug', 'naam_kind',
  // Tussen naam_kind en vereniging ingevoegd (niet achteraan) op verzoek, zelfde
  // patroon als rol/product/bedrag verderop: geboortedatum_kind ('Geboortedatum
  // kind', order-niveau) en club/team ('Vereniging'/'Team', eerste orderregel) uit
  // WooCommerce-checkoutvelden, niet de productcategorie. 'club' heet bewust niet
  // 'vereniging' -- die kolom staat hierna en bevat de academie-code (KA/SU/MM),
  // niet de échte voetbalclub. Club/team bestaan pas als checkoutveld sinds ergens
  // tussen 2026-05-17 en 2026-06-05; oudere rijen blijven na de backfill leeg, dat
  // is de data-realiteit. Zie
  // docs/superpowers/specs/2026-08-12-geboortedatum-club-team-design.md.
  'geboortedatum_kind', 'club', 'team',
  'vereniging',
  // Na vereniging ingevoegd (niet achteraan) op verzoek: 'Speler'/'Keeper' (afgeleid
  // uit de WooCommerce-categorie, zie mapping.rollen in Config.gs), de productnaam/
  // namen en het orderbedrag -- allebei van de eerste order. Deze volgorde moet
  // exact overeenkomen met de kolomvolgorde in het werkboek zelf (kolommen invoegen
  // in de Sheet-UI, niet los aan het eind toevoegen).
  'rol', 'product', 'bedrag',
  // Direct na bedrag ingevoegd (kolom invoegen in de Sheet-UI, niet achteraan).
  // HANDMATIGE kolom: leeg = WooCommerce is de waarheid; gevuld = dit getal is het
  // seizoenstotaal van dit kind en overrult de WooCommerce-bedragen in het
  // Financieel-rapport (zie _pasBedragCorrectiesToe in Financieel.gs). De code vult
  // deze kolom nooit zelf.
  'bedrag_correctie',
  'ouder_naam', 'ouder_email',
  'order_ids', 'code', 'uitgenodigd_op', 'action_type_af', 'action_type_op',
  'action_type', 'ixly_af', 'ixly_op', 'reminders_verzonden',
  'laatste_reminder_op', 'laatste_poging_op', 'ixly_laatste_gecontroleerd_op',
  // Weer achteraan, zelfde reden als ixly_laatste_gecontroleerd_op hierboven: het
  // werkboek heeft de eerdere kolommen al met ingevulde kopregel. Array
  // {naam, assignment_uuid} per Ixly-taak, bewaard als 'Naam:uuid,Naam:uuid' in de
  // cel. Leeg voor rijen van vóór deze fix -- die blijven permanent handmatig te
  // controleren (kiesTeControlerenIndexen in IxlyStatus.gs sluit ze uit).
  'ixly_taken',
  // Weer achteraan, zelfde reden. Ankerdatum waarvanaf de reminder-drempels geteld
  // worden (Reminders.gs). LEEG = val terug op uitgenodigd_op, dus nieuwe deelnemers
  // werken ongewijzigd. Gevuld = het reminder-schema is bewust herstart vanaf die
  // datum -- nodig voor rijen waarvan de uitnodiging weken oud is, want dan liggen
  // alle drempels in het verleden en zou de rij in een paar dagen alle reminders
  // achter elkaar afvuren. uitgenodigd_op zelf blijft ongemoeid: die wordt ook door
  // het Dashboard (doorlooptijden) en _sindsDatum (sync-venster) gebruikt.
  'reminder_anker'
];

/**
 * Kolommen die ALTIJD platte tekst moeten zijn. Sheets zet een cel met '14-1' (team)
 * of '935,1147' (order_ids) bij het schrijven zelf om naar een datum of getal, en een
 * datumcel sneuvelt bij sorteren/plakken door mensen -- zo liepen de geboortedatums
 * in september 2026 leeg terwijl tekstcellen bleven staan. Zie
 * docs/superpowers/specs/2026-09-17-geboortedatum-behoud-design.md.
 */
const TEKST_KOLOMMEN = ['geboortedatum_kind', 'team', 'order_ids'];

/**
 * @param {string[]} kolommen kolomnamen in tabbladvolgorde
 * @param {string[]} tekstKolommen namen die tekst moeten zijn
 * @return {number[]} 1-gebaseerde kolomnummers, in tabbladvolgorde
 */
function tekstKolomIndexen(kolommen, tekstKolommen) {
  const indexen = [];
  kolommen.forEach(function (kolom, i) {
    if (tekstKolommen.indexOf(kolom) !== -1) {
      indexen.push(i + 1);
    }
  });
  return indexen;
}

/**
 * Zet het formaat van de tekstkolommen op platte tekst ('@') voor `aantalRijen`
 * datarijen, zodat setValues() daarna niets meer naar datum/getal omzet.
 *
 * @param {GoogleAppsScript.Spreadsheet.Sheet} tab
 * @param {string[]} kolommen
 * @param {number} aantalRijen
 */
function _forceerTekstKolommen(tab, kolommen, aantalRijen) {
  if (aantalRijen < 1) {
    return;
  }
  tekstKolomIndexen(kolommen, TEKST_KOLOMMEN).forEach(function (kolomNummer) {
    tab.getRange(2, kolomNummer, aantalRijen, 1).setNumberFormat('@');
  });
}

/**
 * @return {Object[]} alle deelnemersrijen als platte objecten
 */
function leesDeelnemers() {
  const tab = _tab('Deelnemers');
  const laatste = tab.getLastRow();
  if (laatste < 2) {
    return [];
  }

  return tab.getRange(2, 1, laatste - 1, KOLOMMEN.length).getValues().map(function (rij) {
    const object = {};
    KOLOMMEN.forEach(function (kolom, i) {
      object[kolom] = rij[i];
    });

    // Google Sheets zet een puur numerieke tekst-cel ('2526') soms zelf om naar een
    // echte getalcel -- zonder deze coercion faalt elke strikte string-vergelijking
    // tegen seizoen stilletjes (geconstateerd 2026-08-04 in een eenmalig scriptje dat
    // op '2526' vergeleek). De bestaande code raakt dit nooit omdat overal elders
    // `rij.seizoen + '|' + ...` gebruikt wordt, wat impliciet naar tekst omzet.
    object.seizoen              = String(object.seizoen || '');
    object.order_ids           = String(object.order_ids || '').split(',').filter(String);
    object.action_type_af      = object.action_type_af === true || String(object.action_type_af).toUpperCase() === 'JA';
    object.ixly_af             = object.ixly_af === true || String(object.ixly_af).toUpperCase() === 'JA';
    object.reminders_verzonden = Number(object.reminders_verzonden) || 0;
    object.bedrag              = Number(object.bedrag) || 0;
    // '' moet '' blijven (geen correctie) en 0 moet 0 blijven (expliciet naar nul);
    // niet-numerieke rommel wordt '' zodat één tikfout niet stil als NaN doorrekent.
    object.bedrag_correctie    = _alsCorrectieBedrag(object.bedrag_correctie);
    object.ixly_taken = parseIxlyTaken(object.ixly_taken);

    // geboortedatum_kind staat er sinds 2026-09-17 bij: bestaande datumcellen worden
    // zo als 'yyyy-MM-dd' gelezen en bij het wegschrijven als tekst teruggezet.
    ['uitgenodigd_op', 'action_type_op', 'ixly_op', 'laatste_reminder_op', 'laatste_poging_op',
      'ixly_laatste_gecontroleerd_op', 'reminder_anker', 'geboortedatum_kind']
      .forEach(function (kolom) {
        object[kolom] = _alsDatumTekst(object[kolom]);
      });

    // team ('14-1') ondergaat dezelfde ongewenste Sheets-parse als geboortedatum_kind
    // hierboven -- zie _alsTeamTekst voor waarom hier dag-maand ('d-M') het doel is,
    // niet 'yyyy-MM-dd'.
    object.team = _alsTeamTekst(object.team);

    return object;
  });
}

/**
 * @param {*} waarde celwaarde van bedrag_correctie
 * @return {number|string} het getal, of '' als de cel leeg of geen getal is
 */
function _alsCorrectieBedrag(waarde) {
  // Trim eerst: Number(' ') is 0, en een per ongeluk getypte spatie mag de omzet van
  // een kind niet stil naar nul corrigeren.
  if (waarde === undefined || waarde === null || String(waarde).trim() === '') {
    return '';
  }
  const getal = Number(waarde);
  return isFinite(getal) ? getal : '';
}

/**
 * Schrijft alle rijen in één keer weg. Overschrijft het hele databereik.
 *
 * @param {Object[]} rijen
 */
function schrijfDeelnemers(rijen) {
  const tab = _tab('Deelnemers');

  if (tab.getLastRow() > 1) {
    tab.getRange(2, 1, tab.getLastRow() - 1, KOLOMMEN.length).clearContent();
  }
  if (!rijen.length) {
    return;
  }

  const waarden = rijen.map(function (rij) {
    return KOLOMMEN.map(function (kolom) {
      const waarde = rij[kolom];
      if (kolom === 'order_ids') {
        return waarde.join(',');
      }
      if (kolom === 'action_type_af' || kolom === 'ixly_af') {
        return waarde ? 'JA' : 'NEE';
      }
      if (kolom === 'ixly_taken') {
        return serialiseerIxlyTaken(waarde);
      }
      return waarde;
    });
  });

  // Eerst het formaat, dan de waarden: andersom is de omzetting al gebeurd.
  _forceerTekstKolommen(tab, KOLOMMEN, waarden.length);
  tab.getRange(2, 1, waarden.length, KOLOMMEN.length).setValues(waarden);
}

const FINANCIEEL_KOLOMMEN = [
  'vereniging', 'cyclus', 'inkomsten_incl_btw', 'inkomsten_excl_btw',
  'keepers_cyclusproduct', 'keepers_seizoenkaart', 'keepers_totaal',
  'spelers_cyclusproduct', 'spelers_seizoenkaart', 'spelers_totaal',
  'afdracht_excl_btw'
];

/**
 * Schrijft het Financieel-rapport weg. Overschrijft het hele databereik, zelfde
 * patroon als schrijfDeelnemers -- dit tabblad is een afgeleid rapport, geen
 * bewaarde/handmatig aan te vullen data.
 *
 * @param {Object[]} rijen uit berekenFinancieel() (Financieel.gs)
 */
function schrijfFinancieel(rijen) {
  const tab = _tab('Financieel');

  if (tab.getLastRow() > 1) {
    tab.getRange(2, 1, tab.getLastRow() - 1, FINANCIEEL_KOLOMMEN.length).clearContent();
  }
  if (!rijen.length) {
    return;
  }

  const waarden = rijen.map(function (rij) {
    return FINANCIEEL_KOLOMMEN.map(function (kolom) { return rij[kolom]; });
  });

  tab.getRange(2, 1, waarden.length, FINANCIEEL_KOLOMMEN.length).setValues(waarden);
}

const MINIMOVE_DEELNEMERS_KOLOMMEN = [
  'seizoen', 'cyclus', 'naam_slug', 'naam_kind', 'type_aankoop', 'gekocht',
  'bedrag', 'order_ids', 'laatste_order_op'
];

/**
 * @return {Object[]} alle rijen uit "MiniMove Deelnemers" als platte objecten
 */
function leesMiniMoveDeelnemers() {
  const tab = _tab('MiniMove Deelnemers');
  const laatste = tab.getLastRow();
  if (laatste < 2) {
    return [];
  }

  return tab.getRange(2, 1, laatste - 1, MINIMOVE_DEELNEMERS_KOLOMMEN.length).getValues().map(function (rij) {
    const object = {};
    MINIMOVE_DEELNEMERS_KOLOMMEN.forEach(function (kolom, i) {
      object[kolom] = rij[i];
    });

    object.seizoen          = String(object.seizoen || '');
    object.cyclus           = String(object.cyclus || '');
    object.order_ids        = String(object.order_ids || '').split(',').filter(String);
    object.gekocht          = object.gekocht === '' ? null : Number(object.gekocht);
    object.bedrag           = Number(object.bedrag) || 0;
    object.laatste_order_op = _alsDatumTekst(object.laatste_order_op);

    return object;
  });
}

/**
 * Schrijft "MiniMove Deelnemers" volledig opnieuw weg -- dit tabblad is afgeleide
 * data (net als Deelnemers/Financieel), geen handmatig aangevulde inhoud.
 *
 * @param {Object[]} rijen
 */
function schrijfMiniMoveDeelnemers(rijen) {
  const tab = _tab('MiniMove Deelnemers');

  if (tab.getLastRow() > 1) {
    tab.getRange(2, 1, tab.getLastRow() - 1, MINIMOVE_DEELNEMERS_KOLOMMEN.length).clearContent();
  }
  if (!rijen.length) {
    return;
  }

  const waarden = rijen.map(function (rij) {
    return MINIMOVE_DEELNEMERS_KOLOMMEN.map(function (kolom) {
      const waarde = rij[kolom];
      if (kolom === 'order_ids') {
        return waarde.join(',');
      }
      if (kolom === 'gekocht') {
        return waarde === null ? '' : waarde;
      }
      return waarde;
    });
  });

  // order_ids ('935,1147') ondergaat zonder dit dezelfde Sheets-omzetting naar getal
  // als in Deelnemers -- zie TEKST_KOLOMMEN/schrijfDeelnemers hierboven.
  _forceerTekstKolommen(tab, MINIMOVE_DEELNEMERS_KOLOMMEN, waarden.length);
  tab.getRange(2, 1, waarden.length, MINIMOVE_DEELNEMERS_KOLOMMEN.length).setValues(waarden);
}

/**
 * Kolommen van het tabblad "Ixly Scores". Deze volgorde moet exact overeenkomen met de
 * fysieke kolomvolgorde in het werkboek -- kolommen invoegen doe je in de Sheet-UI,
 * niet los aan het eind toevoegen. Een mismatch schuift stil verkeerde data door
 * elkaar.
 */
const IXLY_SCORES_KOLOMMEN = [
  // 'seizoen' vooraan sinds de seizoensbewuste indeling: sleutel is seizoen|naam_slug.
  // Bestaande rijen zijn op 2026-08-26 eenmalig gestempeld (migreerIxlyScoresSeizoen, zie
  // git-historie); een rij zonder seizoen matcht bewust nergens mee.
  'seizoen', 'naam_slug', 'naam_kind',
  'blocks_planning', 'blocks_flexibiliteit',
  'rally_prestatie', 'rally_kwaliteit', 'rally_reactiesnelheid', 'rally_consistentie',
  'rally_volgehouden_aandacht', 'rally_respons_inhibitie', 'rally_reactie_op_fouten',
  'levels_voltooid', 'levels_perfect',
  'bron', 'opgehaald_op'
];

/**
 * Controleert of de kopregel van een tabblad overeenkomt met de kolomvolgorde die de
 * code aanneemt.
 *
 * Nodig omdat "Ixly Scores" bij de uitrol met de hand aangemaakt wordt: één kolom in
 * de verkeerde volgorde en `bron` wijst naar iets anders, waardoor juist de beschermde
 * handmatig ingevoerde rijen overschreven worden. Een harde fout is hier beter dan
 * doorgaan -- die rijen zijn per definitie niet opnieuw op te halen.
 *
 * @param {string} tabbladnaam voor de foutmelding
 * @param {Array} gevonden rij 1 zoals in het tabblad staat
 * @param {string[]} verwacht de kolommenlijst uit de code
 */
function controleerKopregel(tabbladnaam, gevonden, verwacht) {
  const namen = (gevonden || []).map(function (waarde) { return String(waarde || '').trim(); });

  for (let i = 0; i < verwacht.length; i++) {
    if (namen[i] === verwacht[i]) {
      continue;
    }
    throw new Error('Kopregel van tabblad "' + tabbladnaam + '" klopt niet: kolom ' +
      (i + 1) + ' is "' + (namen[i] || '') + '" maar hoort "' + verwacht[i] +
      '" te zijn. Zet de kolommen in de juiste volgorde -- doorgaan zou data in de ' +
      'verkeerde kolom schrijven.');
  }
}

/**
 * @return {Object[]} alle rijen uit "Ixly Scores" als platte objecten
 */
function leesIxlyScores() {
  const tab = _tab('Ixly Scores');
  const laatste = tab.getLastRow();
  if (laatste < 1) {
    return [];
  }

  // Kopregel eerst, ook als er nog geen data staat: schrijven gebeurt op kolompositie.
  controleerKopregel('Ixly Scores',
    tab.getRange(1, 1, 1, IXLY_SCORES_KOLOMMEN.length).getValues()[0], IXLY_SCORES_KOLOMMEN);

  if (laatste < 2) {
    return [];
  }

  return tab.getRange(2, 1, laatste - 1, IXLY_SCORES_KOLOMMEN.length).getValues().map(function (rij) {
    const object = {};
    IXLY_SCORES_KOLOMMEN.forEach(function (kolom, i) {
      object[kolom] = rij[i];
    });
    object.seizoen      = String(object.seizoen || '');
    object.naam_slug    = String(object.naam_slug || '');
    object.bron         = String(object.bron || '');
    object.opgehaald_op = _alsDatumTekst(object.opgehaald_op);
    return object;
  });
}

/**
 * Schrijft "Ixly Scores" opnieuw weg -- maar alleen als er ook echt iets op te halen viel.
 *
 * In dit tabblad staan de handmatig overgenomen scores van de bestaande deelnemers; die
 * zijn per definitie niet opnieuw op te halen (geen bewaarde assignment-uuid's). Elke dag
 * onvoorwaardelijk wissen-en-herschrijven is dan puur risico zonder winst: zonder nieuwe
 * scores is de uitkomst per definitie gelijk aan wat er al staat.
 *
 * @param {Object[]} rijen samengevoegde rijen uit haalScoresOp()
 * @param {number} aantalOpgehaald haalScoresOp().opgehaald -- 0 = niets te schrijven
 * @return {{geschreven: number, waarschuwing: string}} waarschuwing is leeg als er niets
 *   aan de hand is
 */
function schrijfIxlyScores(rijen, aantalOpgehaald) {
  const tab = _tab('Ixly Scores');
  const bestaand = Math.max(tab.getLastRow() - 1, 0);

  if (!aantalOpgehaald) {
    return { geschreven: 0, waarschuwing: '' };
  }

  // Zelfde overslaan-guard als _schrijfTabblad in Teams.gs: een lege nieuwe lijst terwijl
  // er inhoud staat betekent niet "leeg", maar "er ging iets mis stroomopwaarts". Een
  // tabblad dat ten onrechte blijft staan kan een mens opruimen; gewiste handmatige
  // invoer kan niemand terughalen.
  if (moetTabbladOverslaan(bestaand, rijen.length)) {
    return {
      geschreven: 0,
      waarschuwing: 'WAARSCHUWING: "Ixly Scores" overgeslagen, de nieuwe lijst was leeg ' +
        'terwijl er ' + bestaand + ' rij(en) in het tabblad stonden'
    };
  }

  if (tab.getLastRow() > 1) {
    tab.getRange(2, 1, tab.getLastRow() - 1, IXLY_SCORES_KOLOMMEN.length).clearContent();
  }
  if (!rijen.length) {
    return { geschreven: 0, waarschuwing: '' };
  }

  const waarden = rijen.map(function (rij) {
    return IXLY_SCORES_KOLOMMEN.map(function (kolom) {
      const waarde = rij[kolom];
      return (waarde === undefined || waarde === null) ? '' : waarde;
    });
  });

  tab.getRange(2, 1, waarden.length, IXLY_SCORES_KOLOMMEN.length).setValues(waarden);

  return { geschreven: waarden.length, waarschuwing: '' };
}

/**
 * Script-eigen bron van waarheid voor geboortedatums (verborgen tabblad). Alleen het
 * script schrijft erin; de run vult er elke dag lege Deelnemers-cellen uit terug.
 * Zie docs/superpowers/specs/2026-09-17-geboortedatum-behoud-design.md, stap 4.
 */
const GEBOORTEDATUM_KOLOMMEN = ['naam_slug', 'geboortedatum_kind', 'bijgewerkt_op'];
const GEBOORTEDATUM_TABBLAD = 'Geboortedatums';

/**
 * @return {Object[]} rijen {naam_slug, geboortedatum_kind, bijgewerkt_op}, alles tekst
 */
function leesGeboortedatums() {
  const tab = _tabGeboortedatums();
  const laatste = tab.getLastRow();

  controleerKopregel(GEBOORTEDATUM_TABBLAD,
    tab.getRange(1, 1, 1, GEBOORTEDATUM_KOLOMMEN.length).getValues()[0], GEBOORTEDATUM_KOLOMMEN);

  if (laatste < 2) {
    return [];
  }

  return tab.getRange(2, 1, laatste - 1, GEBOORTEDATUM_KOLOMMEN.length).getValues()
    .map(function (rij) {
      return {
        naam_slug:          String(rij[0] || '').trim(),
        geboortedatum_kind: _alsDatumTekst(rij[1]),
        bijgewerkt_op:      _alsDatumTekst(rij[2])
      };
    })
    .filter(function (rij) { return rij.naam_slug; });
}

/**
 * Schrijft de volledige bronlijst terug. Bewust GEEN clearContent vooraf: de lijst kan
 * alleen groeien of preciezer worden (werkGeboortedatumsBij, Deelnemers.gs), dus een
 * volledige overschrijving vanaf rij 2 dekt altijd alle oude rijen.
 *
 * @param {Object[]} bron
 */
function schrijfGeboortedatums(bron) {
  if (!bron || !bron.length) {
    return;
  }
  const tab = _tabGeboortedatums();

  // Bewaakt de never-shrinks-invariant die deze functie hierboven belooft:
  // leesGeboortedatums filtert rijen met een lege naam_slug eruit, dus een `bron` die
  // op basis daarvan is opgebouwd kan (na een kapotte rij in het tabblad) korter zijn
  // dan wat er al staat. Zonder deze wachter zou setValues dan bestaande rijen
  // onderaan laten staan i.p.v. overschrijven.
  const bestaandeRijen = tab.getLastRow() - 1;
  if (bestaandeRijen > bron.length) {
    throw new Error('Geboortedatums: bron heeft ' + bron.length + ' rijen maar het tabblad ' +
      bestaandeRijen + ' -- schrijven zou rijen achterlaten; controleer lege naam_slug-cellen');
  }

  const waarden = bron.map(function (rij) {
    return GEBOORTEDATUM_KOLOMMEN.map(function (kolom) { return rij[kolom] || ''; });
  });
  _forceerTekstKolommen(tab, GEBOORTEDATUM_KOLOMMEN, waarden.length);
  tab.getRange(2, 1, waarden.length, GEBOORTEDATUM_KOLOMMEN.length).setValues(waarden);
}

/**
 * Het tabblad, aangemaakt (verborgen, met kopregel) als het nog niet bestaat -- zo is
 * de uitrol alleen "bestanden plakken", geen handmatige tabbladstap.
 */
function _tabGeboortedatums() {
  const werkboek = SpreadsheetApp.getActiveSpreadsheet();
  let tab = werkboek.getSheetByName(GEBOORTEDATUM_TABBLAD);
  if (!tab) {
    tab = werkboek.insertSheet(GEBOORTEDATUM_TABBLAD);
    tab.getRange(1, 1, 1, GEBOORTEDATUM_KOLOMMEN.length).setValues([GEBOORTEDATUM_KOLOMMEN]);
    tab.hideSheet();
  }
  return tab;
}

/**
 * Voegt nieuw opgehaalde scores samen met wat er al staat.
 *
 * Twee regels, allebei bewust:
 *   1. bron === 'handmatig' -> rij blijft volledig ongemoeid. De bestaande deelnemers
 *      hebben geen bewaarde assignment-uuid's (die worden pas sinds 2026-08-01
 *      opgeslagen) en zijn met de hand ingevoerd; die invoer mag nooit overschreven
 *      worden, ook niet als er later alsnog een uuid opduikt.
 *   2. Anders: vul-als-leeg. Een bestaande waarde blijft staan, een lege cel wordt
 *      aangevuld. Zelfde patroon als bij geboortedatum/club/team.
 *
 * @param {Object[]} bestaand rijen uit leesIxlyScores()
 * @param {Object[]} nieuw rijen uit naarScoreRij()
 * @return {Object[]} samengevoegde rijen, bestaande volgorde eerst
 */
function voegScoresSamen(bestaand, nieuw) {
  const resultaat = (bestaand || []).map(function (rij) { return Object.assign({}, rij); });
  // Sleutel seizoen|naam_slug: de nieuwe meting van een terugkeerder wordt een eigen
  // rij en vult nooit de rij van vorig seizoen aan.
  const sleutelVan = function (rij) {
    return String(rij.seizoen || '') + '|' + String(rij.naam_slug);
  };
  const index = {};
  resultaat.forEach(function (rij, i) {
    index[sleutelVan(rij)] = i;
  });

  (nieuw || []).forEach(function (nieuweRij) {
    const sleutel = sleutelVan(nieuweRij);
    if (!(sleutel in index)) {
      resultaat.push(Object.assign({}, nieuweRij));
      index[sleutel] = resultaat.length - 1;
      return;
    }

    const doel = resultaat[index[sleutel]];
    if (String(doel.bron) === 'handmatig') {
      return;
    }

    Object.keys(nieuweRij).forEach(function (kolom) {
      const huidig = doel[kolom];
      if (huidig === '' || huidig === undefined || huidig === null) {
        doel[kolom] = nieuweRij[kolom];
      }
    });
  });

  return resultaat;
}

/**
 * Houdt "MiniMove Aanwezigheid" bij: 4 blokken onder elkaar (één per cyclus),
 * elk gemarkeerd met een rij die in kolom A exact "CYCLUS 1".."CYCLUS 4" bevat.
 * Kolomindeling per blok (vanaf de kopregel, één rij onder de marker):
 * A seizoen, B naam kind, C naam (intern/slug), D aankoop, E gekocht,
 * F t/m M de 8 aanvinkvakjes (kopregel = de echte datums), N gebruikt (formule),
 * O over (formule).
 *
 * Voegt NOOIT een bestaand aanvinkvakje of een bestaande gebruikt/over-formule
 * opnieuw toe -- alleen nieuwe kinderen worden toegevoegd, en alleen de
 * aankoopkolommen (A:E) van bestaande rijen worden ververst.
 *
 * De 4 blokken worden van cyclus 4 naar cyclus 1 verwerkt: een rij invoegen in
 * een later blok verschuift nooit een blok dat daarboven staat, dus de rijnummers
 * die aan het begin één keer zijn ingelezen blijven voor de nog te verwerken
 * (eerdere) blokken geldig -- geen herhaald inlezen nodig.
 *
 * @param {Object[]} deelnemersRijen uit leesMiniMoveDeelnemers()
 * @param {Object} kalender mapping.minimove_kalender uit Config.gs: cyclus -> 8 datums
 */
function synchroniseerMiniMoveAanwezigheid(deelnemersRijen, kalender) {
  const tab = _tab('MiniMove Aanwezigheid');
  const laatsteRij = tab.getLastRow();
  if (laatsteRij < 1) {
    throw new Error('Tabblad "MiniMove Aanwezigheid" is leeg -- de 4 cyclusblokken ' +
      '(rijen met "CYCLUS 1".."CYCLUS 4" in kolom A) moeten eenmalig handmatig aangemaakt worden.');
  }

  const kolomA = tab.getRange(1, 1, laatsteRij, 1).getValues().map(function (rij) {
    return String(rij[0] || '').trim();
  });

  const markers = {};
  kolomA.forEach(function (waarde, i) {
    for (let c = 1; c <= MINIMOVE_AANTAL_CYCLI; c += 1) {
      if (waarde === 'CYCLUS ' + c) {
        markers[String(c)] = i + 1;
      }
    }
  });

  const ontbrekend = [];
  for (let c = 1; c <= MINIMOVE_AANTAL_CYCLI; c += 1) {
    if (!markers[String(c)]) {
      ontbrekend.push(c);
    }
  }
  if (ontbrekend.length) {
    throw new Error('Cyclusblok(ken) niet gevonden in "MiniMove Aanwezigheid": ' + ontbrekend.join(', ') +
      '. Verwacht een rij met exact "CYCLUS ' + ontbrekend[0] + '" in kolom A.');
  }

  const alleMarkerRijen = Object.keys(markers)
    .map(function (c) { return markers[c]; })
    .sort(function (a, b) { return a - b; });

  // Argumentscheiding in formules is locale-afhankelijk (bijv. ';' bij een
  // Nederlandstalig werkboek i.p.v. ','). Zonder deze aanpassing geeft
  // setFormula() op zo'n werkboek een #ERROR! (formule niet te parsen) --
  // geconstateerd 2026-08-05.
  const FORMULE_SCHEIDING = SpreadsheetApp.getActive().getSpreadsheetLocale().indexOf('nl') === 0 ? ';' : ',';

  ['4', '3', '2', '1'].forEach(function (cyclus) {
    const markerRij         = markers[cyclus];
    const kopRij             = markerRij + 1;
    const volgendeMarkerRij  = alleMarkerRijen.filter(function (r) { return r > markerRij; })[0];
    const laatsteDataRij     = volgendeMarkerRij ? volgendeMarkerRij - 1 : tab.getLastRow();

    // Kolomkoppen (de 8 echte datums) elke run verversen -- puur informatief,
    // niets dat de trainer hier zelf invult.
    const datums = (kalender && kalender[cyclus]) || [];
    const achtDatums = [];
    for (let i = 0; i < 8; i += 1) {
      achtDatums.push(datums[i] || '');
    }
    tab.getRange(kopRij, 6, 1, 8).setValues([achtDatums]);

    const rijenVoorDezeCyclus = deelnemersRijen.filter(function (r) { return r.cyclus === cyclus; });
    if (!rijenVoorDezeCyclus.length) {
      return;
    }

    const bestaandeSlugs = {};
    // Begint op de kopregel zelf: als er nog geen kind in dit blok staat, komt de
    // eerste nieuwe rij direct ná de kopregel.
    let laatsteGevuldeRij = kopRij;
    if (laatsteDataRij >= kopRij + 1) {
      tab.getRange(kopRij + 1, 3, laatsteDataRij - kopRij, 1).getValues().forEach(function (rij, i) {
        const slug = String(rij[0] || '').trim();
        if (slug) {
          const rijNummer = kopRij + 1 + i;
          bestaandeSlugs[slug] = rijNummer;
          laatsteGevuldeRij = rijNummer;
        }
      });
    }

    rijenVoorDezeCyclus.forEach(function (deelnemer) {
      const gekochtWaarde = deelnemer.gekocht === null ? '' : deelnemer.gekocht;
      const bestaandeRij = bestaandeSlugs[deelnemer.naam_slug];

      if (bestaandeRij) {
        tab.getRange(bestaandeRij, 1, 1, 5).setValues([[
          deelnemer.seizoen, deelnemer.naam_kind, deelnemer.naam_slug,
          deelnemer.type_aankoop, gekochtWaarde
        ]]);
        return;
      }

      // Nieuw kind: direct ná de laatst gevulde rij invoegen -- niet vlak vóór de
      // volgende cyclusmarkering, want dat zou de lege bufferregels ertussen
      // opeten totdat nieuwe rijen tegen "CYCLUS N" aan plakken.
      const nieuweRij = laatsteGevuldeRij + 1;
      tab.insertRowBefore(nieuweRij);

      tab.getRange(nieuweRij, 1, 1, 5).setValues([[
        deelnemer.seizoen, deelnemer.naam_kind, deelnemer.naam_slug,
        deelnemer.type_aankoop, gekochtWaarde
      ]]);

      tab.getRange(nieuweRij, 14).setFormula(
        '=COUNTIF(F' + nieuweRij + ':M' + nieuweRij + FORMULE_SCHEIDING + 'TRUE)'
      );

      const overCel = tab.getRange(nieuweRij, 15);
      if (deelnemer.gekocht === null) {
        overCel.setValue('');
      } else {
        overCel.setFormula('=E' + nieuweRij + '-N' + nieuweRij);
      }

      laatsteGevuldeRij = nieuweRij;
    });
  });
}

/**
 * Voegt regels toe aan een lijst-tabblad zonder bestaande inhoud te wissen.
 *
 * @param {string} naam tabbladnaam
 * @param {Array[]} regels rijen als arrays
 */
function voegToe(naam, regels) {
  if (!regels.length) {
    return;
  }
  const tab = _tab(naam);
  tab.getRange(tab.getLastRow() + 1, 1, regels.length, regels[0].length).setValues(regels);
}

/**
 * Bouwt de dedup-sleutel voor een regel op basis van de opgegeven kolomindexen.
 *
 * @param {Array} regel
 * @param {number[]} sleutelIndexen
 * @return {string}
 */
function _bouwSleutel(regel, sleutelIndexen) {
  return sleutelIndexen.map(function (i) { return String(regel[i] || '').trim(); }).join('|');
}

/**
 * Zoals _bouwSleutel, maar zet een Date-cel eerst om naar 'yyyy-MM-dd' voordat de sleutel
 * gebouwd wordt. Nodig omdat Google Sheets een datumachtige string (bijv. '2026-07-07')
 * bij het schrijven soms automatisch omzet naar een echte Date-cel -- zonder deze
 * normalisatie zou een TERUGGELEZEN rij (Date-object) nooit meer matchen met de sleutel
 * van een NIEUWE kandidaat-regel (nog een gewone string), met als gevolg dat
 * voegNieuweToe() dezelfde regel bij elke run opnieuw zou toevoegen.
 *
 * Gebruikt de LOKALE (niet-UTC) datumonderdelen: Apps Script's V8-runtime heeft als
 * standaard tijdzone al Session.getScriptTimeZone(), dus getFullYear()/getMonth()/
 * getDate() geven daar meteen de juiste lokale datum terug -- net als _alsDatumTekst
 * elders in dit bestand, maar zonder de Apps Script-specifieke Utilities-aanroep, zodat
 * deze functie ook puur en met `node --test` te toetsen blijft.
 *
 * @param {Array} regel
 * @param {number[]} sleutelIndexen
 * @return {string}
 */
function _genormaliseerdeSleutel(regel, sleutelIndexen) {
  const genormaliseerd = regel.map(function (waarde) {
    if (!(waarde instanceof Date)) {
      return waarde;
    }
    const jaar  = waarde.getFullYear();
    const maand = String(waarde.getMonth() + 1).padStart(2, '0');
    const dag   = String(waarde.getDate()).padStart(2, '0');
    return jaar + '-' + maand + '-' + dag;
  });
  return _bouwSleutel(genormaliseerd, sleutelIndexen);
}

/**
 * Parseert de ixly_taken-celwaarde ('Naam:uuid,Naam:uuid') naar een array objecten.
 *
 * @param {string} tekst
 * @return {{naam: string, assignment_uuid: string}[]}
 */
function parseIxlyTaken(tekst) {
  return String(tekst || '').split(',').filter(String).map(function (paar) {
    var deel = paar.split(':');
    return { naam: deel[0], assignment_uuid: deel.slice(1).join(':') };
  });
}

/**
 * Serialiseert een array {naam, assignment_uuid} terug naar de celwaarde-vorm.
 *
 * @param {{naam: string, assignment_uuid: string}[]} taken
 * @return {string}
 */
function serialiseerIxlyTaken(taken) {
  return (taken || []).map(function (t) { return t.naam + ':' + t.assignment_uuid; }).join(',');
}

/**
 * Voegt alleen regels toe aan een lijst-tabblad die er nog niet in staan, op basis van
 * een samengestelde sleutel. Voorkomt dat "Handmatig koppelen" en "Controleren" elke
 * dagelijkse run dezelfde oude, nog niet opgeloste meldingen blijven herhalen.
 *
 * @param {string} naam tabbladnaam
 * @param {Array[]} regels rijen als arrays, ZONDER het tijdstip -- dat voegt deze functie zelf toe als eerste kolom
 * @param {number[]} sleutelIndexen indexen (0-based, binnen elke regel in `regels`) die samen de dedup-sleutel vormen
 */
function voegNieuweToe(naam, regels, sleutelIndexen) {
  if (!regels.length) {
    return;
  }

  const tab = _tab(naam);
  const bestaandeSleutels = {};

  if (tab.getLastRow() > 1) {
    // Kolom A is het tijdstip dat deze functie zelf toevoegt; de sleutelIndexen tellen
    // vanaf kolom B (index 0 in `regels` = kolom B in de sheet, dus +1 hier).
    const aantalKolommen = 1 + regels[0].length;
    tab.getRange(2, 1, tab.getLastRow() - 1, aantalKolommen).getValues().forEach(function (bestaandeRij) {
      const sleutel = _genormaliseerdeSleutel(bestaandeRij, sleutelIndexen.map(function (i) { return i + 1; }));
      bestaandeSleutels[sleutel] = true;
    });
  }

  const nieuw = regels.filter(function (regel) {
    return !bestaandeSleutels[_genormaliseerdeSleutel(regel, sleutelIndexen)];
  });

  if (!nieuw.length) {
    return;
  }

  const metTijdstip = nieuw.map(function (regel) { return [new Date()].concat(regel); });
  tab.getRange(tab.getLastRow() + 1, 1, metTijdstip.length, metTijdstip[0].length).setValues(metTijdstip);
}

/**
 * Schrijft een regel in het Log-tabblad.
 *
 * @param {string} soort 'reminder-automatisch', 'reminder-handmatig', 'uitnodiging-handmatig' of 'fout'
 * @param {Object} rij de deelnemersrij, of {} bij een algemene fout
 * @param {string} resultaat 'ok' of 'mislukt'
 * @param {string} melding vrije tekst
 */
function logRegel(soort, rij, resultaat, melding) {
  voegToe('Log', [[
    new Date(),
    soort,
    rij.naam_kind || '',
    rij.ouder_email || '',
    (rij.open_testen || []).join(','),
    resultaat,
    melding || ''
  ]]);
}

function _tab(naam) {
  const tab = SpreadsheetApp.getActive().getSheetByName(naam);
  if (!tab) {
    throw new Error('Tabblad "' + naam + '" niet gevonden.');
  }
  return tab;
}

function _alsDatumTekst(waarde) {
  if (waarde instanceof Date) {
    return Utilities.formatDate(waarde, Session.getScriptTimeZone(), 'yyyy-MM-dd');
  }
  return String(waarde || '');
}

/**
 * @param {*} waarde celwaarde van team
 * @return {string} de originele "d-M"-tekst, of de waarde ongemoeid als string
 *
 * Sheets parseert een team-tekst als "14-1" (trainersnotatie dag-maand) zelf om naar
 * een datum (14 januari van het huidige jaar) zodra de cel niet al als tekst
 * geformatteerd staat. Zonder deze terugvertaling schrijft leesDeelnemers die Date
 * dan als serial/rommel terug in de '@'-cel, en blokkeert dat de vul-als-leeg-reparatie
 * in upsertDeelnemers. Het jaar dat Sheets erbij verzint is ruis -- dag-maand is de
 * originele tekst van de trainer -- dus alleen getDate()/getMonth() worden gebruikt
 * (geen Utilities, zodat dit ook puur en met `node --test` te toetsen blijft).
 */
function _alsTeamTekst(waarde) {
  if (waarde instanceof Date) {
    return waarde.getDate() + '-' + (waarde.getMonth() + 1);
  }
  return String(waarde || '');
}

// Alleen voor `node --test`; Apps Script kent `module` niet en slaat dit over.
if (typeof module !== 'undefined') {
  module.exports = {
    _bouwSleutel: _bouwSleutel,
    _genormaliseerdeSleutel: _genormaliseerdeSleutel,
    parseIxlyTaken: parseIxlyTaken,
    serialiseerIxlyTaken: serialiseerIxlyTaken,
    IXLY_SCORES_KOLOMMEN: IXLY_SCORES_KOLOMMEN,
    controleerKopregel: controleerKopregel,
    voegScoresSamen: voegScoresSamen,
    _alsCorrectieBedrag: _alsCorrectieBedrag,
    TEKST_KOLOMMEN: TEKST_KOLOMMEN,
    tekstKolomIndexen: tekstKolomIndexen,
    GEBOORTEDATUM_KOLOMMEN: GEBOORTEDATUM_KOLOMMEN,
    _alsTeamTekst: _alsTeamTekst
  };
}
