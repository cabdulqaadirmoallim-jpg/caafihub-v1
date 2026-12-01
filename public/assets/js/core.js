/*
 * CaafiHub UI core — plain JS, no framework, testable in Node (tests/js).
 * It mirrors the server rules ONLY as UI hints (disable a button, show a warning).
 * The server (Laravel API) remains the single authority for every business rule.
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory(require('./i18n.js'));
  } else {
    root.CH = factory(root.CH_DICT);
  }
})(typeof self !== 'undefined' ? self : this, function (DICT) {
  'use strict';

  // ---------- environment (overridable in tests) ----------
  function memoryStorage() {
    const m = {};
    return {
      getItem: (k) => (k in m ? m[k] : null),
      setItem: (k, v) => { m[k] = String(v); },
      removeItem: (k) => { delete m[k]; },
    };
  }
  function pickStorage() {
    try {
      if (typeof localStorage !== 'undefined') { localStorage.getItem('x'); return localStorage; }
    } catch (e) { /* private mode etc. */ }
    return memoryStorage();
  }
  const env = {
    storage: pickStorage(),
    cartStorage: (function () { try { return typeof sessionStorage !== 'undefined' ? sessionStorage : memoryStorage(); } catch (e) { return memoryStorage(); } })(),
    fetch: function () { return typeof fetch !== 'undefined' ? fetch.apply(null, arguments) : Promise.reject(new Error('fetch unavailable')); },
    redirect: function (url) { if (typeof location !== 'undefined') location.href = url; },
    today: function () { return new Date().toISOString().slice(0, 10); }, // server uses UTC dates
  };
  function sget(k) { try { return env.storage.getItem(k); } catch (e) { return null; } }
  function sset(k, v) { try { env.storage.setItem(k, v); } catch (e) { /* ignore */ } }
  function sdel(k) { try { env.storage.removeItem(k); } catch (e) { /* ignore */ } }

  // ---------- i18n ----------
  const LANGS = ['so', 'en'];
  function lang() { const l = sget('ch.lang'); return LANGS.indexOf(l) >= 0 ? l : 'so'; }
  function setLang(l) { if (LANGS.indexOf(l) >= 0) sset('ch.lang', l); }
  function t(key, params, l) {
    const d = DICT[l || lang()] || {};
    let s = d[key];
    if (s === undefined) s = (DICT.en || {})[key];
    if (s === undefined) return key;
    if (params) s = s.replace(/\{(\w+)\}/g, function (m, k) { return params[k] !== undefined ? params[k] : m; });
    return s;
  }

  // ---------- errors & API ----------
  function ApiError(message, status) {
    const e = new Error(message);
    e.name = 'ApiError';
    e.status = status;
    return e;
  }

  // [regex, i18n key, param names] — server messages are English; translate the known ones.
  const ERROR_PATTERNS = [
    [/^(.+) accounts cannot sell$/, 'err.cannot_sell', ['type']],
    [/^(.+) accounts cannot buy from (.+) accounts$/, 'err.cannot_buy', ['buyer', 'seller']],
    [/^(.+): minimum order is (\d+)$/, 'err.moq', ['name', 'min']],
    [/^(.+): not enough stock$/, 'err.stock', ['name']],
    [/^(.+) is not available$/, 'err.unavailable', ['name']],
    [/^(.+) requires a prescription; buy it through a pharmacy$/, 'err.rx', ['name']],
    [/^cannot change status from (\w+) to (.+)$/, 'err.transition', ['from', 'to']],
    [/^only the (buyer|seller) can do this$/, 'err.only_role', ['role']],
    [/^(.+) must be an integer$/, 'err.int', ['field']],
    [/^(.+) must be >= (\d+)$/, 'err.min', ['field', 'min']],
    [/^payment_method must be one of/, 'err.payment', []],
  ];
  function errorText(message, l) {
    message = String(message || '');
    const exact = 'err.' + message;
    if ((DICT[l || lang()] || {})[exact] !== undefined || (DICT.en || {})[exact] !== undefined) return t(exact, null, l);
    for (let i = 0; i < ERROR_PATTERNS.length; i++) {
      const m = message.match(ERROR_PATTERNS[i][0]);
      if (m) {
        const params = {};
        ERROR_PATTERNS[i][2].forEach(function (n, j) { params[n] = m[j + 1]; });
        if (params.role) params.role = t('role.' + params.role, null, l);
        if (params.from) params.from = t('status.' + params.from, null, l);
        if (params.to && (DICT.en || {})['status.' + params.to] !== undefined) params.to = t('status.' + params.to, null, l);
        return t(ERROR_PATTERNS[i][1], params, l);
      }
    }
    return message || t('err.generic', null, l);
  }

  const Auth = {
    token: function () { return sget('ch.token'); },
    setToken: function (tok) { sset('ch.token', tok); },
    clear: function () { sdel('ch.token'); try { env.cartStorage.removeItem('ch.cart'); } catch (e) { /* ignore */ } },
  };

  async function api(method, path, body) {
    const headers = { Accept: 'application/json' };
    const tok = Auth.token();
    if (tok) headers.Authorization = 'Bearer ' + tok;
    const opts = { method: method, headers: headers };
    if (body !== undefined) {
      headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(body);
    }
    let res;
    try { res = await env.fetch(path, opts); } catch (e) { throw ApiError(t('err.network'), 0); }
    let data = null;
    try { data = await res.json(); } catch (e) { /* empty or non-JSON body */ }
    if (!res.ok) {
      if (res.status === 401 && tok) { Auth.clear(); env.redirect('/login'); }
      throw ApiError((data && data.error) || ('HTTP ' + res.status), res.status);
    }
    return data;
  }

  async function login(email, password) {
    const r = await api('POST', '/auth/login', { email: email, password: password });
    Auth.setToken(r.token);
    return api('GET', '/me');
  }

  // Which dashboard a logged-in user belongs on.
  function homeFor(me) {
    if (!me || !me.user) return '/login';
    if (me.user.role === 'admin') return '/admin';
    const org = me.org;
    if (!org) return '/login';
    if (org.org_type === 'customer') return '/customer';
    if (org.org_type === 'retailer') return org.business_kind === 'clinic' ? '/clinic' : '/retailer';
    return '/wholesaler'; // wholesaler, distributor, manufacturer: seller-side UI
  }

  // ---------- formatting & input ----------
  function money(cents, currency) {
    const v = (Number(cents) || 0) / 100;
    try { return new Intl.NumberFormat('en-US', { style: 'currency', currency: currency || 'USD' }).format(v); } catch (e) { return v.toFixed(2); }
  }
  // Amazon-style price: { sym: '$', whole: '2', frac: '50' } so the UI can print the cents small and raised.
  function moneyParts(cents, currency) {
    const v = (Number(cents) || 0) / 100;
    try {
      const parts = new Intl.NumberFormat('en-US', { style: 'currency', currency: currency || 'USD' }).formatToParts(v);
      const pick = function (type) { const f = parts.filter(function (x) { return x.type === type; }); return f.length ? f[0].value : ''; };
      const whole = parts.filter(function (x) { return x.type === 'integer' || x.type === 'group'; }).map(function (x) { return x.value; }).join('');
      return { sym: pick('currency'), whole: whole, frac: pick('fraction') || '00' };
    } catch (e) { const f = v.toFixed(2).split('.'); return { sym: '', whole: f[0], frac: f[1] }; }
  }
  // "12.5" / "12,50" -> 1250 ; invalid -> null (no float maths: avoids 0.1+0.2 style errors)
  function toCents(input) {
    const s = String(input === undefined || input === null ? '' : input).trim().replace(',', '.');
    if (!/^\d+(\.\d{1,2})?$/.test(s)) return null;
    const parts = s.split('.');
    return parseInt(parts[0], 10) * 100 + parseInt(((parts[1] || '') + '00').slice(0, 2), 10);
  }
  function passwordStrength(pw) {
    pw = String(pw || '');
    let score = 0;
    if (pw.length >= 8) score++;
    if (pw.length >= 12) score++;
    if (/[a-z]/.test(pw) && /[A-Z]/.test(pw)) score++;
    if (/\d/.test(pw) && /[^A-Za-z0-9]/.test(pw)) score++;
    return { score: score, ok: pw.length >= 8 }; // the server only requires 8+ characters
  }
  function isEmail(s) { return /^[^\s@]+@[^\s@]+$/.test(String(s || '').trim()); }

  function dayNumber(iso) { const p = String(iso).split('-'); return Date.UTC(+p[0], +p[1] - 1, +p[2]) / 86400000; }
  // Batch shelf state, mirroring the server: sellable only if expiry >= today + min_shelf_days.
  function shelfStatus(expiryISO, minDays) {
    const days = Math.round(dayNumber(expiryISO) - dayNumber(env.today()));
    let state = 'ok';
    if (days < 0) state = 'expired';
    else if (days < minDays) state = 'near'; // exists, but the API will not sell it
    return { state: state, days: days };
  }

  // ---------- cart (one seller per order, like the API) ----------
  function createCart(storage, key) {
    key = key || 'ch.cart';
    const empty = function () { return { seller_org_id: null, seller_name: null, lines: [] }; };
    let state = (function () {
      try {
        const s = JSON.parse(storage.getItem(key) || 'null');
        if (s && Array.isArray(s.lines)) return s;
      } catch (e) { /* corrupt -> start empty */ }
      return empty();
    })();
    function save() { try { storage.setItem(key, JSON.stringify(state)); } catch (e) { /* ignore */ } }
    function clamp(line, q) {
      q = Math.floor(Number(q)) || 1;
      if (q < 1) q = 1;
      if (line.available !== undefined && q > line.available) q = line.available;
      return q;
    }
    const cart = {
      state: function () { return state; },
      lines: function () { return state.lines; },
      count: function () { return state.lines.reduce(function (n, l) { return n + l.qty; }, 0); },
      total: function () { return state.lines.reduce(function (n, l) { return n + l.qty * l.unit_price_cents; }, 0); },
      add: function (listing) {
        if (state.lines.length && state.seller_org_id !== listing.seller_org_id) return { ok: false, error: 'one_seller' };
        if (listing.min_order_qty > listing.available) return { ok: false, error: 'moq_gt_stock' };
        let line = state.lines.find(function (l) { return l.listing_id === listing.id; });
        if (line) {
          line.available = listing.available;
          line.qty = clamp(line, line.qty + 1);
        } else {
          line = {
            listing_id: listing.id, name: listing.name, strength: listing.strength, form: listing.form,
            requires_prescription: !!listing.requires_prescription, unit_price_cents: listing.unit_price_cents,
            min_order_qty: listing.min_order_qty, available: listing.available, qty: 0,
          };
          line.qty = clamp(line, Math.max(1, listing.min_order_qty));
          state.lines.push(line);
          state.seller_org_id = listing.seller_org_id;
          state.seller_name = listing.seller_name;
        }
        save();
        return { ok: true };
      },
      setQty: function (listingId, q) {
        const line = state.lines.find(function (l) { return l.listing_id === listingId; });
        if (line) { line.qty = clamp(line, q); save(); }
      },
      remove: function (listingId) {
        state.lines = state.lines.filter(function (l) { return l.listing_id !== listingId; });
        if (!state.lines.length) state = empty();
        save();
      },
      clear: function () { state = empty(); save(); },
      // UI hints only; the API re-checks all of these (and more) when the order is placed.
      issues: function (buyerType) {
        const out = [];
        state.lines.forEach(function (l) {
          if (l.qty < l.min_order_qty) out.push({ listing_id: l.listing_id, code: 'moq', name: l.name, min: l.min_order_qty });
          if (l.qty > l.available) out.push({ listing_id: l.listing_id, code: 'stock', name: l.name });
          if (buyerType === 'customer' && l.requires_prescription) out.push({ listing_id: l.listing_id, code: 'rx', name: l.name });
        });
        return out;
      },
      payload: function (paymentMethod) {
        return {
          items: state.lines.map(function (l) { return { listing_id: l.listing_id, qty: l.qty }; }),
          payment_method: paymentMethod,
        };
      },
    };
    return cart;
  }

  // ---------- orders ----------
  const TRANSITIONS = { // same status machine as the API: next status -> who may do it
    placed: { confirmed: 'seller', cancelled: 'either' },
    confirmed: { shipped: 'seller', cancelled: 'either' },
    shipped: { delivered: 'buyer' },
    delivered: {},
    cancelled: {},
  };
  function actionsFor(status, role) {
    const out = [];
    const next = TRANSITIONS[status] || {};
    Object.keys(next).forEach(function (to) { if (next[to] === 'either' || next[to] === role) out.push(to); });
    return out;
  }
  function roleIn(order, orgId) {
    if (order.buyer_org_id === orgId) return 'buyer';
    if (order.seller_org_id === orgId) return 'seller';
    return null;
  }

  function groupInventory(rows) { // /my/inventory is one row per (listing, batch)
    const by = {};
    const out = [];
    rows.forEach(function (r) {
      let g = by[r.listing_id];
      if (!g) {
        g = by[r.listing_id] = {
          listing_id: r.listing_id, name: r.name, strength: r.strength,
          unit_price_cents: r.unit_price_cents, min_order_qty: r.min_order_qty, batches: [],
        };
        out.push(g);
      }
      if (r.batch_id !== null && r.batch_id !== undefined) {
        g.batches.push({ batch_id: r.batch_id, batch_no: r.batch_no, expiry_date: r.expiry_date, qty_on_hand: r.qty_on_hand });
      }
    });
    return out;
  }

  function debounce(fn, ms) {
    let h;
    return function () {
      const args = arguments;
      const self = this;
      clearTimeout(h);
      h = setTimeout(function () { fn.apply(self, args); }, ms);
    };
  }

  return {
    env: env, DICT: DICT, LANGS: LANGS,
    lang: lang, setLang: setLang, t: t, errorText: errorText,
    ApiError: ApiError, api: api, Auth: Auth, login: login, homeFor: homeFor,
    money: money, moneyParts: moneyParts, toCents: toCents, passwordStrength: passwordStrength, isEmail: isEmail, shelfStatus: shelfStatus,
    createCart: createCart, TRANSITIONS: TRANSITIONS, actionsFor: actionsFor, roleIn: roleIn,
    groupInventory: groupInventory, debounce: debounce,
  };
});
