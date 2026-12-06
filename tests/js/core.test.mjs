// Run: node --test tests/js
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const CH = require('../../public/assets/js/core.js');

const mem = () => { const m = {}; return { getItem: (k) => (k in m ? m[k] : null), setItem: (k, v) => { m[k] = String(v); }, removeItem: (k) => { delete m[k]; } }; };
const listing = (o = {}) => Object.assign({
  id: 1, name: 'Paracetamol', strength: '500mg', form: 'tablet', requires_prescription: 0,
  unit_price_cents: 50, min_order_qty: 10, available: 100, seller_org_id: 7, seller_name: 'WH One',
}, o);

test('toCents: exact decimal parsing, no float errors', () => {
  assert.equal(CH.toCents('12.5'), 1250);
  assert.equal(CH.toCents('12,50'), 1250);
  assert.equal(CH.toCents('0.1'), 10);
  assert.equal(CH.toCents('19.99'), 1999);
  assert.equal(CH.toCents(' 3 '), 300);
  assert.equal(CH.toCents('1.234'), null);
  assert.equal(CH.toCents('-1'), null);
  assert.equal(CH.toCents('abc'), null);
  assert.equal(CH.toCents(''), null);
  assert.equal(CH.toCents(undefined), null);
});

test('money formats cents', () => {
  assert.equal(CH.money(1250, 'USD'), '$12.50');
  assert.equal(CH.money(0, 'USD'), '$0.00');
});

test('passwordStrength mirrors the server rule (8+ chars)', () => {
  assert.equal(CH.passwordStrength('short').ok, false);
  assert.equal(CH.passwordStrength('12345678').ok, true);
  assert.ok(CH.passwordStrength('Correct-Horse-9!x').score >= 3);
  assert.equal(CH.passwordStrength('').score, 0);
});

test('isEmail', () => {
  assert.equal(CH.isEmail('a@b.so'), true);
  assert.equal(CH.isEmail('nope'), false);
  assert.equal(CH.isEmail('a b@c.so'), false);
});

test('shelfStatus: near-expiry batches are flagged like the server cutoff', () => {
  CH.env.today = () => '2026-11-27';
  assert.deepEqual(CH.shelfStatus('2026-11-26', 30), { state: 'expired', days: -1 });
  assert.deepEqual(CH.shelfStatus('2026-12-26', 30), { state: 'near', days: 29 });
  assert.deepEqual(CH.shelfStatus('2026-12-27', 30), { state: 'ok', days: 30 }); // expiry >= today+30 is sellable
  assert.equal(CH.shelfStatus('2027-12-31', 30).state, 'ok');
});

test('cart: starts at MOQ, one seller, clamps to stock', () => {
  const c = CH.createCart(mem());
  assert.deepEqual(c.add(listing()), { ok: true });
  assert.equal(c.lines()[0].qty, 10); // MOQ
  assert.equal(c.total(), 500);
  assert.deepEqual(c.add(listing({ id: 2, seller_org_id: 8 })), { ok: false, error: 'one_seller' });
  c.setQty(1, 5000); assert.equal(c.lines()[0].qty, 100); // clamped to available
  c.setQty(1, 0); assert.equal(c.lines()[0].qty, 1);
  assert.deepEqual(c.add(listing({ id: 3, min_order_qty: 500 })), { ok: false, error: 'moq_gt_stock' });
  c.add(listing()); assert.equal(c.lines()[0].qty, 2); // same listing: +1
  c.remove(1);
  assert.equal(c.lines().length, 0);
  assert.equal(c.state().seller_org_id, null); // empty cart forgets the seller
});

test('cart: issues = moq / stock / rx (customer only) and payload shape', () => {
  const c = CH.createCart(mem());
  c.add(listing({ requires_prescription: 1 }));
  c.setQty(1, 3); // below MOQ 10
  const forCustomer = c.issues('customer').map((i) => i.code).sort();
  assert.deepEqual(forCustomer, ['moq', 'rx']);
  assert.deepEqual(c.issues('retailer').map((i) => i.code), ['moq']); // Rx is fine for businesses
  c.setQty(1, 20);
  assert.deepEqual(c.issues('retailer'), []);
  assert.deepEqual(c.payload('cod', { address: ' Hodan, Maka Al-Mukarama road ', phone: '+252 61 234 5678' }), {
    items: [{ listing_id: 1, qty: 20 }], payment_method: 'cod',
    delivery_address: 'Hodan, Maka Al-Mukarama road', delivery_phone: '+252 61 234 5678',
  });
});

test('delivery details mirror the server rules', () => {
  assert.ok(CH.deliveryOk('Hodan district', '+252 61 234 5678'));
  assert.ok(CH.deliveryOk('Hodan district', '0612345678'));
  assert.ok(!CH.deliveryOk('Hod', '0612345678'), 'address too short');
  assert.ok(!CH.deliveryOk('Hodan district', '12345'), 'too few digits');
  assert.ok(!CH.deliveryOk('Hodan district', '061-ABC-5678'), 'letters');
  assert.ok(!CH.deliveryOk('Hodan district', '+252  61'), 'double space');
  assert.ok(!CH.deliveryOk('x'.repeat(301), '0612345678'), 'address too long');
});

test('cart persists in storage and survives corrupt data', () => {
  const s = mem();
  const a = CH.createCart(s); a.add(listing());
  assert.equal(CH.createCart(s).lines().length, 1);
  s.setItem('ch.cart', '{not json');
  assert.equal(CH.createCart(s).lines().length, 0);
});

test('order status machine mirrors the API', () => {
  assert.deepEqual(CH.actionsFor('placed', 'seller'), ['confirmed', 'cancelled']);
  assert.deepEqual(CH.actionsFor('placed', 'buyer'), ['cancelled']);
  assert.deepEqual(CH.actionsFor('confirmed', 'seller'), ['shipped', 'cancelled']);
  assert.deepEqual(CH.actionsFor('confirmed', 'buyer'), ['cancelled']);
  assert.deepEqual(CH.actionsFor('shipped', 'buyer'), ['delivered']);
  assert.deepEqual(CH.actionsFor('shipped', 'seller'), []);
  assert.deepEqual(CH.actionsFor('delivered', 'buyer'), []);
  assert.deepEqual(CH.actionsFor('cancelled', 'seller'), []);
  assert.equal(CH.roleIn({ buyer_org_id: 1, seller_org_id: 2 }, 1), 'buyer');
  assert.equal(CH.roleIn({ buyer_org_id: 1, seller_org_id: 2 }, 2), 'seller');
  assert.equal(CH.roleIn({ buyer_org_id: 1, seller_org_id: 2 }, 3), null);
});

test('homeFor routes each account to its own UI', () => {
  const me = (role, type, kind) => ({ user: { role }, org: type ? { org_type: type, business_kind: kind || null } : null });
  assert.equal(CH.homeFor(me('admin')), '/admin');
  assert.equal(CH.homeFor(me('owner', 'customer')), '/customer');
  assert.equal(CH.homeFor(me('owner', 'retailer', 'pharmacy')), '/retailer');
  assert.equal(CH.homeFor(me('owner', 'retailer', 'clinic')), '/clinic');
  assert.equal(CH.homeFor(me('owner', 'retailer')), '/retailer');
  assert.equal(CH.homeFor(me('owner', 'wholesaler')), '/wholesaler');
  assert.equal(CH.homeFor(me('owner', 'distributor')), '/wholesaler');
  assert.equal(CH.homeFor(null), '/login');
  assert.equal(CH.homeFor(me('owner')), '/login');
});

test('groupInventory folds (listing,batch) rows and keeps batch-less listings', () => {
  const rows = [
    { listing_id: 1, name: 'A', strength: '1', unit_price_cents: 5, min_order_qty: 1, batch_id: 10, batch_no: 'X', expiry_date: '2027-01-01', qty_on_hand: 4 },
    { listing_id: 1, name: 'A', strength: '1', unit_price_cents: 5, min_order_qty: 1, batch_id: 11, batch_no: 'Y', expiry_date: '2027-02-01', qty_on_hand: 6 },
    { listing_id: 2, name: 'B', strength: null, unit_price_cents: 9, min_order_qty: 2, batch_id: null, batch_no: null, expiry_date: null, qty_on_hand: null },
  ];
  const g = CH.groupInventory(rows);
  assert.equal(g.length, 2);
  assert.equal(g[0].batches.length, 2);
  assert.equal(g[1].batches.length, 0);
});

test('errorText translates exact and pattern server messages (so + en)', () => {
  assert.equal(CH.errorText('Wrong email or password', 'en'), 'Wrong email or password.');
  assert.equal(CH.errorText('Wrong email or password', 'so'), 'Email ama password khalad ah.');
  assert.equal(CH.errorText('Paracetamol: not enough stock', 'en'), 'Paracetamol: not enough stock.');
  assert.match(CH.errorText('Paracetamol: minimum order is 10', 'so'), /Paracetamol.*10/);
  assert.match(CH.errorText('Amoxicillin requires a prescription; buy it through a pharmacy', 'en'), /Amoxicillin needs a prescription/);
  assert.match(CH.errorText('customer accounts cannot buy from wholesaler accounts', 'en'), /customer.*wholesaler/);
  assert.match(CH.errorText('cannot change status from shipped to cancelled', 'en'), /Shipped to cancelled|from Shipped to cancelled/i);
  assert.match(CH.errorText('only the seller can do this', 'so'), /Iibiye/);
  assert.equal(CH.errorText("payment_method must be one of ('cod', 'mobile_money')", 'en'), 'Invalid payment method.');
  assert.equal(CH.errorText('something unexpected', 'en'), 'something unexpected'); // unknown -> shown as is
  assert.equal(CH.errorText('', 'en'), 'Something went wrong.');
});

test('t(): params, fallback to English, then to the key', () => {
  assert.equal(CH.t('shop.stock', { n: 5 }, 'en'), 'In stock: 5');
  assert.equal(CH.t('shop.stock', { n: 5 }, 'so'), 'Bakhaarka: 5');
  assert.equal(CH.t('no.such.key', null, 'so'), 'no.such.key');
  CH.setLang('en'); assert.equal(CH.lang(), 'en');
  CH.setLang('xx'); assert.equal(CH.lang(), 'en'); // invalid ignored
  CH.setLang('so'); assert.equal(CH.lang(), 'so');
});

// ---------- api / login ----------
const fakeRes = (status, body) => ({ ok: status >= 200 && status < 300, status, json: async () => { if (body === undefined) throw new Error('no body'); return body; } });

test('api: sends bearer token + JSON, returns body', async () => {
  CH.env.storage = mem(); CH.Auth.setToken('tok');
  let seen;
  CH.env.fetch = async (url, opts) => { seen = { url, opts }; return fakeRes(200, { ok: 1 }); };
  assert.deepEqual(await CH.api('POST', '/orders', { a: 1 }), { ok: 1 });
  assert.equal(seen.opts.headers.Authorization, 'Bearer tok');
  assert.equal(seen.opts.headers['Content-Type'], 'application/json');
  assert.equal(seen.opts.body, '{"a":1}');
});

test('api: server error message is surfaced with status', async () => {
  CH.env.storage = mem();
  CH.env.fetch = async () => fakeRes(409, { error: 'Paracetamol: not enough stock' });
  await assert.rejects(() => CH.api('POST', '/orders', {}), (e) => e.status === 409 && e.message === 'Paracetamol: not enough stock');
});

test('api: 401 with a token clears it and redirects; 401 on login does not', async () => {
  CH.env.storage = mem(); CH.Auth.setToken('old');
  let to = null; CH.env.redirect = (u) => { to = u; };
  CH.env.fetch = async () => fakeRes(401, { error: 'Invalid or expired token' });
  await assert.rejects(() => CH.api('GET', '/me'));
  assert.equal(to, '/login'); assert.equal(CH.Auth.token(), null);

  to = null;
  await assert.rejects(() => CH.api('POST', '/auth/login', { email: 'a', password: 'b' })); // no token -> no redirect loop
  assert.equal(to, null);
});

test('api: expired token is renewed once with the refresh token, then the request is repeated', async () => {
  CH.env.storage = mem(); CH.Auth.setSession({ token: 'old', refresh_token: 'R1' });
  let to = null; CH.env.redirect = (u) => { to = u; };
  const calls = [];
  CH.env.fetch = async (url, opts) => {
    calls.push([url, opts.headers.Authorization || JSON.parse(opts.body).refresh_token]);
    if (url === '/auth/refresh') return fakeRes(200, { token: 'new', refresh_token: 'R2', expires_in: 3600 });
    return opts.headers.Authorization === 'Bearer new' ? fakeRes(200, { ok: 1 }) : fakeRes(401, { error: 'Invalid or expired token' });
  };
  const [a, b] = await Promise.all([CH.api('GET', '/orders'), CH.api('GET', '/me')]);
  assert.deepEqual([a, b], [{ ok: 1 }, { ok: 1 }]);
  assert.equal(calls.filter((c) => c[0] === '/auth/refresh').length, 1, 'parallel 401s share one refresh');
  assert.equal(CH.Auth.token(), 'new'); assert.equal(CH.Auth.refreshToken(), 'R2');
  assert.equal(to, null);
});

test('api: failed refresh logs out; logout tells the server and clears both tokens', async () => {
  CH.env.storage = mem(); CH.Auth.setSession({ token: 'old', refresh_token: 'R1' });
  let to = null; CH.env.redirect = (u) => { to = u; };
  CH.env.fetch = async () => fakeRes(401, { error: 'Invalid or expired token' });
  await assert.rejects(() => CH.api('GET', '/me'));
  assert.equal(to, '/login'); assert.equal(CH.Auth.token(), null); assert.equal(CH.Auth.refreshToken(), null);

  CH.Auth.setSession({ token: 'T', refresh_token: 'R' });
  const seen = [];
  CH.env.fetch = async (url, opts) => { seen.push([opts.method, url, opts.headers.Authorization]); return fakeRes(204, undefined); };
  await CH.logout();
  assert.deepEqual(seen, [['POST', '/auth/logout', 'Bearer T']]);
  assert.equal(CH.Auth.token(), null); assert.equal(CH.Auth.refreshToken(), null);
  CH.env.fetch = async () => { throw new Error('offline'); };
  CH.Auth.setSession({ token: 'T', refresh_token: 'R' });
  await CH.logout(); // still logs out locally when offline
  assert.equal(CH.Auth.token(), null);
});

test('api: network failure and non-JSON error bodies', async () => {
  CH.env.storage = mem();
  CH.env.fetch = async () => { throw new Error('offline'); };
  await assert.rejects(() => CH.api('GET', '/x'), (e) => e.status === 0);
  CH.env.fetch = async () => fakeRes(500, undefined);
  await assert.rejects(() => CH.api('GET', '/x'), (e) => e.message === 'HTTP 500');
});

test('login stores the token and returns /me', async () => {
  CH.env.storage = mem();
  const calls = [];
  CH.env.fetch = async (url, opts) => {
    calls.push([opts.method, url]);
    return url === '/auth/login' ? fakeRes(200, { token: 'T', refresh_token: 'R', expires_in: 3600 }) : fakeRes(200, { user: { role: 'owner' }, org: { org_type: 'customer' } });
  };
  const me = await CH.login('a@b.so', 'pw');
  assert.equal(CH.Auth.token(), 'T');
  assert.equal(CH.Auth.refreshToken(), 'R');
  assert.equal(me.org.org_type, 'customer');
  assert.deepEqual(calls, [['POST', '/auth/login'], ['GET', '/me']]);
});

test('place names mirror the server rule (2-60 characters after trimming)', () => {
  assert.ok(CH.placeOk('Hodan'));
  assert.ok(CH.placeOk('  Mogadishu  '));
  assert.ok(!CH.placeOk(''));
  assert.ok(!CH.placeOk(' H '));
  assert.ok(!CH.placeOk('x'.repeat(61)));
  assert.ok(CH.placeOk('x'.repeat(60)));
});

test('phone rule is shared by delivery and driver; event times are shown short', () => {
  assert.ok(CH.phoneOk('+252 61 234 5678'));
  assert.ok(!CH.phoneOk('61-ABC'));
  assert.ok(CH.deliveryOk('Hodan district', '0612345678'));
  assert.equal(CH.shortTime(''), '');
  assert.equal(CH.shortTime('garbage'), '');
  assert.match(CH.shortTime('2026-12-03 14:05:09'), /^\d{1,2} (Dec|Nov) \d{2}:\d{2}$/); // local time zone of the test machine
});

test('packKind maps free-text dosage forms to a pack drawing', () => {
  const cases = { tablet: 'tablet', Tablets: 'tablet', 'film-coated tab': 'tablet', capsule: 'capsule', Caps: 'capsule',
    syrup: 'syrup', 'oral suspension': 'syrup', 'eye drops': 'syrup', sachet: 'sachet', powder: 'sachet',
    inhaler: 'inhaler', 'nasal spray': 'inhaler', injection: 'injection', vial: 'injection', cream: 'box', '': 'box' };
  for (const [form, want] of Object.entries(cases)) assert.equal(CH.packKind(form), want, form);
  assert.equal(CH.packKind(null), 'box');
  assert.equal(CH.packKind(undefined), 'box');
});

test('packStyle is stable per medicine and only emits two hsl() variables', () => {
  assert.equal(CH.packStyle(7), CH.packStyle(7));
  assert.notEqual(CH.packStyle(1), CH.packStyle(2));
  assert.match(CH.packStyle(5), /^--pc:hsl\(\d+ 68% 46%\);--pl:hsl\(\d+ 80% 88%\)$/);
  assert.match(CH.packStyle('x'), /^--pc:hsl\(0 /); // junk id -> a colour, never NaN
});

test('monthsLeft counts calendar months to expiry', () => {
  assert.equal(CH.monthsLeft('2026-12-31', '2026-12-04'), 0);
  assert.equal(CH.monthsLeft('2027-01-01', '2026-12-31'), 1);
  assert.equal(CH.monthsLeft('2027-12-15', '2026-12-04'), 12);
  assert.equal(CH.monthsLeft('2026-10-01', '2026-12-04'), -2);
});

test('admin roles: scope, landing page and allowed pages', () => {
  assert.equal(CH.adminScope('admin'), 'super');
  assert.equal(CH.adminScope('admin_reviewer'), 'reviewer');
  assert.equal(CH.adminScope('admin_support'), 'support');
  assert.equal(CH.adminScope('owner'), null);
  assert.equal(CH.adminScope(undefined), null);
  for (const role of ['admin', 'admin_reviewer', 'admin_support']) {
    assert.equal(CH.homeFor({ user: { role }, org: null }), '/admin', role);
  }
  assert.equal(CH.homeFor({ user: { role: 'staff' }, org: null }), '/login'); // a business user without a business
  assert.deepEqual(CH.adminTabs('reviewer'), ['review']);
  assert.deepEqual(CH.adminTabs('support'), ['orders']);
  assert.equal(CH.adminTabs('super')[0], 'overview');
  assert.ok(CH.adminTabs('super').includes('risk') && CH.adminTabs('super').includes('log'));
  assert.deepEqual(CH.adminTabs(null), []);
  const t = CH.adminTabs('super'); t.push('x'); assert.ok(!CH.adminTabs('super').includes('x')); // callers get a copy
});

test('reasonOk matches the API rule for suspension reasons', () => {
  assert.equal(CH.reasonOk('Licence expired'), true);
  assert.equal(CH.reasonOk('   '), false);
  assert.equal(CH.reasonOk(''), false);
  assert.equal(CH.reasonOk(null), false);
  assert.equal(CH.reasonOk('x'.repeat(500)), true);
  assert.equal(CH.reasonOk('x'.repeat(501)), false);
  assert.equal(CH.reasonOk('a\0b'), false);
});

test('recoveryFromHash: takes the token only from a recovery link', () => {
  const jwt = 'eyJhbGciOiJFUzI1NiJ9.eyJzdWIiOiJ4In0.c2ln-_x';
  assert.deepEqual(CH.recoveryFromHash('#access_token=' + jwt + '&expires_in=3600&refresh_token=r&token_type=bearer&type=recovery'), { token: jwt });
  assert.deepEqual(CH.recoveryFromHash('access_token=' + jwt + '&type=recovery'), { token: jwt });
  // other link types, expired links, junk and empty input give no token
  assert.deepEqual(CH.recoveryFromHash('#access_token=' + jwt + '&type=signup'), { token: '' });
  assert.deepEqual(CH.recoveryFromHash('#error=access_denied&error_code=otp_expired&error_description=Email+link+is+invalid+or+has+expired'), { token: '' });
  assert.deepEqual(CH.recoveryFromHash('#access_token=not-a-jwt&type=recovery'), { token: '' });
  assert.deepEqual(CH.recoveryFromHash('#access_token=a.b.c<script>&type=recovery'), { token: '' });
  assert.deepEqual(CH.recoveryFromHash(''), { token: '' });
  assert.deepEqual(CH.recoveryFromHash(undefined), { token: '' });
});

test('2FA: state, next step, helpers and redirect', async () => {
  const s = (aal, factors) => ({ enabled: true, aal, factors });
  const v = { id: 'f1', factor_type: 'totp', status: 'verified' };
  const u = { id: 'f2', factor_type: 'totp', status: 'unverified' };
  assert.equal(CH.mfaNext({ enabled: false }), 'off');
  assert.equal(CH.mfaNext(null), 'off');
  assert.equal(CH.mfaNext(s('aal2', [v])), 'ok');
  assert.equal(CH.mfaNext(s('aal1', [v, u])), 'challenge');
  assert.equal(CH.mfaNext(s('aal1', [u])), 'enroll'); // an unfinished setup does not count
  assert.equal(CH.mfaNext(s('aal1', [])), 'enroll');
  assert.deepEqual(CH.verifiedFactors(s('aal1', [u, v])), [v]);
  assert.equal(CH.normCode(' 12 34-56 7'), '123456');
  assert.equal(CH.normCode(undefined), '');
  assert.equal(CH.groupSecret('JBSWY3DPEHPK3PXP'), 'JBSW Y3DP EHPK 3PXP');
  assert.equal(CH.groupSecret('ABCDE'), 'ABCD E');

  CH.env.storage = mem(); CH.Auth.setToken('t');
  CH.env.fetch = async () => fakeRes(503, { error: 'MFA is not enabled' });
  assert.deepEqual(await CH.mfaState(), { enabled: false, aal: 'aal1', factors: [] });
  CH.env.fetch = async () => fakeRes(503, { error: 'Login service unavailable. Try again.' });
  await assert.rejects(CH.mfaState()); // an outage is not "2FA off"
  CH.env.fetch = async () => fakeRes(200, { aal: 'aal1', factors: [v] });
  assert.deepEqual(await CH.mfaState(), { enabled: true, aal: 'aal1', factors: [v] });
  assert.equal(await CH.afterLogin({ user: { role: 'owner' }, org: { org_type: 'customer', status: 'verified' } }), '/security');
  CH.env.fetch = async () => fakeRes(503, { error: 'MFA is not enabled' });
  assert.equal(await CH.afterLogin({ user: { role: 'owner' }, org: { org_type: 'customer', status: 'verified' } }), '/customer');
  // the server says 2FA is off in /me: no extra request at all
  let asked = false; CH.env.fetch = async () => { asked = true; return fakeRes(200, {}); };
  assert.equal(await CH.afterLogin({ user: { role: 'owner' }, org: { org_type: 'customer', status: 'verified' }, features: { mfa: false } }), '/customer');
  assert.equal(asked, false);

  // any protected call refused for missing 2FA sends the user to the 2FA page (but not the 2FA calls themselves)
  let to = null; CH.env.redirect = (x) => { to = x; };
  CH.env.fetch = async () => fakeRes(403, { error: 'Second factor verification is required' });
  await assert.rejects(CH.api('GET', '/orders'));
  assert.equal(to, '/security');
  to = null;
  await assert.rejects(CH.api('POST', '/auth/mfa/factors', {}));
  assert.equal(to, null);
});

test('money: commission and the next allowed record match the server', () => {
  assert.equal(CH.feeFor(10000, 250), 250);       // 2.5% of 100.00
  assert.equal(CH.feeFor(1999, 250), 49);         // 49.975 -> 49 (rounded down)
  assert.equal(CH.feeFor(123456789, 9999), 123444443);
  assert.equal(CH.feeFor(500, 0), 0);
  const order = (o = {}) => Object.assign({ status: 'delivered', payment_method: 'mobile_money', total_cents: 1999 }, o);
  assert.deepEqual(CH.moneyPlan(null, order({ payment_method: 'cod' })).eligible, false);
  let p = CH.moneyPlan({ status: 'unrecorded', entries: [] }, order({ status: 'shipped' }));
  assert.equal(p.reason, 'not_delivered'); assert.deepEqual(p.actions, []);
  p = CH.moneyPlan({ status: 'unrecorded', entries: [] }, order());
  assert.deepEqual(p.actions, [{ kind: 'payment', amount: 1999 }]);
  p = CH.moneyPlan({ status: 'recorded', entries: [{ kind: 'payment', amount_cents: 1999, commission_bps: 250 }] }, order());
  assert.equal(p.fee, 49);
  assert.deepEqual(p.actions, [{ kind: 'settlement', amount: 1950 }, { kind: 'refund', amount: 1999 }]);
  for (const st of ['settled', 'refunded']) {
    assert.deepEqual(CH.moneyPlan({ status: st, entries: [{ kind: 'payment', amount_cents: 1999, commission_bps: 250 }] }, order()).actions, []);
  }
  assert.ok(CH.refOk('MP-2026.12:0042'));
  for (const bad of ['', 'ab', '-abc', 'has space', 'x'.repeat(121), null]) assert.ok(!CH.refOk(bad), String(bad));
});

test('prescriptions: file check, upload body and protected download', async () => {
  assert.equal(CH.rxFileProblem(null), 'rx.err_file');
  assert.equal(CH.rxFileProblem({ type: 'image/gif', size: 10 }), 'rx.err_type');
  assert.equal(CH.rxFileProblem({ type: 'application/pdf', size: 2 * 1024 * 1024 + 1 }), 'rx.err_size');
  assert.equal(CH.rxFileProblem({ type: 'image/png', size: 0 }), 'rx.err_file');
  assert.equal(CH.rxFileProblem({ type: 'image/jpeg', size: 1000 }), '');

  CH.env.storage = mem(); CH.Auth.setToken('tok');
  let seen = null;
  CH.env.fetch = async (url, opts) => { seen = { url, opts }; return fakeRes(201, { id: 1 }); };
  const fd = new FormData(); fd.append('qty', '1');
  await CH.api('POST', '/prescriptions', fd);
  assert.equal(seen.opts.body, fd);
  assert.equal(seen.opts.headers['Content-Type'], undefined); // multipart boundary is set by the browser
  assert.equal(seen.opts.headers.Authorization, 'Bearer tok');

  CH.env.fetch = async (url, opts) => { seen = { url, opts }; return { ok: true, status: 200, blob: async () => 'BLOB' }; };
  assert.equal(await CH.fetchFile('/prescriptions/1/document'), 'BLOB');
  assert.equal(seen.opts.headers.Authorization, 'Bearer tok');
  CH.env.fetch = async () => fakeRes(404, { error: 'Prescription request not found' });
  await assert.rejects(CH.fetchFile('/prescriptions/2/document'), (e) => e.status === 404 && e.message === 'Prescription request not found');
});

test('assistant: understands common Somali and English questions', () => {
  const i = (m) => CH.assistIntent(m);
  assert.deepEqual(i('Paracetamol meeqa?'), { intent: 'find', term: 'paracetamol', orderId: null });
  assert.deepEqual(i('do you have amoxicillin 500mg'), { intent: 'find', term: 'amoxicillin', orderId: null });
  assert.deepEqual(i('how much is vitamin c'), { intent: 'find', term: 'vitamin c', orderId: null });
  assert.deepEqual(i('ORS'), { intent: 'find', term: 'ors', orderId: null });         // just the medicine name
  assert.equal(i('dalabkaygu xaggee marayaa').intent, 'order');
  assert.equal(i('dalabkaygu xaggee marayaa').term, '');
  assert.deepEqual(i('where is my order #12'), { intent: 'order', term: '', orderId: 12 });
  assert.equal(i('dalabka 7').orderId, 7);
  assert.equal(i('Salaan').intent, 'help');
  assert.equal(i('warqaddayda dhakhtarka').intent, 'rx');
  assert.equal(i('bakhaarka maxaa dhacaya').intent, 'stock');
  assert.equal(i('new orders to confirm').intent, 'incoming');
  assert.equal(i('dalabyada cusub').intent, 'incoming');
  assert.equal(i('deynta bixi dambe').intent, 'credit');
  assert.equal(i('pay later limit').intent, 'credit');                 // not "payment"
  assert.equal(i('sideen lacagta u bixiyaa').intent, 'pay');
  assert.equal(i('goorma ayaa la keenaa').intent, 'delivery');
  assert.equal(i('2FA koodh').intent, 'security');
  assert.equal(i('la xiriir qof').intent, 'contact');
  assert.equal(i('xxxx yyyy zzzz wwww').intent, 'unknown');
  assert.equal(i('').intent, 'unknown');
  assert.equal(CH.normText(' Dalab’ka  #12!! '), 'dalabka #12');
});

test('assistant: stock that needs attention', () => {
  CH.env.today = () => '2026-12-06';
  const groups = [
    { name: 'Paracetamol', strength: '500mg', min_order_qty: 1, batches: [{ batch_no: 'A', expiry_date: '2027-12-01', qty_on_hand: 5 }, { batch_no: 'B', expiry_date: '2027-01-15', qty_on_hand: 40 }] },
    { name: 'ORS', strength: '', min_order_qty: 1, batches: [{ batch_no: 'C', expiry_date: '2026-11-30', qty_on_hand: 9 }] },
    { name: 'Vitamin C', strength: '500mg', min_order_qty: 50, batches: [{ batch_no: 'D', expiry_date: '2028-01-01', qty_on_hand: 30 }] },
    { name: 'Empty', strength: '', min_order_qty: 1, batches: [{ batch_no: 'E', expiry_date: '2026-12-01', qty_on_hand: 0 }] },
  ];
  const a = CH.stockAlerts(groups, 90, 10);
  assert.deepEqual(a.expiring.map((x) => [x.name, x.batch_no, x.days]), [['ORS', 'C', -6], ['Paracetamol', 'B', 40]]);
  assert.deepEqual(a.low.map((x) => [x.name, x.qty]), [['ORS', 0], ['Empty', 0], ['Vitamin C', 30]]); // expired stock does not count; below MOQ is low
  CH.env.today = () => '2026-11-27';
});

test('fees: percent and money input, server amounts win in the money panel', () => {
  assert.equal(CH.pctToBps('5'), 500);
  assert.equal(CH.pctToBps('2.5'), 250);
  assert.equal(CH.pctToBps('2,75'), 275);
  assert.equal(CH.pctToBps('0'), 0);
  assert.equal(CH.pctToBps('50'), 5000);
  for (const bad of ['51', '-1', '5.555', 'five', '', '100', null]) assert.equal(CH.pctToBps(bad), null, String(bad));
  assert.equal(CH.bpsToPct(250), '2.5');
  assert.equal(CH.bpsToPct(500), '5');
  assert.equal(CH.moneyToCents('0.20'), 20);
  assert.equal(CH.moneyToCents('$3'), 300);
  assert.equal(CH.moneyToCents('0,2'), 20);
  for (const bad of ['', 'abc', '1.234', '-1', '12345']) assert.equal(CH.moneyToCents(bad), null, bad);

  const order = { status: 'delivered', payment_method: 'mobile_money', total_cents: 1200 };
  let p = CH.moneyPlan({ status: 'unrecorded', entries: [], expected: { payment_cents: 1220, settlement_cents: null, refund_cents: null } }, order);
  assert.deepEqual(p.actions, [{ kind: 'payment', amount: 1220 }]); // goods + app fee, from the server
  p = CH.moneyPlan({ status: 'recorded', entries: [{ kind: 'payment', amount_cents: 1220, commission_bps: 500 }], expected: { payment_cents: null, settlement_cents: 1140, refund_cents: 1220 } }, order);
  assert.deepEqual(p.actions, [{ kind: 'settlement', amount: 1140 }, { kind: 'refund', amount: 1220 }]);
  p = CH.moneyPlan({ status: 'settled', entries: [], expected: { payment_cents: null, settlement_cents: null, refund_cents: null } }, order);
  assert.deepEqual(p.actions, []);
});
