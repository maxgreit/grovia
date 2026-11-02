/**
 * De dagelijkse run: acht stappen in vaste volgorde.
 *
 * Kernregel: als de afrondingsdata van deze run niet betrouwbaar is, gaan er GEEN
 * reminders uit. Een gemiste dag kost niets — morgen loopt de run weer. Een reminder
 * naar een kind dat de test gisteren gemaakt heeft, kost het vertrouwen in het systeem.
 */

const RESULTATEN_SHEETS = {
  KA: '1HQmSEdj07CVlY1_mTcJoBjseRo4nqQs1TdIrx9ZFXkU',
  SU: '1e4-BfBpyCaDufVHYbZoRLXN9auRV52rQnqVeaKSgOuw'
};

/**
 * Installeer de dagelijkse trigger. Eenmalig draaien.
 */
function installeerTrigger() {
  ScriptApp.getProjectTriggers().forEach(function (trigger) {
    if (trigger.getHandlerFunction() === 'dagelijkseTrigger') {
      ScriptApp.deleteTrigger(trigger);
    }
  });

  ScriptApp.newTrigger('dagelijkseTrigger')
    .timeBased()
    .atHour(7)
    .everyDays(1)
    .create();

  Logger.log('Dagelijkse trigger gezet op 07:00.');
}

function dagelijkseTrigger() {
  Logger.log(dagelijkseRun(true));
}

/**
 * EENMALIG (2026-08-22): stempelt bestaande rijen in "Ixly Scores" met seizoen '2627'.
 *
 * Sinds de seizoenskolom is de sleutel van dat tabblad seizoen|naam_slug; rijen zonder
 * seizoen matchen bewust nergens mee (geen indeling, wél opnieuw bevraagd worden).
 * Draaien NA het invoegen van de kolom 'seizoen' vóór kolom A in het tabblad, en vóór
 * de eerstvolgende dagelijkse run. Daarna mag deze functie weg (zoals alle eenmalige
 * functies; terug te vinden in de git-historie).
 */
function migreerIxlyScoresSeizoen() {
  const tab = _tab('Ixly Scores');

  controleerKopregel('Ixly Scores',
    tab.getRange(1, 1, 1, IXLY_SCORES_KOLOMMEN.length).getValues()[0], IXLY_SCORES_KOLOMMEN);

  const laatste = tab.getLastRow();
  if (laatste < 2) {
    Logger.log('Geen rijen om te stempelen.');
    return;
  }

  const bereik = tab.getRange(2, 1, laatste - 1, 1);
  let gestempeld = 0;
  const waarden = bereik.getValues().map(function (rij) {
    if (String(rij[0] || '').trim() !== '') {
      return rij;
    }
    gestempeld += 1;
    return ['2627'];
  });
  bereik.setValues(waarden);

  Logger.log(gestempeld + ' rij(en) gestempeld met seizoen 2627.');
}

/**
 * EENMALIG (ADR-021): zet de Deelnemers-rijen om naar de 1-meigrens en voegt dubbele
 * rijen van hetzelfde kind samen (zie herstelSeizoenen in Deelnemers.gs).
 *
 * Draaien DIRECT na het plakken van de nieuwe Deelnemers.gs, vóór de eerstvolgende
 * dagelijkse run: anders kan een gewijzigde voorjaarsorder alvast een tweede 2627-rij
 * aanmaken naast de oude 2526-rij. Twee keer draaien kan geen kwaad. Daarna mag deze
 * functie weg (zoals alle eenmalige functies; terug te vinden in de git-historie).
 */
function migreerDeelnemersSeizoenMei() {
  const resultaat = herstelSeizoenen(leesDeelnemers());
  schrijfDeelnemers(resultaat.rijen);

  const tekst = resultaat.omgezet + ' rij(en) omgezet naar het nieuwe seizoen, ' +
    resultaat.samengevoegd + ' rij(en) samengevoegd, ' + resultaat.rijen.length + ' rijen over.' +
    (resultaat.conflicten.length ? ' Controleren: ' + resultaat.conflicten.join('; ') : '');
  logRegel('migratie', {}, resultaat.conflicten.length ? 'controleren' : 'ok', tekst);
  Logger.log(tekst);
}

/**
 * @param {boolean} magMailen false = alleen verversen, geen reminders
 * @return {string} samenvatting voor het log of een dialoogvenster
 */
function dagelijkseRun(magMailen) {
  // Zonder deze lock kan een overlappende run (de dagelijkse trigger tegelijk met een
  // handmatige menu-actie) elkaars wegschrijven overschrijven met een verouderde staat
  // -- geconstateerd op 2026-08-03, toen ~27 net verstuurde reminders wel in het Log
  // stonden maar niet in de Deelnemers-sheet. 30s wachttijd i.p.v. direct opgeven, want
  // de dagelijkse run mag een handmatige actie best even laten uitlopen.
  const lock = LockService.getScriptLock();
  if (!lock.tryLock(30000)) {
    throw new Error('Kon geen lock verkrijgen -- een andere synchronisatie is nog bezig.');
  }
  try {
    return _dagelijkseRunKern(magMailen);
  } finally {
    lock.releaseLock();
  }
}

function _dagelijkseRunKern(magMailen) {
  const config  = leesConfig();
  const vandaag = _vandaagTekst();
  const melding = [];
  let dataBetrouwbaar = true;

  // Stap 1 -- deelnemers ophalen
  let rijen = leesDeelnemers();

  // Momentopname voor de geboortedatum-wachter: welke rij had bij het lezen een
  // gevulde geboortedatum? Zie beschermGeboortedatums (Deelnemers.gs) en
  // _schrijfMetWachter hieronder.
  let gelezenRijen = rijen.map(function (r) {
    return { seizoen: r.seizoen, naam_slug: r.naam_slug, geboortedatum_kind: r.geboortedatum_kind };
  });
  try {
    const sinds  = _sindsDatum(rijen, config);
    const orders = haalOrders(sinds);
    const ingest = upsertDeelnemers(rijen, orders, config.mapping);

    rijen = ingest.rijen;

    // Elke run, niet eenmalig: herstelt ook rijen die vóór deze fix al leeg zijn
    // aangemaakt, of waarvan de oude seizoensrij pas later handmatig gevuld wordt.
    const geerfd = erfGeboortedatums(rijen);
    melding.push('Stap 1: ' + orders.length + ' orders, ' + rijen.length + ' deelnemers.' +
      (geerfd ? ' ' + geerfd + ' geboortedatum(s) geërfd uit een eerder seizoen.' : ''));

    // Vangnet tegen leeglopen tussen runs door (menselijke bewerkingen): eerst lege
    // cellen terugvullen uit het script-eigen tabblad, daarna de bron bijwerken met
    // alles wat nu gevuld is. Eigen try/catch: een probleem met dit tabblad mag de
    // ingest niet als MISLUKT markeren (dat zou de reminders van vandaag blokkeren).
    try {
      const bron = leesGeboortedatums();
      const teruggezet = vulUitGeboortedatums(rijen, bron);
      if (teruggezet) {
        const tekst = 'VANGNET: ' + teruggezet + ' lege geboortedatum(s) teruggezet uit Geboortedatums.';
        melding.push('  ' + tekst);
        logRegel('fout', {}, 'mislukt', tekst);
      }

      // Momentopname vernieuwen: de wachter (beschermGeboortedatums, hieronder) mag
      // een geboortedatum die het vangnet zojuist teruggezet heeft niet aanzien voor
      // "was al leeg bij het lezen" en verderop in deze run opnieuw leegtrekken.
      gelezenRijen = rijen.map(function (r) {
        return { seizoen: r.seizoen, naam_slug: r.naam_slug, geboortedatum_kind: r.geboortedatum_kind };
      });

      schrijfGeboortedatums(werkGeboortedatumsBij(rijen, bron, vandaag));
    } catch (fout) {
      melding.push('  Geboortedatums MISLUKT: ' + fout.message);
      logRegel('fout', {}, 'mislukt', 'geboortedatums: ' + fout.message);
    }

    if (ingest.controleren.length) {
      const regelsControleren = ingest.controleren.map(function (c) {
        return [c.order_id, c.datum, c.naam_kind, c.ouder_email, c.reden];
      });
      // Dedup op order_id (index 0) -- een order_id komt maar één keer voor, dus
      // dezelfde order wordt niet elke run opnieuw aan Controleren toegevoegd.
      voegNieuweToe('Controleren', regelsControleren, [0]);
      melding.push('  ' + ingest.controleren.length + ' order(s) naar Controleren.');
    }
  } catch (fout) {
    dataBetrouwbaar = false;
    melding.push('Stap 1 MISLUKT: ' + fout.message);
    logRegel('fout', {}, 'mislukt', 'ingest: ' + fout.message);
  }

  // Tussentijds wegschrijven: als het script vastloopt (bijv. de 6-minutenlimiet) tussen
  // hier en het einde, zijn de resultaten van stap 1 al veilig bewaard (bevinding 7).
  _schrijfMetWachter(gelezenRijen, rijen, 'na stap 1 (ingest)', melding);

  // Stap 2 -- Action Type-afronding
  try {
    const koppeling = koppelReacties(rijen, haalReacties(RESULTATEN_SHEETS));
    rijen = koppeling.rijen;
    melding.push('Stap 2: Action Type bijgewerkt.');

    if (koppeling.ongekoppeld.length) {
      const regelsKoppeling = koppeling.ongekoppeld.map(function (o) {
        return [o.naam, o.tijdstip, o.action_type, o.reden];
      });
      // Dedup op naam (index 0) + tijdstip (index 1) -- dat is de natuurlijke identiteit
      // van één formulierinzending.
      voegNieuweToe('Handmatig koppelen', regelsKoppeling, [0, 1]);
      melding.push('  ' + koppeling.ongekoppeld.length + ' reactie(s) niet gekoppeld.');
    }
  } catch (fout) {
    dataBetrouwbaar = false;
    melding.push('Stap 2 MISLUKT: ' + fout.message);
    logRegel('fout', {}, 'mislukt', 'action type: ' + fout.message);
  }

  // Tussentijds wegschrijven: stap 1-2 zijn nu veilig bewaard vóór Ixly begint.
  _schrijfMetWachter(gelezenRijen, rijen, 'na stap 2 (action type)', melding);

  // Stap 3 -- Ixly-afronding
  try {
    const ixly = werkIxlyBij(rijen, config.ixly_batch_per_run, vandaag);
    rijen = ixly.rijen;
    melding.push('Stap 3: ' + ixly.bijgewerkt + ' Ixly-afronding(en) bijgewerkt.');

    if (ixly.fouten.length) {
      dataBetrouwbaar = false;
      melding.push('  ' + ixly.fouten.length + ' fout(en): ' + ixly.fouten.slice(0, 3).join('; '));
      logRegel('fout', {}, 'mislukt', 'ixly: ' + ixly.fouten.join('; '));
    }
  } catch (fout) {
    dataBetrouwbaar = false;
    melding.push('Stap 3 MISLUKT: ' + fout.message);
    logRegel('fout', {}, 'mislukt', 'ixly: ' + fout.message);
  }

  // Tussentijds wegschrijven: stap 1-3 zijn nu veilig bewaard vóór de reminders beginnen.
  _schrijfMetWachter(gelezenRijen, rijen, 'na stap 3 (ixly)', melding);

  // Stap 4 -- reminders, alleen bij betrouwbare data
  if (!magMailen) {
    melding.push('Stap 4: overgeslagen (alleen verversen).');
  } else if (!dataBetrouwbaar) {
    melding.push('Stap 4: OVERGESLAGEN — data niet betrouwbaar, geen reminders vandaag.');
    logRegel('fout', {}, 'mislukt', 'reminders overgeslagen wegens onbetrouwbare data');
  } else {
    const beslissing = bepaalReminders(rijen, vandaag, config);
    const resultaat  = verstuurReminders(rijen, beslissing.teVersturen, vandaag, config, 'reminder-automatisch');

    rijen = resultaat.rijen;
    melding.push('Stap 4: ' + resultaat.verstuurd + ' verstuurd, ' + resultaat.mislukt + ' mislukt.');

    if (beslissing.afgekapt > 0) {
      melding.push('  LET OP: ' + beslissing.afgekapt + ' reminder(s) afgekapt door max_mails_per_run.');
      logRegel('fout', {}, 'mislukt', beslissing.afgekapt + ' reminders afgekapt door de bovengrens');
    }
  }

  // Tussentijds wegschrijven: de verzonden reminders en bijgewerkte tellers van stap 4
  // zijn nu bewaard, ook als de run hierna nog vastloopt.
  _schrijfMetWachter(gelezenRijen, rijen, 'na stap 4 (reminders)', melding);

  // Stap 5 -- dashboard
  bouwDashboard(rijen);
  melding.push('Stap 5: dashboard verversd.');

  // Stap 6 -- Financieel-rapport (huidig seizoen). Onafhankelijk van dataBetrouwbaar
  // en van reminders/Ixly/Action Type hierboven -- dit is een puur afgeleid,
  // read-only rapport uit de losse orderregels, geen deel van de Deelnemers-sheet.
  let regels = [];
  let seizoen = '';
  // Alleen true na een geslaagde ophaling: zonder orderregels zijn de cycli van de
  // kinderen onbekend en slaat stap 8 de teamwerkboeken over (ADR-022).
  let regelsOpgehaald = false;
  try {
    seizoen = bepaalSeizoen(vandaag);
    // Eén ophaling voor Financieel (vanaf 1 juni) en de teamindeling per cyclus (vanaf
    // 1 mei, ADR-022). Financieel filtert zelf op zijn eigen venster.
    regels  = haalOrderRegels(startdatumOrderregels(
      seizoenStartdatum(seizoen), '20' + bepaalTeamSeizoen(vandaag).slice(0, 2) + '-05-01'));
    regelsOpgehaald = true;
    // De deelnemersrijen gaan mee voor bedrag_correctie: een handmatig ingevuld
    // seizoenstotaal in die kolom overrult de WooCommerce-bedragen van dat kind.
    schrijfFinancieel(berekenFinancieel(regels, config.mapping, seizoen, rijen));
    melding.push('Stap 6: Financieel-rapport ververst (' + regels.length + ' orderregels, seizoen ' + seizoen + ').');
  } catch (fout) {
    melding.push('Stap 6 MISLUKT: ' + fout.message);
    logRegel('fout', {}, 'mislukt', 'financieel: ' + fout.message);
  }

  // Stap 7 -- MiniMove: aankopen + aanwezigheid. Hergebruikt de orderregels van
  // Stap 6 hierboven (CONVENTIONS-regel 2: geen tweede WooCommerce-catalogus-
  // ophaling binnen dezelfde run). Eigen try/catch: een fout hier mag Financieel
  // en de rest van de run niet blokkeren, en andersom.
  try {
    // Alleen de regels vanaf 1 juni, zoals vóór ADR-022: de mei-orders zijn voor de
    // teamindeling opgehaald en mogen in MiniMove niets verschuiven.
    const minimoveRegels = regels.filter(function (regel) {
      return regel.datum >= seizoenStartdatum(seizoen);
    });
    const minimoveIngest = upsertMiniMoveDeelnemers(leesMiniMoveDeelnemers(), minimoveRegels, config.mapping);
    schrijfMiniMoveDeelnemers(minimoveIngest.rijen);
    synchroniseerMiniMoveAanwezigheid(minimoveIngest.rijen, config.minimove_kalender);
    melding.push('Stap 7: MiniMove bijgewerkt (' + minimoveIngest.rijen.length + ' deelnemer(s) x cyclus).');

    if (minimoveIngest.controleren.length) {
      // Zelfde kolomvorm als Stap 1 hierboven (order_id, datum, naam_kind,
      // ouder_email, reden) zodat beide bronnen in hetzelfde "Controleren"-tabblad
      // netjes onder elkaar staan -- haalOrderRegels() levert geen ouder_email,
      // vandaar de lege placeholder.
      const regelsControleren = minimoveIngest.controleren.map(function (c) {
        return [c.order_id, c.datum, c.naam_kind, '', c.reden];
      });
      voegNieuweToe('Controleren', regelsControleren, [0]);
      melding.push('  ' + minimoveIngest.controleren.length + ' order(s) naar Controleren.');
    }
  } catch (fout) {
    melding.push('Stap 7 MISLUKT: ' + fout.message);
    logRegel('fout', {}, 'mislukt', 'minimove: ' + fout.message);
  }

  // Stap 8 -- Ixly-scores ophalen en de teamindeling verversen. Eigen try/catch: een
  // Ixly-storing, een ontbrekend werkboek-ID of een ingetrokken toegang mag NIET via
  // dataBetrouwbaar alle reminders van die dag blokkeren. Staat ná stap 3, zodat een
  // kind dat vandaag afrondt in dezelfde run zijn scores krijgt.
  try {
    const scores = haalScoresOp(rijen, config.ixly_batch_per_run, vandaag);
    const geschreven = schrijfIxlyScores(scores.rijen, scores.opgehaald);
    if (geschreven.waarschuwing) {
      melding.push('  ' + geschreven.waarschuwing);
    }
    melding.push('Stap 8: ' + scores.opgehaald + ' nieuwe score(s) opgehaald.');
    if (scores.zonderScores) {
      // Zichtbaar in het runlog: deze kinderen zijn wél bevraagd maar leverden (nog)
      // geen volledige scores op. Blijft normaal een dag of wat staan tot Ixly de
      // scores berekend heeft; blijft het staan, dan is er iets anders aan de hand.
      melding.push('  ' + scores.zonderScores +
        ' deelnemer(s) leverden nog geen volledige scores op.');
    }

    // bepaalTeamSeizoen() = de 1-MEIgrens, de seizoensomslag die Grovia zelf hanteert.
    // Sinds ADR-021 gelijk aan het seizoen-veld van Deelnemers (bepaalInschrijfSeizoen).
    // NIET de 1-augustusgrens van bepaalSeizoen() hierboven en ook niet de 1-junigrens
    // van Financieel.gs in stap 6: de lichting die dit seizoen traint schrijft zich al in
    // het voorjaar in. Zie de docblock bij bepaalTeamSeizoen in Teams.gs.
    if (moetTeamindelingOverslaan(regelsOpgehaald)) {
      melding.push('Stap 8: teamindeling overgeslagen, orderregels ontbreken (stap 6 mislukt).');
      return melding.join('\n');
    }
    const huidigSeizoen = bepaalTeamSeizoen(vandaag);
    // Per kind de cycli uit zijn eigen orders, voor de indeling per cyclus (ADR-022).
    const metCycli = voegCycliToe(rijen, regels, config.mapping.fases);
    const indeling = bouwSegmenten(metCycli, scores.rijen, config, huidigSeizoen);
    // Vóór de tellingen van de tabbladen: valt er een hele lichting buiten de grens, dan
    // moet dat bovenaan staan en niet onder een rij groepsaantallen verdwijnen.
    melding.push.apply(melding,
      seizoenWaarschuwingen(indeling.andereSeizoenen, huidigSeizoen).map(function (regel) {
        return '  ' + regel;
      }));
    melding.push.apply(melding,
      schrijfTeamindeling(config, indeling.segmenten, indeling.zonderIndeling, vandaag));
  } catch (fout) {
    melding.push('Stap 8 MISLUKT: ' + fout.message);
    logRegel('fout', {}, 'mislukt', 'teamindeling: ' + fout.message);
  }

  return melding.join('\n');
}

/**
 * schrijfDeelnemers met de geboortedatum-wachter ervoor: zet onderweg geleegde
 * geboortedatums terug (beschermGeboortedatums, Deelnemers.gs) en meldt het herstel
 * mét stapnaam in het runlog en het Log-tabblad. Zo kan de run een gevulde
 * geboortedatum nooit meer legen, en wijst een melding meteen de schuldige stap aan.
 *
 * @param {Object[]} gelezenRijen momentopname van na leesDeelnemers()
 * @param {Object[]} rijen de weg te schrijven rijen (worden zo nodig gemuteerd)
 * @param {string} stap bijv. 'na stap 1 (ingest)'
 * @param {string[]} melding het runlog
 */
function _schrijfMetWachter(gelezenRijen, rijen, stap, melding) {
  const hersteld = beschermGeboortedatums(gelezenRijen, rijen);
  if (hersteld) {
    const tekst = 'WACHTER: ' + hersteld + ' geleegde geboortedatum(s) teruggezet ' + stap + '.';
    melding.push('  ' + tekst);
    logRegel('fout', {}, 'mislukt', tekst);
  }
  schrijfDeelnemers(rijen);
}

/**
 * Vanaf welke datum orders ophalen. Een dag overlap tegen randgevallen rond middernacht.
 *
 * @param {Object[]} rijen
 * @param {Object} config uit leesConfig()
 * @return {string} 'YYYY-MM-DD'
 */
function _sindsDatum(rijen, config) {
  if (!rijen.length) {
    return config.sinds_fallback;
  }

  const datums = rijen
    .map(function (r) { return r.uitgenodigd_op; })
    .filter(String)
    .sort();

  const laatste = datums[datums.length - 1];
  const dag = new Date(laatste + 'T00:00:00');
  dag.setDate(dag.getDate() - 1);

  return Utilities.formatDate(dag, Session.getScriptTimeZone(), 'yyyy-MM-dd');
}

function _vandaagTekst() {
  return Utilities.formatDate(new Date(), Session.getScriptTimeZone(), 'yyyy-MM-dd');
}

/**
 * TIJDELIJK, eenmalig te draaien: vult geboortedatum_kind/club/team met
 * terugwerkende kracht voor rijen die al bestonden vóórdat deze drie kolommen
 * toegevoegd zijn.
 *
 * Zelfde bewezen bulk-patroon als destijds vulRolProductBedragVoorBestaandeRijen
 * (git-historie f29873d): ÉÉN haalOrders()-aanroep voor alle orders, geen aanroep
 * per rij -- dat triggerde toen al na de eerste aanroep een WAF-403.
 *
 * Doorloopt per rij ALLE order_ids (niet alleen de eerste) en pakt per veld de
 * eerste order die het heeft -- zelfde vul-als-leeg-regel als upsertDeelnemers
 * (Deelnemers.gs), bewust NIET "eerste order telt": club/team bestaan pas als
 * checkoutveld sinds ergens tussen 2026-05-17 en 2026-06-05, dus de vroegste order
 * van een rij mist ze soms terwijl een latere order van hetzelfde kind ze wel heeft.
 * Zie docs/superpowers/specs/2026-08-12-geboortedatum-club-team-design.md.
 *
 * Raakt een rij niet aan als alle drie al gevuld zijn (onschadelijk om per ongeluk
 * twee keer te draaien). Na gebruik weer uit dit bestand verwijderen.
 */
function vulGeboortedatumClubTeamVoorBestaandeRijen() {
  const rijen = leesDeelnemers();

  const orders = haalOrders('2020-01-01');
  const opOrderId = {};
  orders.forEach(function (order) {
    opOrderId[order.order_id] = order;
  });

  let bijgewerkt = 0;
  const nietGevonden = [];

  rijen.forEach(function (rij) {
    if (rij.geboortedatum_kind && rij.club && rij.team) {
      return;
    }

    const bijbehorendeOrders = rij.order_ids.map(function (id) { return opOrderId[id]; }).filter(Boolean);
    if (!bijbehorendeOrders.length) {
      nietGevonden.push(rij.naam_kind + ' (orders ' + rij.order_ids.join(',') + ')');
      return;
    }

    const vantevoren = [rij.geboortedatum_kind, rij.club, rij.team].join('|');

    bijbehorendeOrders.forEach(function (order) {
      if (!rij.geboortedatum_kind && order.geboortedatum_kind) {
        rij.geboortedatum_kind = order.geboortedatum_kind;
      }
      if (!rij.club && order.club) {
        rij.club = order.club;
      }
      if (!rij.team && order.team) {
        rij.team = order.team;
      }
    });

    if (vantevoren !== [rij.geboortedatum_kind, rij.club, rij.team].join('|')) {
      bijgewerkt++;
    }
  });

  schrijfDeelnemers(rijen);

  const samenvatting = bijgewerkt + ' rij(en) bijgewerkt.' +
    (nietGevonden.length ? ' Niet gevonden: ' + nietGevonden.join(', ') : '');

  Logger.log(samenvatting);
  return samenvatting;
}
