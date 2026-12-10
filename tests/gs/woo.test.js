/**
 * Tests voor de pure normalisatielogica in Woo.gs.
 * Gebruik: node --test "tests/gs/*.test.js"
 */
const test = require('node:test');
const assert = require('node:assert');
const { _normaliseer } = require('../../google-apps-script/deelnemers/Woo.gs');

function order(overschrijf) {
  return Object.assign({
    id: 1240,
    date_created: '2026-08-02T17:22:19+02:00',
    billing: { first_name: 'Ed', last_name: 'Govers', email: 'erjgovers@gmail.com' },
    total: '160.00',
    meta_data: [
      { key: 'Naam kind', value: 'Kick Govers' },
      { key: 'Geboortedatum kind', value: '2015-10-23' }
    ],
    line_items: [
      {
        name: 'Voetbaltraining – Schagen United Academie - Cyclus 1',
        product_id: 1,
        meta_data: [
          { key: 'pa_inschrijving', value: 'cyclus-1' },
          { key: 'Vereniging', value: 'Schagen united' },
          { key: 'Team', value: '12-4' }
        ]
      }
    ]
  }, overschrijf);
}

test('geboortedatum_kind komt uit de order-niveau meta "Geboortedatum kind"', () => {
  const resultaat = _normaliseer(order(), {});
  assert.strictEqual(resultaat.geboortedatum_kind, '2015-10-23');
});

test('geboortedatum_kind is leeg als de meta ontbreekt', () => {
  const resultaat = _normaliseer(order({ meta_data: [{ key: 'Naam kind', value: 'Kick Govers' }] }), {});
  assert.strictEqual(resultaat.geboortedatum_kind, '');
});

test('club en team komen uit de eerste orderregel', () => {
  const resultaat = _normaliseer(order(), {});
  assert.strictEqual(resultaat.club, 'Schagen united');
  assert.strictEqual(resultaat.team, '12-4');
});

test('club en team zijn leeg zonder orderregels', () => {
  const resultaat = _normaliseer(order({ line_items: [] }), {});
  assert.strictEqual(resultaat.club, '');
  assert.strictEqual(resultaat.team, '');
});

test('club en team zijn leeg als de eerste orderregel deze meta niet heeft', () => {
  const resultaat = _normaliseer(order({
    line_items: [{ name: 'Iets anders', product_id: 2, meta_data: [{ key: 'pa_inschrijving', value: 'cyclus-1' }] }]
  }), {});
  assert.strictEqual(resultaat.club, '');
  assert.strictEqual(resultaat.team, '');
});

test('bij meerdere orderregels telt alleen de eerste voor club/team', () => {
  const resultaat = _normaliseer(order({
    line_items: [
      { name: 'Cyclus 1', product_id: 1, meta_data: [{ key: 'Vereniging', value: 'Kolping' }, { key: 'Team', value: 'JO11-07' }] },
      { name: 'Cyclus 2', product_id: 1, meta_data: [{ key: 'Vereniging', value: 'Kolping' }, { key: 'Team', value: 'JO11-7' }] }
    ]
  }), {});
  assert.strictEqual(resultaat.team, 'JO11-07');
});

const { normaliseerGeboortedatum } = require('../../google-apps-script/deelnemers/Woo.gs');

test('normaliseerGeboortedatum laat yyyy-MM-dd ongemoeid', () => {
  assert.strictEqual(normaliseerGeboortedatum('2017-03-22'), '2017-03-22');
});

test('normaliseerGeboortedatum zet d-M-yyyy en dd-MM-yyyy om', () => {
  assert.strictEqual(normaliseerGeboortedatum('22-3-2017'), '2017-03-22');
  assert.strictEqual(normaliseerGeboortedatum('22-03-2017'), '2017-03-22');
  assert.strictEqual(normaliseerGeboortedatum('1-1-2016'), '2016-01-01');
});

test('normaliseerGeboortedatum zet d/M/yyyy om en trimt witruimte', () => {
  assert.strictEqual(normaliseerGeboortedatum(' 22/03/2017 '), '2017-03-22');
});

test('normaliseerGeboortedatum geeft onherkenbare tekst getrimd terug, nooit leeg', () => {
  assert.strictEqual(normaliseerGeboortedatum(' 22 maart 2017 '), '22 maart 2017');
  assert.strictEqual(normaliseerGeboortedatum('onbekend'), 'onbekend');
});

test('normaliseerGeboortedatum geeft lege string voor leeg/null', () => {
  assert.strictEqual(normaliseerGeboortedatum(''), '');
  assert.strictEqual(normaliseerGeboortedatum(null), '');
  assert.strictEqual(normaliseerGeboortedatum(undefined), '');
});

test('_normaliseer levert geboortedatum_kind als yyyy-MM-dd, ook bij Nederlandse checkoutinvoer', () => {
  const o = _normaliseer(order({ meta_data: [
    { key: 'Naam kind', value: 'Kick Govers' },
    { key: 'Geboortedatum kind', value: '23-10-2015' }
  ] }), {});
  assert.strictEqual(o.geboortedatum_kind, '2015-10-23');
});

// --- GRO-113: verlengingen van een abonnement tellen niet als nieuwe inschrijving ---

const { _isVerlenging, haalOrders, haalOrderRegels } = require('../../google-apps-script/deelnemers/Woo.gs');

test('_isVerlenging herkent created_via subscription', () => {
  assert.strictEqual(_isVerlenging(order({ created_via: 'subscription' })), true);
});

test('_isVerlenging herkent de meta _subscription_renewal', () => {
  assert.strictEqual(_isVerlenging(order({ meta_data: [{ key: '_subscription_renewal', value: '1839' }] })), true);
});

test('_isVerlenging: gewone order en eerste abonnementsorder zijn geen verlenging', () => {
  assert.strictEqual(_isVerlenging(order()), false);
  assert.strictEqual(_isVerlenging(order({ created_via: 'checkout' })), false);
  assert.strictEqual(_isVerlenging(order({ meta_data: [{ key: '_subscription_renewal', value: '' }] })), false);
});

function metNepWoo(orders, fn) {
  const oud = {
    leesGeheimen: global.leesGeheimen, UrlFetchApp: global.UrlFetchApp,
    CacheService: global.CacheService, Utilities: global.Utilities
  };
  global.leesGeheimen = () => ({ woo_basis_url: 'https://test', woo_key: 'k', woo_secret: 's' });
  global.Utilities = { sleep: () => {} };
  global.CacheService = { getScriptCache: () => ({ get: () => '{}', put: () => {} }) };
  global.UrlFetchApp = {
    fetch: (url) => ({
      getResponseCode: () => 200,
      getContentText: () => JSON.stringify(/page=1&/.test(url) && /orders/.test(url) ? orders : [])
    })
  };
  try {
    return fn();
  } finally {
    Object.assign(global, oud);
  }
}

test('haalOrders markeert verlengingen, haalOrderRegels slaat ze over', () => {
  const orders = [
    order({ id: 1838, created_via: 'checkout' }),
    order({ id: 1840, created_via: 'subscription', meta_data: [{ key: 'Naam kind', value: 'Kick Govers' }, { key: '_subscription_renewal', value: '1839' }] }),
    order({ id: 1240 })
  ];
  const genormaliseerd = metNepWoo(orders, () => haalOrders('2026-12-01'));
  assert.deepStrictEqual(genormaliseerd.map((o) => [o.order_id, o.verlenging]), [['1838', false], ['1840', true], ['1240', false]]);
  const regelIds = metNepWoo(orders, () => haalOrderRegels('2026-12-01').map((r) => r.order_id));
  assert.deepStrictEqual(regelIds, ['1838', '1240']);
});

const { _perKind } = require('../../google-apps-script/deelnemers/Woo.gs');

function tweeKinderen() {
  return order({
    id: 1841,
    total: '76.50',
    meta_data: [],
    line_items: [
      { name: 'Abonnement SU', product_id: 1808, total: '38.25', meta_data: [{ key: 'Naam kind', value: 'Lisa Jansen' }] },
      { name: 'Abonnement SU', product_id: 1808, total: '38.25', meta_data: [{ key: 'Naam kind', value: 'Tom Jansen' }] }
    ]
  });
}

test('_perKind splitst twee kinderen in één order in twee orders met eigen naam en bedrag', () => {
  const delen = _perKind(tweeKinderen()).map((o) => _normaliseer(o, {}));
  assert.deepStrictEqual(delen.map((o) => [o.order_id, o.naam_kind, o.bedrag]), [['1841', 'Lisa Jansen', 38.25], ['1841', 'Tom Jansen', 38.25]]);
});

test('_perKind laat een order met naam op orderniveau of één regelnaam heel', () => {
  assert.strictEqual(_perKind(order()).length, 1);
  const een = _perKind(order({ meta_data: [], line_items: [{ name: 'A', product_id: 1, total: '38.25', meta_data: [{ key: 'Naam kind', value: 'Lisa Jansen' }] }] }));
  assert.deepStrictEqual([een.length, _normaliseer(een[0], {}).naam_kind, _normaliseer(een[0], {}).bedrag], [1, 'Lisa Jansen', 160]);
  assert.strictEqual(_perKind(order({ meta_data: [] })).length, 1);
});

test('haalOrderRegels neemt de naam kind van de orderregel', () => {
  const namen = metNepWoo([tweeKinderen()], () => haalOrderRegels('2026-12-01').map((r) => r.naam_kind));
  assert.deepStrictEqual(namen, ['Lisa Jansen', 'Tom Jansen']);
});
