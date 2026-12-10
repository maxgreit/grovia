/**
 * Tests voor de pure upsert-logica.
 * Gebruik: node --test tests/gs/
 */
const test = require('node:test');
const assert = require('node:assert');
const { parseIxlyTaken } = require('../../google-apps-script/deelnemers/Sheet.gs');
global.parseIxlyTaken = parseIxlyTaken;
const { upsertDeelnemers, erfGeboortedatums, beschermGeboortedatums, herstelSeizoenen } = require('../../google-apps-script/deelnemers/Deelnemers.gs');

const MAPPING = {
  scholen: { 'kolping-academie': 'KA', 'schagen-united': 'SU', 'minimove': 'MM' },
  fases: { 'cyclus-1': 'C1', 'cyclus-2': 'C2' },
  uitgesloten: ['evenement', 'proef-training'],
  rollen: { 'voetbaltraining': 'Speler', 'keeperstraining': 'Keeper' }
};

function order(overschrijf) {
  return Object.assign({
    order_id: '935',
    datum: '2026-08-01',
    naam_kind: 'Freddie Rood',
    ouder_naam: 'Max Rood',
    ouder_email: 'max@test.nl',
    categorieen: ['kolping-academie', 'voetbaltraining'],
    fase: 'cyclus-1',
    product: 'Voetbaltraining - Kolping Academie',
    bedrag: 160
  }, overschrijf);
}

test('nieuwe order geeft een nieuwe rij', () => {
  const { rijen } = upsertDeelnemers([], [order()], MAPPING);
  assert.strictEqual(rijen.length, 1);
  assert.strictEqual(rijen[0].naam_slug, 'freddie-rood');
  assert.strictEqual(rijen[0].vereniging, 'KA');
  assert.strictEqual(rijen[0].code, '935');
  // De default-datum van order() is '2026-08-01' — dat valt volgens bepaalSeizoen()
  // (bevestigd door de test "seizoen kantelt in augustus" hieronder) in seizoen
  // 2026/2027 ('2627'), niet '2526'. De brief gaf hier '2526' op, wat in strijd is
  // met diezelfde bepaalSeizoen()-logica bij hetzelfde datum-input. Gecorrigeerd
  // naar '2627' zodat de tests onderling consistent zijn; zie rapport voor detail.
  assert.strictEqual(rijen[0].seizoen, '2627');
});

test('rol/product/bedrag komen van de order', () => {
  const { rijen } = upsertDeelnemers([], [order()], MAPPING);
  assert.strictEqual(rijen[0].rol, 'Speler');
  assert.strictEqual(rijen[0].product, 'Voetbaltraining - Kolping Academie');
  assert.strictEqual(rijen[0].bedrag, 160);
});

test('keeperstraining-categorie geeft rol Keeper', () => {
  const { rijen } = upsertDeelnemers(
    [],
    [order({ categorieen: ['kolping-academie', 'keeperstraining'] })],
    MAPPING
  );
  assert.strictEqual(rijen[0].rol, 'Keeper');
});

test('onbekende rol-categorie laat rol leeg', () => {
  const { rijen } = upsertDeelnemers(
    [],
    [order({ categorieen: ['kolping-academie'] })],
    MAPPING
  );
  assert.strictEqual(rijen[0].rol, '');
});

test('product/bedrag/rol volgen de eerste order, niet een latere', () => {
  const eerste = upsertDeelnemers([], [order({ datum: '2026-08-01' })], MAPPING).rijen;
  const { rijen } = upsertDeelnemers(
    eerste,
    [order({
      order_id: '941', datum: '2026-09-01',
      categorieen: ['kolping-academie', 'keeperstraining'],
      product: 'Keeperstraining - Kolping Academie', bedrag: 555
    })],
    MAPPING
  );

  assert.strictEqual(rijen[0].product, 'Voetbaltraining - Kolping Academie');
  assert.strictEqual(rijen[0].bedrag, 160);
  assert.strictEqual(rijen[0].rol, 'Speler');
});

test('een eerdere order (terugwerkend) werkt product/bedrag/rol wél bij', () => {
  const eerste = upsertDeelnemers([], [order({ datum: '2026-08-15' })], MAPPING).rijen;
  const { rijen } = upsertDeelnemers(
    eerste,
    [order({
      order_id: '941', datum: '2026-08-01',
      categorieen: ['kolping-academie', 'keeperstraining'],
      product: 'Keeperstraining - Kolping Academie', bedrag: 555
    })],
    MAPPING
  );

  assert.strictEqual(rijen[0].product, 'Keeperstraining - Kolping Academie');
  assert.strictEqual(rijen[0].bedrag, 555);
  assert.strictEqual(rijen[0].rol, 'Keeper');
  assert.strictEqual(rijen[0].uitgenodigd_op, '2026-08-01');
});

test('tweede order van hetzelfde kind komt bij order_ids, geen nieuwe rij', () => {
  const eerste = upsertDeelnemers([], [order()], MAPPING).rijen;
  const { rijen } = upsertDeelnemers(eerste, [order({ order_id: '941', datum: '2026-09-01' })], MAPPING);

  assert.strictEqual(rijen.length, 1);
  assert.deepStrictEqual(rijen[0].order_ids, ['935', '941']);
});

test('code blijft het laagste order_id', () => {
  const eerste = upsertDeelnemers([], [order({ order_id: '941' })], MAPPING).rijen;
  const { rijen } = upsertDeelnemers(eerste, [order({ order_id: '935' })], MAPPING);

  assert.strictEqual(rijen[0].code, '935');
});

test('uitgenodigd_op blijft de datum van de eerste order', () => {
  const eerste = upsertDeelnemers([], [order({ datum: '2026-08-01' })], MAPPING).rijen;
  const { rijen } = upsertDeelnemers(eerste, [order({ order_id: '941', datum: '2026-09-01' })], MAPPING);

  assert.strictEqual(rijen[0].uitgenodigd_op, '2026-08-01');
});

test('bestaande afrondingsstatus wordt niet overschreven', () => {
  const bestaand = upsertDeelnemers([], [order()], MAPPING).rijen;
  bestaand[0].action_type_af = true;
  bestaand[0].action_type = 'ISTJ';

  const { rijen } = upsertDeelnemers(bestaand, [order()], MAPPING);

  assert.strictEqual(rijen[0].action_type_af, true);
  assert.strictEqual(rijen[0].action_type, 'ISTJ');
});

test('minimove wordt overgeslagen', () => {
  const { rijen } = upsertDeelnemers([], [order({ categorieen: ['minimove', 'voetbaltraining'] })], MAPPING);
  assert.strictEqual(rijen.length, 0);
});

test('uitgesloten categorie wordt overgeslagen', () => {
  const { rijen } = upsertDeelnemers([], [order({ categorieen: ['kolping-academie', 'evenement'] })], MAPPING);
  assert.strictEqual(rijen.length, 0);
});

test('order zonder naam kind gaat naar controleren', () => {
  const { rijen, controleren } = upsertDeelnemers([], [order({ naam_kind: '' })], MAPPING);
  assert.strictEqual(rijen.length, 0);
  assert.strictEqual(controleren.length, 1);
  assert.strictEqual(controleren[0].order_id, '935');
});

test('order zonder bekende vereniging gaat naar controleren', () => {
  const { rijen, controleren } = upsertDeelnemers([], [order({ categorieen: ['iets-anders'] })], MAPPING);
  assert.strictEqual(rijen.length, 0);
  assert.strictEqual(controleren.length, 1);
});

test('seizoen kantelt op 1 mei (ADR-021)', () => {
  const april = upsertDeelnemers([], [order({ datum: '2026-04-30' })], MAPPING).rijen;
  const mei = upsertDeelnemers([], [order({ datum: '2026-05-01' })], MAPPING).rijen;

  assert.strictEqual(april[0].seizoen, '2526');
  assert.strictEqual(mei[0].seizoen, '2627');
});

test('C2-order in oktober komt in de rij van de C1-order uit juni, geen tweede rij', () => {
  const c1 = upsertDeelnemers([], [order({ order_id: '1100', datum: '2026-06-20' })], MAPPING).rijen;
  c1[0].action_type_af = true;

  const { rijen } = upsertDeelnemers(c1, [order({ order_id: '1600', datum: '2026-10-20' })], MAPPING);

  assert.strictEqual(rijen.length, 1);
  assert.deepStrictEqual(rijen[0].order_ids, ['1100', '1600']);
  assert.strictEqual(rijen[0].action_type_af, true);
});

test('nieuwe rij heeft ixly_laatste_gecontroleerd_op leeg', () => {
  // Bevinding 3: leeg = nog nooit gecontroleerd, dus hoogste prioriteit bij de
  // eerstvolgende Ixly-batch (kiesTeControlerenIndexen in IxlyStatus.gs).
  const { rijen } = upsertDeelnemers([], [order()], MAPPING);
  assert.strictEqual(rijen[0].ixly_laatste_gecontroleerd_op, '');
});

test('hetzelfde kind in een ander seizoen geeft een nieuwe rij', () => {
  const eerste = upsertDeelnemers([], [order({ datum: '2026-04-01' })], MAPPING).rijen;
  const { rijen } = upsertDeelnemers(eerste, [order({ order_id: '941', datum: '2026-09-01' })], MAPPING);

  assert.strictEqual(rijen.length, 2);
});

test('nieuwe order zet ixly_taken op basis van de order-meta', () => {
  const { rijen } = upsertDeelnemers([], [order({ ixly_taken: 'Blocks Game:39e7,Rally Game:8a4f' })], MAPPING);
  assert.deepStrictEqual(rijen[0].ixly_taken, [
    { naam: 'Blocks Game', assignment_uuid: '39e7' },
    { naam: 'Rally Game', assignment_uuid: '8a4f' }
  ]);
});

test('order zonder ixly_taken geeft een lege array', () => {
  const { rijen } = upsertDeelnemers([], [order()], MAPPING);
  assert.deepStrictEqual(rijen[0].ixly_taken, []);
});

test('bevinding 2: vervolgorder met ixly_taken vult een bestaande lege rij bij', () => {
  const eerste = upsertDeelnemers([], [order()], MAPPING).rijen;
  assert.deepStrictEqual(eerste[0].ixly_taken, []);

  const { rijen } = upsertDeelnemers(
    eerste,
    [order({ order_id: '941', ixly_taken: 'Blocks Game:39e7,Rally Game:8a4f' })],
    MAPPING
  );

  assert.deepStrictEqual(rijen[0].ixly_taken, [
    { naam: 'Blocks Game', assignment_uuid: '39e7' },
    { naam: 'Rally Game', assignment_uuid: '8a4f' }
  ]);
});

test('bevinding 2: een al gevulde ixly_taken wordt niet overschreven door een andere order', () => {
  const eerste = upsertDeelnemers(
    [],
    [order({ ixly_taken: 'Blocks Game:oorspronkelijk-uuid' })],
    MAPPING
  ).rijen;
  assert.deepStrictEqual(eerste[0].ixly_taken, [
    { naam: 'Blocks Game', assignment_uuid: 'oorspronkelijk-uuid' }
  ]);

  const { rijen } = upsertDeelnemers(
    eerste,
    [order({ order_id: '941', ixly_taken: 'Blocks Game:ander-uuid' })],
    MAPPING
  );

  assert.deepStrictEqual(rijen[0].ixly_taken, [
    { naam: 'Blocks Game', assignment_uuid: 'oorspronkelijk-uuid' }
  ]);
});

test('nieuwe order neemt geboortedatum_kind/club/team direct over', () => {
  const { rijen } = upsertDeelnemers(
    [],
    [order({ geboortedatum_kind: '2015-10-23', club: 'Schagen united', team: '12-4' })],
    MAPPING
  );
  assert.strictEqual(rijen[0].geboortedatum_kind, '2015-10-23');
  assert.strictEqual(rijen[0].club, 'Schagen united');
  assert.strictEqual(rijen[0].team, '12-4');
});

test('order zonder deze velden geeft lege strings, geen bug -- checkoutveld bestond nog niet', () => {
  const { rijen } = upsertDeelnemers([], [order()], MAPPING);
  assert.strictEqual(rijen[0].geboortedatum_kind, '');
  assert.strictEqual(rijen[0].club, '');
  assert.strictEqual(rijen[0].team, '');
});

test('vervolgorder met deze velden vult een rij bij die ze nog niet had', () => {
  const eerste = upsertDeelnemers([], [order()], MAPPING).rijen;
  assert.strictEqual(eerste[0].club, '');

  const { rijen } = upsertDeelnemers(
    eerste,
    [order({ order_id: '941', geboortedatum_kind: '2015-10-23', club: 'Schagen united', team: '12-4' })],
    MAPPING
  );

  assert.strictEqual(rijen[0].geboortedatum_kind, '2015-10-23');
  assert.strictEqual(rijen[0].club, 'Schagen united');
  assert.strictEqual(rijen[0].team, '12-4');
});

test('een al gevulde geboortedatum_kind/club/team wordt niet overschreven door een andere order', () => {
  const eerste = upsertDeelnemers(
    [],
    [order({ geboortedatum_kind: '2015-10-23', club: 'Schagen united', team: '12-4' })],
    MAPPING
  ).rijen;

  const { rijen } = upsertDeelnemers(
    eerste,
    [order({ order_id: '941', geboortedatum_kind: '2016-01-01', club: 'Ander Team', team: '99-9' })],
    MAPPING
  );

  assert.strictEqual(rijen[0].geboortedatum_kind, '2015-10-23');
  assert.strictEqual(rijen[0].club, 'Schagen united');
  assert.strictEqual(rijen[0].team, '12-4');
});

test('een vervolgorder zonder deze velden overschrijft een al gevulde rij niet', () => {
  const eerste = upsertDeelnemers(
    [],
    [order({ geboortedatum_kind: '2015-10-23', club: 'Schagen united', team: '12-4' })],
    MAPPING
  ).rijen;

  const { rijen } = upsertDeelnemers(eerste, [order({ order_id: '941' })], MAPPING);

  assert.strictEqual(rijen[0].geboortedatum_kind, '2015-10-23');
  assert.strictEqual(rijen[0].club, 'Schagen united');
  assert.strictEqual(rijen[0].team, '12-4');
});

// --- geboortedatum erft over seizoenen heen: een geboortedatum verandert nooit, dus
// een nieuwe seizoensrij mag hem overnemen van de rij van een eerder seizoen. Club en
// team erven bewust NIET mee -- die kunnen per seizoen echt wijzigen. ---

test('nieuwe seizoensrij erft de geboortedatum van de vorige seizoensrij', () => {
  const vorigSeizoen = upsertDeelnemers(
    [],
    [order({ datum: '2025-09-01', geboortedatum_kind: '2015-10-23', club: 'Schagen united', team: '12-4' })],
    MAPPING
  ).rijen;

  const { rijen } = upsertDeelnemers(
    vorigSeizoen,
    [order({ order_id: '941', datum: '2026-08-20' })],
    MAPPING
  );

  assert.strictEqual(rijen.length, 2);
  assert.strictEqual(rijen[1].seizoen, '2627');
  assert.strictEqual(rijen[1].geboortedatum_kind, '2015-10-23');
  // Club/team erven niet mee: die kunnen per seizoen wijzigen.
  assert.strictEqual(rijen[1].club, '');
  assert.strictEqual(rijen[1].team, '');
});

test('een geboortedatum op de nieuwe order wint van de geërfde waarde', () => {
  const vorigSeizoen = upsertDeelnemers(
    [],
    [order({ datum: '2025-09-01', geboortedatum_kind: '2015-10-23' })],
    MAPPING
  ).rijen;

  const { rijen } = upsertDeelnemers(
    vorigSeizoen,
    [order({ order_id: '941', datum: '2026-08-20', geboortedatum_kind: '2015-10-24' })],
    MAPPING
  );

  assert.strictEqual(rijen[1].geboortedatum_kind, '2015-10-24');
});

test('erfGeboortedatums vult bestaande lege seizoensrijen vanuit een ander seizoen', () => {
  const rijen = [
    { seizoen: '2526', naam_slug: 'freddie-rood', geboortedatum_kind: '2015-10-23' },
    { seizoen: '2627', naam_slug: 'freddie-rood', geboortedatum_kind: '' },
    { seizoen: '2627', naam_slug: 'ander-kind', geboortedatum_kind: '' }
  ];

  const bijgewerkt = erfGeboortedatums(rijen);

  assert.strictEqual(bijgewerkt, 1);
  assert.strictEqual(rijen[1].geboortedatum_kind, '2015-10-23');
  assert.strictEqual(rijen[2].geboortedatum_kind, '');
});

test('erfGeboortedatums overschrijft een gevulde rij niet', () => {
  const rijen = [
    { seizoen: '2526', naam_slug: 'freddie-rood', geboortedatum_kind: '2015-10-23' },
    { seizoen: '2627', naam_slug: 'freddie-rood', geboortedatum_kind: '2015-10-24' }
  ];

  const bijgewerkt = erfGeboortedatums(rijen);

  assert.strictEqual(bijgewerkt, 0);
  assert.strictEqual(rijen[1].geboortedatum_kind, '2015-10-24');
});

// --- beschermGeboortedatums: wachter vlak vóór elk wegschrijven. Een gevulde
// geboortedatum mag nooit door de run geleegd worden; gebeurt dat toch ergens
// stroomopwaarts, dan wordt de gelezen waarde teruggezet en gemeld. ---

test('beschermGeboortedatums zet een onderweg geleegde geboortedatum terug', () => {
  const gelezen = [
    { seizoen: '2627', naam_slug: 'freddie-rood', geboortedatum_kind: '2015-10-23' }
  ];
  const teSchrijven = [
    { seizoen: '2627', naam_slug: 'freddie-rood', geboortedatum_kind: '' }
  ];

  const hersteld = beschermGeboortedatums(gelezen, teSchrijven);

  assert.strictEqual(hersteld, 1);
  assert.strictEqual(teSchrijven[0].geboortedatum_kind, '2015-10-23');
});

test('beschermGeboortedatums laat een bewust gevulde of gewijzigde waarde staan', () => {
  const gelezen = [
    { seizoen: '2627', naam_slug: 'a', geboortedatum_kind: '' },
    { seizoen: '2627', naam_slug: 'b', geboortedatum_kind: '2015-10-23' }
  ];
  const teSchrijven = [
    { seizoen: '2627', naam_slug: 'a', geboortedatum_kind: '2016-01-01' },
    { seizoen: '2627', naam_slug: 'b', geboortedatum_kind: '2015-10-24' }
  ];

  const hersteld = beschermGeboortedatums(gelezen, teSchrijven);

  assert.strictEqual(hersteld, 0);
  assert.strictEqual(teSchrijven[0].geboortedatum_kind, '2016-01-01');
  assert.strictEqual(teSchrijven[1].geboortedatum_kind, '2015-10-24');
});

test('beschermGeboortedatums negeert nieuwe rijen die er bij het lezen nog niet waren', () => {
  const gelezen = [];
  const teSchrijven = [
    { seizoen: '2627', naam_slug: 'nieuw-kind', geboortedatum_kind: '' }
  ];

  assert.strictEqual(beschermGeboortedatums(gelezen, teSchrijven), 0);
  assert.strictEqual(teSchrijven[0].geboortedatum_kind, '');
});

// --- bedrag_correctie: handmatige kolom, nooit door code gevuld of aangeraakt ---

test('een nieuwe rij krijgt een lege bedrag_correctie', function () {
  const { rijen } = upsertDeelnemers([], [order()], MAPPING);
  assert.strictEqual(rijen[0].bedrag_correctie, '');
});

test('een vervolgorder laat een handmatig ingevulde bedrag_correctie staan', function () {
  const eerste = upsertDeelnemers([], [order({ datum: '2026-08-01' })], MAPPING).rijen;
  eerste[0].bedrag_correctie = 100; // handmatig in de Sheet gezet
  const { rijen } = upsertDeelnemers(eerste, [order({ order_id: '941', datum: '2026-09-01' })], MAPPING);
  assert.strictEqual(rijen[0].bedrag_correctie, 100);
});

const { vulUitGeboortedatums, werkGeboortedatumsBij } = require('../../google-apps-script/deelnemers/Deelnemers.gs');

function bronRij(slug, datum) {
  return { naam_slug: slug, geboortedatum_kind: datum, bijgewerkt_op: '2026-09-01' };
}

test('vulUitGeboortedatums vult een lege geboortedatum uit de bron op naam_slug', () => {
  const rijen = [{ seizoen: '2627', naam_slug: 'kick-govers', geboortedatum_kind: '' }];
  const aantal = vulUitGeboortedatums(rijen, [bronRij('kick-govers', '2015-10-23')]);
  assert.strictEqual(aantal, 1);
  assert.strictEqual(rijen[0].geboortedatum_kind, '2015-10-23');
});

test('vulUitGeboortedatums overschrijft nooit een gevulde geboortedatum', () => {
  const rijen = [{ seizoen: '2627', naam_slug: 'kick-govers', geboortedatum_kind: '2015-10-23' }];
  const aantal = vulUitGeboortedatums(rijen, [bronRij('kick-govers', '2000-01-01')]);
  assert.strictEqual(aantal, 0);
  assert.strictEqual(rijen[0].geboortedatum_kind, '2015-10-23');
});

test('vulUitGeboortedatums laat een slug zonder bronrij leeg', () => {
  const rijen = [{ seizoen: '2627', naam_slug: 'onbekend', geboortedatum_kind: '' }];
  assert.strictEqual(vulUitGeboortedatums(rijen, [bronRij('kick-govers', '2015-10-23')]), 0);
  assert.strictEqual(rijen[0].geboortedatum_kind, '');
});

test('vulUitGeboortedatums vult over seizoenen heen (sleutel is alleen naam_slug)', () => {
  const rijen = [
    { seizoen: '2526', naam_slug: 'kick-govers', geboortedatum_kind: '' },
    { seizoen: '2627', naam_slug: 'kick-govers', geboortedatum_kind: '' }
  ];
  assert.strictEqual(vulUitGeboortedatums(rijen, [bronRij('kick-govers', '2015-10-23')]), 2);
});

test('werkGeboortedatumsBij voegt nieuwe slugs toe met bijgewerkt_op = vandaag', () => {
  const rijen = [{ naam_slug: 'kick-govers', geboortedatum_kind: '2015-10-23' }];
  const nieuw = werkGeboortedatumsBij(rijen, [], '2026-09-17');
  assert.deepStrictEqual(nieuw, [{ naam_slug: 'kick-govers', geboortedatum_kind: '2015-10-23', bijgewerkt_op: '2026-09-17' }]);
});

test('werkGeboortedatumsBij overschrijft een bestaande bronrij en behoudt de rest', () => {
  const bron = [bronRij('kick-govers', '2015-10-23'), bronRij('jip-van-essen', '2012-01-28')];
  const rijen = [{ naam_slug: 'kick-govers', geboortedatum_kind: '2015-10-24' }];
  const nieuw = werkGeboortedatumsBij(rijen, bron, '2026-09-17');
  assert.strictEqual(nieuw.length, 2);
  assert.deepStrictEqual(nieuw[0], { naam_slug: 'kick-govers', geboortedatum_kind: '2015-10-24', bijgewerkt_op: '2026-09-17' });
  assert.deepStrictEqual(nieuw[1], bron[1]);
});

test('werkGeboortedatumsBij negeert rijen zonder geboortedatum en muteert de bron niet', () => {
  const bron = [bronRij('kick-govers', '2015-10-23')];
  const rijen = [{ naam_slug: 'kick-govers', geboortedatum_kind: '' }, { naam_slug: 'leeg', geboortedatum_kind: '' }];
  const nieuw = werkGeboortedatumsBij(rijen, bron, '2026-09-17');
  assert.deepStrictEqual(nieuw, bron);
  assert.notStrictEqual(nieuw, bron);
  assert.strictEqual(bron[0].bijgewerkt_op, '2026-09-01');
});

test('werkGeboortedatumsBij houdt één rij per slug bij dubbele seizoensrijen', () => {
  const rijen = [
    { seizoen: '2526', naam_slug: 'kick-govers', geboortedatum_kind: '2015-10-23' },
    { seizoen: '2627', naam_slug: 'kick-govers', geboortedatum_kind: '2015-10-23' }
  ];
  assert.strictEqual(werkGeboortedatumsBij(rijen, [], '2026-09-17').length, 1);
});

// --- herstelSeizoenen: eenmalige reparatie van de 1-augustusgrens (ADR-021) ---

function deelnemer(overschrijf) {
  return Object.assign({
    seizoen: '2526', naam_slug: 'test-kind', naam_kind: 'Test Kind', vereniging: 'KA',
    rol: 'Speler', product: 'Cyclus 1', bedrag: 160, bedrag_correctie: '',
    ouder_naam: 'Test Ouder', ouder_email: 'ouder@test.nl',
    order_ids: ['1100'], code: '1100', uitgenodigd_op: '2026-06-20',
    action_type_af: false, action_type_op: '', action_type: '',
    ixly_af: false, ixly_op: '', reminders_verzonden: 0,
    laatste_reminder_op: '', laatste_poging_op: '', ixly_laatste_gecontroleerd_op: '',
    ixly_taken: [], reminder_anker: '',
    geboortedatum_kind: '', club: '', team: ''
  }, overschrijf);
}

test('herstelSeizoenen zet een voorjaarsrij zonder tegenhanger om naar het nieuwe seizoen', () => {
  const { rijen, omgezet, samengevoegd } = herstelSeizoenen([deelnemer()]);
  assert.strictEqual(rijen.length, 1);
  assert.strictEqual(rijen[0].seizoen, '2627');
  assert.strictEqual(omgezet, 1);
  assert.strictEqual(samengevoegd, 0);
});

test('herstelSeizoenen laat een aprilrij en een rij zonder uitgenodigd_op staan', () => {
  const april = deelnemer({ uitgenodigd_op: '2026-04-09' });
  const leeg  = deelnemer({ naam_slug: 'ander-kind', uitgenodigd_op: '' });
  const { rijen, omgezet } = herstelSeizoenen([april, leeg]);
  assert.strictEqual(rijen[0].seizoen, '2526');
  assert.strictEqual(rijen[1].seizoen, '2526');
  assert.strictEqual(omgezet, 0);
});

test('herstelSeizoenen voegt de voorjaarsrij samen met de C2-rij van hetzelfde kind', () => {
  const c1 = deelnemer({
    action_type_af: true, action_type_op: '2026-06-22', action_type: 'ESTJ',
    ixly_af: true, ixly_op: '2026-06-25', reminders_verzonden: 2,
    laatste_reminder_op: '2026-07-01', ixly_taken: [{ naam: 'Blocks', assignment_uuid: 'a' }],
    geboortedatum_kind: '2017-08-09', club: 'Club A', team: 'JO10-2'
  });
  const c2 = deelnemer({
    seizoen: '2627', order_ids: ['1600'], code: '1600', uitgenodigd_op: '2026-10-20',
    product: 'Cyclus 2', reminders_verzonden: 1, laatste_reminder_op: '2026-10-24',
    club: 'Club B'
  });

  const { rijen, omgezet, samengevoegd } = herstelSeizoenen([c1, c2]);

  assert.strictEqual(rijen.length, 1);
  assert.strictEqual(omgezet, 0);
  assert.strictEqual(samengevoegd, 1);
  const rij = rijen[0];
  assert.strictEqual(rij.seizoen, '2627');
  assert.deepStrictEqual(rij.order_ids, ['1100', '1600']);
  assert.strictEqual(rij.code, '1100');
  assert.strictEqual(rij.uitgenodigd_op, '2026-06-20');
  assert.strictEqual(rij.product, 'Cyclus 1');
  assert.strictEqual(rij.action_type_af, true);
  assert.strictEqual(rij.action_type_op, '2026-06-22');
  assert.strictEqual(rij.action_type, 'ESTJ');
  assert.strictEqual(rij.ixly_af, true);
  assert.strictEqual(rij.reminders_verzonden, 2);
  assert.strictEqual(rij.laatste_reminder_op, '2026-10-24');
  assert.deepStrictEqual(rij.ixly_taken, [{ naam: 'Blocks', assignment_uuid: 'a' }]);
  assert.strictEqual(rij.geboortedatum_kind, '2017-08-09');
  assert.strictEqual(rij.club, 'Club A');
});

test('herstelSeizoenen neemt de af-status van de latere rij over als de vroege rij niet af is', () => {
  const c1 = deelnemer();
  const c2 = deelnemer({
    seizoen: '2627', order_ids: ['1600'], code: '1600', uitgenodigd_op: '2026-10-20',
    action_type_af: true, action_type_op: '2026-10-21', action_type: 'ISFP',
    ixly_taken: [{ naam: 'Rally', assignment_uuid: 'b' }]
  });
  const rij = herstelSeizoenen([c2, c1]).rijen[0];
  assert.strictEqual(rij.action_type_af, true);
  assert.strictEqual(rij.action_type_op, '2026-10-21');
  assert.strictEqual(rij.action_type, 'ISFP');
  assert.deepStrictEqual(rij.ixly_taken, [{ naam: 'Rally', assignment_uuid: 'b' }]);
});

test('herstelSeizoenen meldt twee verschillende bedrag_correcties en houdt de vroegste', () => {
  const c1 = deelnemer({ bedrag_correctie: 160 });
  const c2 = deelnemer({
    seizoen: '2627', order_ids: ['1600'], code: '1600', uitgenodigd_op: '2026-10-20',
    bedrag_correctie: 320
  });
  const { rijen, conflicten } = herstelSeizoenen([c1, c2]);
  assert.strictEqual(rijen[0].bedrag_correctie, 160);
  assert.deepStrictEqual(conflicten, ['2627|test-kind: bedrag_correctie 160 en 320, 160 gehouden']);
});

test('herstelSeizoenen is idempotent en muteert de invoer niet', () => {
  const invoer = [deelnemer(), deelnemer({ seizoen: '2627', order_ids: ['1600'], code: '1600', uitgenodigd_op: '2026-10-20' })];
  const eerste = herstelSeizoenen(invoer).rijen;
  const tweede = herstelSeizoenen(eerste);
  assert.strictEqual(invoer[0].seizoen, '2526');
  assert.deepStrictEqual(invoer[0].order_ids, ['1100']);
  assert.deepStrictEqual(tweede.rijen, eerste);
  assert.strictEqual(tweede.omgezet + tweede.samengevoegd, 0);
});

// --- GRO-113: verlengingen ---

test('verlenging in een seizoen met een bestaande rij voegt niets toe', () => {
  const eerste = upsertDeelnemers([], [order()], MAPPING).rijen;
  const verlenging = Object.assign({}, order(), { order_id: '9999', verlenging: true });
  const { rijen } = upsertDeelnemers(eerste, [verlenging], MAPPING);
  assert.strictEqual(rijen.length, 1);
  assert.deepStrictEqual(rijen[0].order_ids, eerste[0].order_ids);
});

test('eerste verlenging in een nieuw seizoen maakt een nieuwe rij', () => {
  const eerste = upsertDeelnemers([], [order()], MAPPING).rijen;
  const jaar = Number(String(order().datum).slice(0, 4)) + 1;
  const verlenging = Object.assign({}, order(), { order_id: '9999', verlenging: true, datum: jaar + '-06-01' });
  const { rijen } = upsertDeelnemers(eerste, [verlenging], MAPPING);
  assert.strictEqual(rijen.length, 2);
  assert.deepStrictEqual(rijen[1].order_ids, ['9999']);
});
