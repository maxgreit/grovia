/**
 * Pure upsert-logica voor het Deelnemers-tabblad.
 *
 * Dit bestand raakt bewust geen SpreadsheetApp of UrlFetchApp aan, zodat de logica
 * met `node --test tests/gs/` te testen is. Alle Sheet-toegang zit in Sheet.gs.
 */

/**
 * Zet een naam om naar een slug voor gebruik als rij-identiteit.
 *
 * Hoeft NIET identiek te zijn aan grovia_naam_slug() in PHP: deze slug wordt nergens
 * met een PHP-waarde vergeleken en dient alleen om rijen binnen dit werkboek te
 * identificeren. Vereiste is enkel dat hij consistent is met zichzelf.
 *
 * @param {string} naam
 * @return {string}
 */
function naarSlug(naam) {
  return String(naam || '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '');
}

/**
 * Bepaal de seizoencode uit een datum. Augustus is de start van een nieuw seizoen.
 *
 * @param {string} datum 'YYYY-MM-DD'
 * @return {string} bijv. '2526'
 */
function bepaalSeizoen(datum) {
  const jaar  = Number(String(datum).slice(0, 4));
  const maand = Number(String(datum).slice(5, 7));
  const start = maand >= 8 ? jaar : jaar - 1;
  return String(start).slice(2) + String(start + 1).slice(2);
}

/**
 * Seizoen van een Deelnemers-rij: kantelt op 1 MEI, Grovia's eigen seizoensomslag
 * (ADR-014). Gelijk aan de seizoencode van de FunnelKit-tags (ADR-020) en aan
 * bepaalTeamSeizoen() in Teams.gs. De C1-voorverkoop in mei-juli hoort bij het seizoen
 * dat erna start; met de 1-augustusgrens kreeg zo'n kind bij zijn C2-order een tweede
 * rij met de testen op "niet af", en dus reminders voor een test die al gedaan was
 * (ADR-021).
 *
 * Bewust een eigen functie naast bepaalSeizoen(): die houdt de 1-augustusgrens voor
 * MiniMove.gs en stap 6 (Financieel), die hier niet mee mogen schuiven.
 *
 * @param {string} datum 'YYYY-MM-DD'
 * @return {string} bijv. '2627'
 */
function bepaalInschrijfSeizoen(datum) {
  const jaar  = Number(String(datum).slice(0, 4));
  const maand = Number(String(datum).slice(5, 7));
  const start = maand >= 5 ? jaar : jaar - 1;
  return String(start).slice(2) + String(start + 1).slice(2);
}

/**
 * Voeg orders samen met de bestaande rijen.
 *
 * @param {Object[]} bestaandeRijen rijen zoals gelezen uit het Deelnemers-tabblad
 * @param {Object[]} orders genormaliseerde orders uit Woo.gs
 * @param {Object} mapping {scholen, fases, uitgesloten, rollen} uit het Config-tabblad
 * @return {{rijen: Object[], controleren: Object[]}}
 */
function upsertDeelnemers(bestaandeRijen, orders, mapping) {
  const rijen = bestaandeRijen.map(function (r) {
    return Object.assign({}, r, { order_ids: r.order_ids.slice() });
  });
  const controleren = [];

  const index = {};
  rijen.forEach(function (rij, i) {
    index[rij.seizoen + '|' + rij.naam_slug] = i;
  });

  // Een geboortedatum verandert nooit, dus een nieuwe seizoensrij mag hem overnemen
  // van de rij van een eerder seizoen (geconstateerd 2026-08-26: de 2627-rijen kwamen
  // massaal leeg binnen terwijl de 2526-rij van hetzelfde kind gevuld was). Club en
  // team erven bewust NIET mee -- die kunnen per seizoen echt wijzigen.
  const geboortedatumPerSlug = _geboortedatumPerSlug(rijen);

  orders.forEach(function (order) {
    const categorieen = order.categorieen || [];

    if (categorieen.some(function (c) { return mapping.uitgesloten.indexOf(c) !== -1; })) {
      return;
    }

    let vereniging = '';
    categorieen.forEach(function (c) {
      if (!vereniging && mapping.scholen[c]) {
        vereniging = mapping.scholen[c];
      }
    });

    // MiniMove doet niet mee aan de testen en komt dus niet in de administratie.
    if (vereniging === 'MM') {
      return;
    }

    // Speler/Keeper zit als losse WooCommerce-categorie naast de schoolcategorie
    // (bijv. "Keeperstraining" naast "Kolping Academie"), dus zelfde opzoekpatroon
    // als vereniging hierboven, met een eigen mappingtabel.
    let rol = '';
    categorieen.forEach(function (c) {
      if (!rol && mapping.rollen[c]) {
        rol = mapping.rollen[c];
      }
    });

    const slug = naarSlug(order.naam_kind);

    if (!vereniging || !slug) {
      controleren.push({
        order_id: order.order_id,
        datum: order.datum,
        naam_kind: order.naam_kind || '',
        ouder_email: order.ouder_email || '',
        reden: !slug ? 'geen naam kind' : 'geen bekende vereniging'
      });
      return;
    }

    const seizoen = bepaalInschrijfSeizoen(order.datum);
    const sleutel = seizoen + '|' + slug;

    // Een verlenging van een abonnement telt niet als nieuwe inschrijving: alleen in
    // een seizoen waarin het kind nog geen rij heeft (de eerste verlenging in een nieuw
    // seizoen, die ook de test start) komt er een rij (GRO-113, ADR-033).
    if (order.verlenging && index[sleutel] !== undefined) {
      return;
    }

    if (index[sleutel] === undefined) {
      rijen.push({
        seizoen: seizoen,
        naam_slug: slug,
        naam_kind: order.naam_kind,
        vereniging: vereniging,
        rol: rol,
        ouder_naam: order.ouder_naam || '',
        ouder_email: order.ouder_email || '',
        order_ids: [String(order.order_id)],
        code: String(order.order_id),
        uitgenodigd_op: order.datum,
        product: order.product || '',
        bedrag: order.bedrag || 0,
        // Handmatige kolom: leeg = WooCommerce is de waarheid; gevuld = dit is het
        // seizoenstotaal van dit kind voor het Financieel-rapport (Financieel.gs).
        // De code vult of wijzigt deze kolom nooit.
        bedrag_correctie: '',
        action_type_af: false,
        action_type_op: '',
        action_type: '',
        ixly_af: false,
        ixly_op: '',
        reminders_verzonden: 0,
        laatste_reminder_op: '',
        laatste_poging_op: '',
        // Leeg = nog nooit gecontroleerd bij Ixly, dus hoogste prioriteit in
        // kiesTeControlerenIndexen() (IxlyStatus.gs).
        ixly_laatste_gecontroleerd_op: '',
        // Array {naam, assignment_uuid} per Ixly-taak -- leeg als de order geen
        // _grovia_ixly_taken order-meta had (bijv. vóór deze fix aangemaakt).
        ixly_taken: parseIxlyTaken(order.ixly_taken),
        // Uit checkoutvelden ('Geboortedatum kind'/'Vereniging'/'Team'), niet de
        // productcategorie -- 'club' is de échte voetbalclub, niet te verwarren met
        // 'vereniging' hierboven (de academie-code KA/SU/MM). Leeg bij orders van
        // vóór deze velden bestonden, geen bug.
        geboortedatum_kind: order.geboortedatum_kind || geboortedatumPerSlug[slug] || '',
        club: order.club || '',
        team: order.team || ''
      });
      index[sleutel] = rijen.length - 1;
      return;
    }

    const rij = rijen[index[sleutel]];
    const id  = String(order.order_id);

    if (rij.order_ids.indexOf(id) === -1) {
      rij.order_ids.push(id);
      rij.order_ids.sort(function (a, b) { return Number(a) - Number(b); });
    }

    // De uitnodiging ging op de eerste order uit; code, datum, product, bedrag en rol
    // volgen die order (zelfde "eerste order telt"-regel als code/uitgenodigd_op).
    rij.code = rij.order_ids[0];
    if (order.datum < rij.uitgenodigd_op) {
      rij.uitgenodigd_op = order.datum;
      rij.product = order.product || '';
      rij.bedrag  = order.bedrag || 0;
      if (rol) {
        rij.rol = rol;
      }
    }

    // Alleen vullen als de rij nog leeg staat -- nooit een al bewaarde waarde
    // overschrijven. Vangt de race op waarbij de order-meta pas een dag later
    // (via modified_after) binnenkomt, of een vervolgorder voor hetzelfde kind
    // wél _grovia_ixly_taken heeft terwijl de rij nog leeg staat.
    if ((!rij.ixly_taken || !rij.ixly_taken.length) && order.ixly_taken) {
      rij.ixly_taken = parseIxlyTaken(order.ixly_taken);
    }

    // Zelfde vul-als-leeg-regel als ixly_taken hierboven, bewust NIET het
    // datumvergelijkings-patroon van product/bedrag/rol: dat zou een rij voor altijd
    // leeg laten als precies de vroegste order dit veld mist (geverifieerd: club/team
    // bestaan pas als checkoutveld sinds ergens tussen 2026-05-17 en 2026-06-05).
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

  return { rijen: rijen, controleren: controleren };
}

/**
 * @param {Object[]} rijen
 * @return {Object} naam_slug -> eerste gevulde geboortedatum_kind
 */
function _geboortedatumPerSlug(rijen) {
  const kaart = {};
  rijen.forEach(function (rij) {
    if (rij.geboortedatum_kind && !kaart[rij.naam_slug]) {
      kaart[rij.naam_slug] = rij.geboortedatum_kind;
    }
  });
  return kaart;
}

/**
 * Vult lege geboortedatum_kind-velden vanuit de rij van hetzelfde kind in een ander
 * seizoen. Muteert de rijen in place. Draait elke dagelijkse run (Dagelijks.gs, stap 1):
 * zo herstelt ook een rij die al leeg was aangemaakt vóór deze fix, of waarvan de
 * oude seizoensrij pas later handmatig gevuld wordt.
 *
 * @param {Object[]} rijen
 * @return {number} aantal bijgewerkte rijen
 */
function erfGeboortedatums(rijen) {
  const kaart = _geboortedatumPerSlug(rijen);
  let bijgewerkt = 0;

  rijen.forEach(function (rij) {
    if (!rij.geboortedatum_kind && kaart[rij.naam_slug]) {
      rij.geboortedatum_kind = kaart[rij.naam_slug];
      bijgewerkt += 1;
    }
  });

  return bijgewerkt;
}

/**
 * Wachter vlak vóór elk wegschrijven (Dagelijks.gs): een rij die bij het lezen een
 * gevulde geboortedatum had mag hem tijdens de run nooit verliezen. Gebeurt dat toch
 * ergens stroomopwaarts, dan wordt de gelezen waarde teruggezet -- de aanroeper meldt
 * het herstel in het runlog, zodat de schuldige stap zichtbaar wordt.
 *
 * Aanleiding 2026-08-26: geboortedatums liepen herhaaldelijk leeg terwijl geen enkele
 * bekende schrijver dat kon verklaren. Deze wachter maakt legen onmogelijk én meetbaar.
 *
 * @param {Object[]} gelezen rijen zoals aan het begin van de run gelezen
 * @param {Object[]} teSchrijven rijen zoals ze weggeschreven gaan worden (gemuteerd)
 * @return {number} aantal teruggezette geboortedatums
 */
function beschermGeboortedatums(gelezen, teSchrijven) {
  const gelezenPerSleutel = {};
  (gelezen || []).forEach(function (rij) {
    if (rij.geboortedatum_kind) {
      gelezenPerSleutel[rij.seizoen + '|' + rij.naam_slug] = rij.geboortedatum_kind;
    }
  });

  let hersteld = 0;
  (teSchrijven || []).forEach(function (rij) {
    const origineel = gelezenPerSleutel[rij.seizoen + '|' + rij.naam_slug];
    if (origineel && !rij.geboortedatum_kind) {
      rij.geboortedatum_kind = origineel;
      hersteld += 1;
    }
  });

  return hersteld;
}

/**
 * Vult lege geboortedatums uit het script-eigen tabblad "Geboortedatums" (Sheet.gs:
 * leesGeboortedatums). Dit is het vangnet voor leeglopen TUSSEN twee runs door
 * (menselijke sorteer-/plakacties, september 2026); de wachter hierboven dekt alleen
 * leeglopen bínnen een run. Sleutel is naam_slug zonder seizoen: een geboortedatum
 * verandert nooit, dezelfde aanname als erfGeboortedatums.
 *
 * @param {Object[]} rijen deelnemersrijen (gemuteerd)
 * @param {Object[]} bron rijen {naam_slug, geboortedatum_kind, bijgewerkt_op}
 * @return {number} aantal teruggezette geboortedatums
 */
function vulUitGeboortedatums(rijen, bron) {
  const perSlug = {};
  (bron || []).forEach(function (b) {
    if (b.naam_slug && b.geboortedatum_kind) {
      perSlug[b.naam_slug] = b.geboortedatum_kind;
    }
  });

  let teruggezet = 0;
  (rijen || []).forEach(function (rij) {
    if (!rij.geboortedatum_kind && perSlug[rij.naam_slug]) {
      rij.geboortedatum_kind = perSlug[rij.naam_slug];
      teruggezet += 1;
    }
  });
  return teruggezet;
}

/**
 * Nieuwe bronlijst: bestaande bronrijen plus/overschreven door elke deelnemersrij mét
 * geboortedatum. Verwijdert nooit iets -- de bron mag alleen groeien of preciezer
 * worden, anders lekt een fout in Deelnemers door naar het vangnet.
 *
 * @param {Object[]} rijen deelnemersrijen
 * @param {Object[]} bron huidige bronrijen (niet gemuteerd)
 * @param {string} vandaag 'yyyy-MM-dd'
 * @return {Object[]} nieuwe bronrijen {naam_slug, geboortedatum_kind, bijgewerkt_op}
 */
function werkGeboortedatumsBij(rijen, bron, vandaag) {
  const resultaat = (bron || []).map(function (b) { return Object.assign({}, b); });
  const indexPerSlug = {};
  resultaat.forEach(function (b, i) { indexPerSlug[b.naam_slug] = i; });

  (rijen || []).forEach(function (rij) {
    if (!rij.naam_slug || !rij.geboortedatum_kind) {
      return;
    }
    const nieuw = { naam_slug: rij.naam_slug, geboortedatum_kind: rij.geboortedatum_kind, bijgewerkt_op: vandaag };
    if (indexPerSlug[rij.naam_slug] !== undefined) {
      resultaat[indexPerSlug[rij.naam_slug]] = nieuw;
    } else {
      indexPerSlug[rij.naam_slug] = resultaat.length;
      resultaat.push(nieuw);
    }
  });
  return resultaat;
}

/**
 * EENMALIG (ADR-021): zet rijen die nog met de 1-augustusgrens gestempeld zijn om naar
 * het seizoen van bepaalInschrijfSeizoen(uitgenodigd_op). Bestaat er al een rij van
 * hetzelfde kind in dat seizoen (zijn C2- of C3-order), dan worden beide samengevoegd
 * tot één rij: één rij per kind per seizoen, met alle orders in order_ids.
 *
 * Samenvoegen volgt de "eerste order telt"-regel van upsertDeelnemers: code,
 * uitgenodigd_op, product, bedrag, rol, ouder en het reminder-schema komen van de
 * vroegste rij. Een test die in één van beide rijen af is, is af; de datum en uitkomst
 * komen dan van die rij (de vroegste als beide af zijn). Lege velden worden aangevuld
 * uit de andere rij. Twee verschillende handmatige bedrag_correcties worden niet
 * opgeteld maar gemeld; de vroegste blijft staan.
 *
 * Idempotent: een tweede run vindt niets meer om te doen.
 *
 * @param {Object[]} rijen rijen uit leesDeelnemers()
 * @return {{rijen: Object[], omgezet: number, samengevoegd: number, conflicten: string[]}}
 */
function herstelSeizoenen(rijen) {
  const kopie = rijen.map(function (r) {
    return Object.assign({}, r, { order_ids: (r.order_ids || []).slice() });
  });
  kopie.forEach(function (rij) {
    if (rij.uitgenodigd_op) {
      rij._doel = bepaalInschrijfSeizoen(rij.uitgenodigd_op);
    } else {
      rij._doel = String(rij.seizoen || '');
    }
  });

  const perSleutel = {};
  const volgorde = [];
  let omgezet = 0;
  let samengevoegd = 0;
  const conflicten = [];

  kopie.forEach(function (rij) {
    const sleutel = rij._doel + '|' + rij.naam_slug;
    if (perSleutel[sleutel] === undefined) {
      perSleutel[sleutel] = rij;
      volgorde.push(sleutel);
      return;
    }
    perSleutel[sleutel] = _voegRijenSamen(perSleutel[sleutel], rij, sleutel, conflicten);
    samengevoegd += 1;
  });

  const resultaat = volgorde.map(function (sleutel) {
    const rij = perSleutel[sleutel];
    if (String(rij.seizoen) !== rij._doel && !rij._samengevoegd) {
      omgezet += 1;
    }
    rij.seizoen = rij._doel;
    delete rij._doel;
    delete rij._samengevoegd;
    return rij;
  });

  return { rijen: resultaat, omgezet: omgezet, samengevoegd: samengevoegd, conflicten: conflicten };
}

function _voegRijenSamen(a, b, sleutel, conflicten) {
  const vroeg = String(a.uitgenodigd_op) <= String(b.uitgenodigd_op) ? a : b;
  const laat  = vroeg === a ? b : a;
  const rij = Object.assign({}, vroeg);

  rij.order_ids = vroeg.order_ids.concat(laat.order_ids.filter(function (id) {
    return vroeg.order_ids.indexOf(id) === -1;
  }));
  rij.order_ids.sort(function (x, y) { return Number(x) - Number(y); });
  rij.code = rij.order_ids[0];

  ['action_type', 'ixly'].forEach(function (test) {
    if (!vroeg[test + '_af'] && laat[test + '_af']) {
      rij[test + '_af'] = true;
      rij[test + '_op'] = laat[test + '_op'];
      if (test === 'action_type') {
        rij.action_type = laat.action_type;
      }
    }
  });

  ['laatste_reminder_op', 'laatste_poging_op', 'ixly_laatste_gecontroleerd_op'].forEach(function (veld) {
    if (String(laat[veld] || '') > String(rij[veld] || '')) {
      rij[veld] = laat[veld];
    }
  });

  if (!rij.ixly_taken || !rij.ixly_taken.length) {
    rij.ixly_taken = laat.ixly_taken;
  }
  ['geboortedatum_kind', 'club', 'team', 'reminder_anker'].forEach(function (veld) {
    if (!rij[veld] && laat[veld]) {
      rij[veld] = laat[veld];
    }
  });

  const correctieVroeg = vroeg.bedrag_correctie;
  const correctieLaat  = laat.bedrag_correctie;
  if (correctieVroeg === '' || correctieVroeg === undefined || correctieVroeg === null) {
    rij.bedrag_correctie = correctieLaat;
  } else if (correctieLaat !== '' && correctieLaat !== undefined && correctieLaat !== null &&
             String(correctieLaat) !== String(correctieVroeg)) {
    conflicten.push(sleutel + ': bedrag_correctie ' + correctieVroeg + ' en ' + correctieLaat +
      ', ' + correctieVroeg + ' gehouden');
  }

  rij._samengevoegd = true;
  return rij;
}

// Alleen voor `node --test`; Apps Script kent `module` niet en slaat dit over.
if (typeof module !== 'undefined') {
  module.exports = {
    upsertDeelnemers: upsertDeelnemers,
    erfGeboortedatums: erfGeboortedatums,
    beschermGeboortedatums: beschermGeboortedatums,
    vulUitGeboortedatums: vulUitGeboortedatums,
    werkGeboortedatumsBij: werkGeboortedatumsBij,
    naarSlug: naarSlug,
    bepaalSeizoen: bepaalSeizoen,
    bepaalInschrijfSeizoen: bepaalInschrijfSeizoen,
    herstelSeizoenen: herstelSeizoenen
  };
}
