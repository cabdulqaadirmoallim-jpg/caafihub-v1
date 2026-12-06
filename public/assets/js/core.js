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

  // Session = Supabase access token (short-lived, ~1h) + refresh token (renews it). Both come from our own API.
  const Auth = {
    token: function () { return sget('ch.token'); },
    refreshToken: function () { return sget('ch.refresh'); },
    setToken: function (tok) { sset('ch.token', tok); },
    setSession: function (r) {
      sset('ch.token', r.token);
      if (r.refresh_token) sset('ch.refresh', r.refresh_token); else sdel('ch.refresh');
    },
    clear: function () {
      sdel('ch.token'); sdel('ch.refresh');
      try { env.cartStorage.removeItem('ch.cart'); env.cartStorage.removeItem('ch.delivery'); } catch (e) { /* ignore */ }
    },
  };

  // One refresh at a time: parallel 401s share the same request (refresh tokens are single-use).
  let refreshing = null;
  function refreshSession() {
    const rt = Auth.refreshToken();
    if (!rt) return Promise.resolve(false);
    if (!refreshing) {
      refreshing = (async function () {
        try {
          const res = await env.fetch('/auth/refresh', {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ refresh_token: rt }),
          });
          if (!res.ok) return false;
          const d = await res.json();
          if (!d || !d.token) return false;
          Auth.setSession(d);
          return true;
        } catch (e) { return false; } finally { refreshing = null; }
      })();
    }
    return refreshing;
  }

  async function api(method, path, body, retried) {
    const headers = { Accept: 'application/json' };
    const tok = Auth.token();
    if (tok) headers.Authorization = 'Bearer ' + tok;
    const opts = { method: method, headers: headers };
    if (body !== undefined) {
      if (typeof FormData !== 'undefined' && body instanceof FormData) {
        opts.body = body; // file upload: the browser sets the multipart Content-Type itself
      } else {
        headers['Content-Type'] = 'application/json';
        opts.body = JSON.stringify(body);
      }
    }
    let res;
    try { res = await env.fetch(path, opts); } catch (e) { throw ApiError(t('err.network'), 0); }
    let data = null;
    try { data = await res.json(); } catch (e) { /* empty or non-JSON body */ }
    if (!res.ok) {
      // 2FA switched on and this session has not passed it yet: send the user to the 2FA page
      if (res.status === 403 && data && data.error === MFA_REQUIRED && path.indexOf('/auth/mfa') !== 0) env.redirect('/security');
      if (res.status === 401 && tok) {
        // expired access token: renew once with the refresh token and repeat the request
        if (!retried && path.indexOf('/auth/') !== 0 && await refreshSession()) return api(method, path, body, true);
        Auth.clear(); env.redirect('/login');
      }
      throw ApiError((data && data.error) || ('HTTP ' + res.status), res.status);
    }
    return data;
  }

  // CaafiHub support address (owner, 06 Dec 2026)
  const SUPPORT_EMAIL = 'caafihub@gmail.com';

  // ---------- assistant (no external AI): work out what a message asks, in Somali or English ----------
  // Returns { intent, term, orderId }. Answers are built in the page from the user's own data (existing API).
  const BOT_WORDS = {
    help: ['hi', 'hello', 'hey', 'salaan', 'salam', 'asc', 'assalamu', 'iska', 'warran', 'nabad', 'help', 'caawi', 'caawimaad', 'menu', 'maxaad', 'start'],
    rx: ['warqad', 'warqadda', 'warqadaha', 'warqadayda', 'warqaddayda', 'warqadeyda', 'dhakhtar', 'dhakhtarka', 'prescription', 'prescriptions', 'rx'],
    credit: ['deyn', 'deynta', 'credit', 'owe', 'owed', 'dambe', 'later', 'limit'],
    stock: ['bakhaar', 'bakhaarka', 'stock', 'kayd', 'kaydka', 'dhacaya', 'dhacay', 'expiry', 'expire', 'expiring', 'expired', 'dhammaanaya', 'dhamaanaya', 'low', 'inventory'],
    incoming: ['cusub', 'new', 'confirm', 'xaqiiji', 'sugaya', 'waiting'],
    order: ['order', 'orders', 'dalab', 'dalabka', 'dalabkii', 'dalabkayga', 'dalabkaygu', 'dalabkeyga', 'dalabyada', 'dalabaadka', 'xaggee', 'marayaa', 'track', 'tracking', 'where'],
    pay: ['pay', 'payment', 'bixin', 'bixiyo', 'bixiyaa', 'bixiyaan', 'lacag', 'lacagta', 'cash', 'evc', 'zaad', 'sahal', 'edahab', 'mobile'],
    delivery: ['delivery', 'deliver', 'keen', 'keenis', 'keenaa', 'gaarsii', 'gaarsiin', 'gaarsiiya', 'shipping', 'driver', 'darawal'],
    security: ['2fa', 'koodh', 'code', 'password', 'amni', 'amniga', 'security', 'authenticator'],
    contact: ['contact', 'support', 'human', 'person', 'qof', 'xiriir', 'taageero', 'taageerada', 'complain', 'cabasho'],
    find: ['meeqa', 'qiime', 'qiimaha', 'price', 'cost', 'much', 'haysaa', 'haysataan', 'heli', 'available', 'iibsan', 'iibso', 'buy', 'dawo', 'dawada', 'daawo', 'medicine', 'find', 'raadi', 'search', 'supplier'],
  };
  const BOT_FILLER = ['ma', 'waa', 'ka', 'la', 'iyo', 'oo', 'ee', 'u', 'ku', 'i', 'aan', 'aad', 'ayaa', 'baa', 'yahay', 'karaa', 'jiraa', 'jirta', 'fadlan', 'maxaa', 'sideen', 'sidee', 'xagee', 'miyaa', 'goorma', 'intee',
    'the', 'a', 'an', 'of', 'is', 'are', 'do', 'does', 'you', 'have', 'for', 'please', 'me', 'my', 'how', 'what', 'can', 'get', 'any', 'to', 'in', 'it', 'this', 'there'];
  function normText(v) {
    return String(v == null ? '' : v).toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '')
      .replace(/[’'`]/g, '').replace(/[^a-z0-9#\s.-]/g, ' ').replace(/\s+/g, ' ').trim();
  }
  function assistIntent(text) {
    const t = normText(text);
    const words = t.split(' ').filter(Boolean);
    const has = function (k) { return words.some(function (w) { return BOT_WORDS[k].indexOf(w) >= 0; }); };
    const idm = t.match(/(?:#\s*|\b(?:order|dalab(?:ka|kii)?)\s+(?:no\.?|number|lambar)?\s*#?\s*)(\d{1,7})\b/);
    const out = { intent: 'unknown', term: '', orderId: idm ? parseInt(idm[1], 10) : null };
    if (!words.length) return out;
    if (out.orderId) { out.intent = 'order'; return out; }
    const order = ['rx', 'credit', 'stock', 'incoming', 'order', 'pay', 'delivery', 'security', 'contact', 'find', 'help'];
    // "new orders" before "order"; "pay later" is credit, not payment
    if (has('incoming') && has('order')) { out.intent = 'incoming'; return out; }
    if (words.indexOf('later') >= 0 || words.indexOf('dambe') >= 0) { out.intent = 'credit'; return out; }
    for (let i = 0; i < order.length; i++) {
      const k = order[i];
      if (k === 'incoming') continue;
      if (has(k)) { out.intent = k; break; }
    }
    // the medicine words left after removing every keyword and filler word
    const all = [];
    Object.keys(BOT_WORDS).forEach(function (k) { Array.prototype.push.apply(all, BOT_WORDS[k]); });
    const rest = words.filter(function (w) { return all.indexOf(w) < 0 && BOT_FILLER.indexOf(w) < 0 && !/^\d+(mg|ml|g)?$/.test(w); });
    out.term = rest.join(' ').slice(0, 60);
    // one to three unknown words, nothing else: people usually just type the medicine name
    if (out.intent === 'unknown' && rest.length >= 1 && rest.length <= 3 && rest.join('').length >= 3) out.intent = 'find';
    if (out.intent === 'help' && out.term && rest.length <= 3 && !has('help') && words.length > rest.length + 1) out.intent = 'find';
    return out;
  }
  // business stock that needs attention: expired / near expiry (within `days`) batches, and listings low on sellable stock
  function stockAlerts(groups, days, low) {
    const out = { expiring: [], low: [] };
    (groups || []).forEach(function (g) {
      let sellable = 0;
      (g.batches || []).forEach(function (b) {
        const st = shelfStatus(b.expiry_date, 0);
        if (st.days <= days && Number(b.qty_on_hand) > 0) out.expiring.push({ name: g.name, strength: g.strength, batch_no: b.batch_no, days: st.days, qty: Number(b.qty_on_hand) });
        if (st.days >= 0) sellable += Number(b.qty_on_hand) || 0;
      });
      if (sellable < Math.max(low, Number(g.min_order_qty) || 0)) out.low.push({ name: g.name, strength: g.strength, qty: sellable });
    });
    out.expiring.sort(function (a, b) { return a.days - b.days; });
    out.low.sort(function (a, b) { return a.qty - b.qty; });
    return out;
  }

  // ---------- money held by CaafiHub (mobile money; recorded by an admin from the provider's confirmation) ----------
  // Commission in whole cents, rounded down, exactly as the server computes it (gross × bps / 10 000).
  function feeFor(gross, bps) {
    gross = Math.trunc(Number(gross) || 0); bps = Math.trunc(Number(bps) || 0);
    return Math.trunc(gross / 10000) * bps + Math.trunc(((gross % 10000) * bps) / 10000);
  }
  // What an admin may record next for one order, with the only amount the server will accept.
  // rec: GET /admin/finance/orders/{id}/reconciliation; order: a row with status, payment_method, total_cents.
  function moneyPlan(rec, order) {
    const out = { eligible: false, reason: '', status: (rec && rec.status) || 'unrecorded', actions: [], fee: 0, bps: null };
    if (!order || order.payment_method !== 'mobile_money') { out.reason = 'not_mobile_money'; return out; }
    out.eligible = true;
    const pay = ((rec && rec.entries) || []).filter(function (e) { return e.kind === 'payment'; })[0];
    if (pay) { out.bps = Number(pay.commission_bps); out.fee = feeFor(pay.amount_cents, pay.commission_bps); }
    if (order.status !== 'delivered') { out.reason = 'not_delivered'; return out; }
    // the server lists the only amounts it will accept next (fees locked on the order); use them when present
    const ex = rec && rec.expected;
    if (ex) {
      if (ex.payment_cents != null) out.actions.push({ kind: 'payment', amount: Number(ex.payment_cents) });
      if (ex.settlement_cents != null) out.actions.push({ kind: 'settlement', amount: Number(ex.settlement_cents) });
      if (ex.refund_cents != null) out.actions.push({ kind: 'refund', amount: Number(ex.refund_cents) });
      return out;
    }
    if (out.status === 'unrecorded') out.actions.push({ kind: 'payment', amount: Number(order.total_cents) });
    else if (out.status === 'recorded' && pay) {
      out.actions.push({ kind: 'settlement', amount: Number(pay.amount_cents) - out.fee });
      out.actions.push({ kind: 'refund', amount: Number(pay.amount_cents) });
    }
    return out;
  }
  // "5" or "2.5" (%) -> 500 / 250 basis points; null when not a percentage the server accepts (0-50%, up to 2 decimals)
  function pctToBps(v) {
    const t = String(v == null ? '' : v).trim().replace(',', '.');
    if (!/^\d{1,2}(\.\d{1,2})?$/.test(t)) return null;
    const bps = Math.round(parseFloat(t) * 100);
    return bps >= 0 && bps <= 5000 ? bps : null;
  }
  function bpsToPct(b) { const n = Number(b) / 100; return (Math.round(n * 100) / 100).toString(); }
  // "$0.20" / "0.2" -> 20 cents; null when invalid (0 - 10.00)
  function moneyToCents(v) {
    const t = String(v == null ? '' : v).trim().replace(/^\$/, '').replace(',', '.');
    if (!/^\d{1,4}(\.\d{1,2})?$/.test(t)) return null;
    return Math.round(parseFloat(t) * 100);
  }

  // A provider transaction reference as the server accepts it (letters, digits and . _ : -, 3-120 characters).
  function refOk(v) { return /^[A-Za-z0-9][A-Za-z0-9._:-]{2,119}$/.test(String(v == null ? '' : v).trim()); }

  // ---------- two-step sign-in (TOTP via Supabase, proxied by /auth/mfa/*) ----------
  const MFA_REQUIRED = 'Second factor verification is required';
  // { enabled, aal, factors }. enabled=false when the server has 2FA switched off. Other errors are thrown.
  async function mfaState() {
    try {
      const r = await api('GET', '/auth/mfa/factors');
      return { enabled: true, aal: r && r.aal === 'aal2' ? 'aal2' : 'aal1', factors: (r && Array.isArray(r.factors)) ? r.factors : [] };
    } catch (e) {
      if (e && e.status === 503 && e.message === 'MFA is not enabled') return { enabled: false, aal: 'aal1', factors: [] };
      throw e;
    }
  }
  // What the user has to do next: 'off' | 'ok' (passed) | 'challenge' (enter code) | 'enroll' (set up an app first)
  function mfaNext(s) {
    if (!s || !s.enabled) return 'off';
    if (s.aal === 'aal2') return 'ok';
    const has = (s.factors || []).some(function (f) { return f && f.status === 'verified' && f.factor_type === 'totp'; });
    return has ? 'challenge' : 'enroll';
  }
  function verifiedFactors(s) {
    return ((s && s.factors) || []).filter(function (f) { return f && f.status === 'verified' && f.factor_type === 'totp'; });
  }
  function normCode(v) { return String(v == null ? '' : v).replace(/\D/g, '').slice(0, 6); }
  function groupSecret(v) { return String(v == null ? '' : v).replace(/\s+/g, '').replace(/(.{4})(?=.)/g, '$1 '); }
  // Where to go right after logging in: the 2FA page when it still has to be passed, otherwise the user's home.
  async function afterLogin(me) {
    if (me && me.features && me.features.mfa === false) return homeFor(me); // switched off: nothing to ask
    let s = null;
    try { s = await mfaState(); } catch (e) { s = null; } // server will still enforce it on every protected call
    const n = mfaNext(s);
    return (n === 'enroll' || n === 'challenge') ? '/security' : homeFor(me);
  }

  // Reads the URL fragment Supabase adds to a password-reset link. Returns { token } only for a recovery
  // session; an expired or used link comes back as #error=...&error_code=otp_expired, which gives { token: '' }.
  function recoveryFromHash(hash) {
    const q = new URLSearchParams(String(hash || '').replace(/^#/, ''));
    const tok = q.get('access_token') || '';
    const ok = !q.get('error') && q.get('type') === 'recovery' && /^[\w-]+\.[\w-]+\.[\w-]+$/.test(tok);
    return { token: ok ? tok : '' };
  }

  // Download a protected file (e.g. a prescription) with the user's token; returns a Blob. Errors as api().
  async function fetchFile(path) {
    const tok = Auth.token();
    let res;
    try { res = await env.fetch(path, { method: 'GET', headers: tok ? { Authorization: 'Bearer ' + tok } : {} }); }
    catch (e) { throw ApiError(t('err.network'), 0); }
    if (!res.ok) {
      let data = null;
      try { data = await res.json(); } catch (e) { /* not JSON */ }
      throw ApiError((data && data.error) || ('HTTP ' + res.status), res.status);
    }
    return res.blob();
  }
  // Prescription file check before upload (the server checks again): PDF, JPG or PNG, at most 2 MB.
  function rxFileProblem(file) {
    if (!file) return 'rx.err_file';
    if (['application/pdf', 'image/jpeg', 'image/png'].indexOf(file.type) < 0) return 'rx.err_type';
    if (file.size > 2 * 1024 * 1024) return 'rx.err_size';
    if (file.size === 0) return 'rx.err_file';
    return '';
  }

  async function login(email, password) {
    const r = await api('POST', '/auth/login', { email: email, password: password });
    Auth.setSession(r);
    return api('GET', '/me');
  }

  // Ends the session on the server too (revokes the refresh token), then forgets it locally.
  async function logout() {
    const tok = Auth.token();
    if (tok) {
      try { await env.fetch('/auth/logout', { method: 'POST', headers: { Accept: 'application/json', Authorization: 'Bearer ' + tok } }); } catch (e) { /* offline: still log out locally */ }
    }
    Auth.clear();
  }

  // Which dashboard a logged-in user belongs on.
  // platform admin roles (no organization). 'admin' is the Super Admin; the server enforces every scope.
  const ADMIN_ROLES = { admin: 'super', admin_reviewer: 'reviewer', admin_support: 'support' };
  function adminScope(role) { return ADMIN_ROLES[role] || null; }
  // admin pages each scope can open, in menu order (first = landing page); mirrors the API's route scopes
  const ADMIN_TABS = {
    super: ['overview', 'review', 'orgs', 'orders', 'fees', 'risk', 'trade', 'medicines', 'log'],
    reviewer: ['review'],
    support: ['orders'],
  };
  function adminTabs(scope) { return (ADMIN_TABS[scope] || []).slice(); }
  // a moderation note: 1..500 characters after trimming, no NUL (same rule as the API)
  function reasonOk(v) { const t = String(v == null ? '' : v).trim(); return t.length >= 1 && t.length <= 500 && t.indexOf('\0') < 0; }

  function homeFor(me) {
    if (!me || !me.user) return '/login';
    if (adminScope(me.user.role)) return '/admin';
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

  // City / district, mirroring Input::place: 2-60 characters after trimming and collapsing spaces.
  function placeOk(s) { const v = String(s || '').trim().replace(/\s+/g, ' '); return v.length >= 2 && v.length <= 60; }

  // Delivery details, mirroring OrderController::store: address 5-300 chars; phone = digits with an optional
  // leading + and single spaces/dashes between digits, 7-15 digits in total.
  function phoneOk(phone) {
    const p = String(phone || '').trim();
    const digits = p.replace(/\D/g, '').length;
    return /^\+?\d+(?:[ -]\d+)*$/.test(p) && digits >= 7 && digits <= 15;
  }
  function deliveryOk(address, phone) {
    const a = String(address || '').trim();
    return a.length >= 5 && a.length <= 300 && phoneOk(phone);
  }
  // "2026-12-03 14:05:09" (UTC, from the API) -> "3 Dec 14:05" in the viewer's local time
  const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  function shortTime(utc) {
    const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(String(utc || ''));
    if (!m) return '';
    const d = new Date(Date.UTC(+m[1], +m[2] - 1, +m[3], +m[4], +m[5]));
    const pad = function (n) { return (n < 10 ? '0' : '') + n; };
    return d.getDate() + ' ' + MONTHS[d.getMonth()] + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
  }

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
      payload: function (paymentMethod, delivery) {
        const d = delivery || {};
        return {
          items: state.lines.map(function (l) { return { listing_id: l.listing_id, qty: l.qty }; }),
          payment_method: paymentMethod,
          delivery_address: String(d.address || '').trim(),
          delivery_phone: String(d.phone || '').trim(),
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

  // ---------- redesign helpers (pure; tested) ----------
  // medicines.form is free text typed by an admin; map it to one of the pack drawings (#pk-*)
  const PACKS = [
    ['capsule', /caps|kaabsuul/i], ['syrup', /syrup|suspension|solution|liquid|drops?|sharoobo/i],
    ['sachet', /sachet|powder|granule|bac/i], ['inhaler', /inhal|spray|buufin/i],
    ['injection', /inject|vial|ampoule|ampule|irbad/i], ['tablet', /tab|kiniin|lozenge/i],
  ];
  function packKind(form) {
    const f = String(form || '');
    for (let i = 0; i < PACKS.length; i++) if (PACKS[i][1].test(f)) return PACKS[i][0];
    return 'box';
  }
  // a stable colour per medicine (same medicine = same pack colour everywhere)
  function packStyle(id) {
    const h = (Math.abs(Number(id) || 0) * 137) % 360;
    return '--pc:hsl(' + h + ' 68% 46%);--pl:hsl(' + h + ' 80% 88%)';
  }
  // whole months from today's month to the expiry month (0 = expires this month, negative = past)
  function monthsLeft(expiryISO, todayISO) {
    const e = String(expiryISO).split('-'); const t = String(todayISO).split('-');
    return (+e[0] - +t[0]) * 12 + (+e[1] - +t[1]);
  }

  function groupInventory(rows) { // /my/inventory is one row per (listing, batch)
    const by = {};
    const out = [];
    rows.forEach(function (r) {
      let g = by[r.listing_id];
      if (!g) {
        g = by[r.listing_id] = {
          listing_id: r.listing_id, name: r.name, strength: r.strength, form: r.form,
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
    ApiError: ApiError, api: api, Auth: Auth, login: login, logout: logout, homeFor: homeFor, recoveryFromHash: recoveryFromHash,
    SUPPORT_EMAIL: SUPPORT_EMAIL, normText: normText, assistIntent: assistIntent, stockAlerts: stockAlerts,
    fetchFile: fetchFile, rxFileProblem: rxFileProblem,
    feeFor: feeFor, moneyPlan: moneyPlan, refOk: refOk, pctToBps: pctToBps, bpsToPct: bpsToPct, moneyToCents: moneyToCents,
    mfaState: mfaState, mfaNext: mfaNext, verifiedFactors: verifiedFactors, normCode: normCode, groupSecret: groupSecret, afterLogin: afterLogin, MFA_REQUIRED: MFA_REQUIRED,
    money: money, toCents: toCents, passwordStrength: passwordStrength, isEmail: isEmail, deliveryOk: deliveryOk, placeOk: placeOk, phoneOk: phoneOk, shortTime: shortTime, shelfStatus: shelfStatus,
    createCart: createCart, TRANSITIONS: TRANSITIONS, actionsFor: actionsFor, roleIn: roleIn,
    groupInventory: groupInventory, debounce: debounce,
    packKind: packKind, packStyle: packStyle, monthsLeft: monthsLeft,
    adminScope: adminScope, adminTabs: adminTabs, reasonOk: reasonOk,
  };
});
