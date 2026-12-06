/*
 * Alpine components. Thin on purpose: every rule/helper lives in core.js (tested in Node),
 * every business rule lives on the server.
 */
document.addEventListener('alpine:init', function () {
  const CH = window.CH;
  const metaContent = function (n) { const m = document.querySelector('meta[name="' + n + '"]'); return m ? m.content : ''; };
  const CURRENCY = metaContent('ch-currency') || 'USD';
  const MIN_SHELF = parseInt(metaContent('ch-min-shelf') || '30', 10);
  const ORG_TYPES = ['customer', 'retailer', 'wholesaler', 'distributor', 'manufacturer'];
  const app = function () { return Alpine.store('app'); };
  const tr = function (k, p) { return Alpine.store('i').t(k, p); };
  const fail = function (e) { app().toast(Alpine.store('i').err(e && e.message), 'err'); };

  // ---------- stores ----------
  Alpine.store('i', {
    lang: CH.lang(),
    t: function (key, p) { return CH.t(key, p, this.lang); }, // reads this.lang => re-renders on switch
    err: function (m) { return CH.errorText(m, this.lang); },
    money: function (c) { return CH.money(c, CURRENCY); },
    set: function (l) { CH.setLang(l); this.lang = l; document.documentElement.lang = l; },
    toggle: function () { this.set(this.lang === 'so' ? 'en' : 'so'); },
  });
  document.documentElement.lang = CH.lang();

  Alpine.store('app', {
    me: null,
    mfa: null, // { enabled, aal, factors } once a dashboard has loaded
    rx: null,  // prescriptions: 'off' (switched off) | 'customer' | 'pharmacist' | 'none' (not authorised)
    rxRows: [],
    toasts: [],
    badges: {},
    ask: null, // in-page confirm dialog: { title, text, yes, danger, resolve }
    get orgLabel() {
      const o = this.org;
      if (!o) return this.isAdmin && this.me ? tr('admin.scope_' + this.adminScope) + ' · ' + this.me.user.email : '';
      if (o.org_type === 'retailer') return tr(o.business_kind === 'clinic' ? 'land.clinic' : 'land.pharmacy');
      return tr('type.' + o.org_type);
    },
    get org() { return this.me ? this.me.org : null; },
    get caps() { return (this.me && this.me.capabilities) || { can_sell: false, can_buy: false }; },
    get adminScope() { return this.me ? CH.adminScope(this.me.user.role) : null; },
    get isAdmin() { return !!this.adminScope; },
    // may the signed-in user open this page? (businesses: role pages; admins: per scope, see CH.adminTabs)
    canTab(t) {
      if (this.isAdmin) return CH.adminTabs(this.adminScope).indexOf(t) >= 0;
      if (t === 'rx') return this.rx === 'pharmacist'; // only authorised pharmacists see the prescription queue
      return !(t === 'buy' && !this.caps.can_buy);
    },
    get verified() { return this.isAdmin || !!(this.org && this.org.status === 'verified'); },
    toast: function (msg, type) {
      const id = Date.now() + Math.random();
      this.toasts.push({ id: id, msg: msg, type: type || 'ok' });
      const self = this;
      setTimeout(function () { self.toasts = self.toasts.filter(function (x) { return x.id !== id; }); }, 4500);
    },
  });

  // Promise-based confirm rendered by partials/confirm (replaces window.confirm, which some in-app browsers block)
  const ask = function (text, opts) {
    opts = opts || {};
    return new Promise(function (resolve) {
      if (app().ask) app().ask.resolve(false); // only one question at a time
      app().ask = { title: opts.title || '', text: text, yes: opts.yes || tr('common.yes'), danger: !!opts.danger, resolve: resolve,
        input: !!opts.input, label: opts.label || '', value: '', placeholder: opts.placeholder || '', error: '' };
    });
  };
  Alpine.data('confirmBox', function () {
    return {
      answer(v) {
        const a = app().ask; if (!a) return;
        if (v && a.input) {
          if (!CH.reasonOk(a.value)) { a.error = tr('admin.reason_err'); return; }
          v = a.value.trim();
        }
        app().ask = null; a.resolve(v);
      },
    };
  });

  // Label mobile table cells with their column header (tables turn into cards on phones; see .tbl.stack-sm)
  const labelCells = function () {
    document.querySelectorAll('table.stack-sm').forEach(function (t) {
      const heads = Array.prototype.map.call(t.querySelectorAll('thead th'), function (th) { return th.textContent.trim(); });
      t.querySelectorAll('tbody tr').forEach(function (tr) {
        Array.prototype.forEach.call(tr.children, function (td, i) { if (heads[i]) td.setAttribute('data-l', heads[i]); });
      });
    });
  };
  new MutationObserver(function () { clearTimeout(labelCells.t); labelCells.t = setTimeout(labelCells, 50); })
    .observe(document.documentElement, { childList: true, subtree: true, characterData: true });

  // pack drawing helpers for views
  Alpine.store('pk', {
    kind: function (form) { return '#pk-' + CH.packKind(form); },
    style: function (id) { return CH.packStyle(id); },
  });

  // ---------- public pages ----------
  Alpine.data('loginForm', function () {
    return {
      email: '', password: '', show: false, loading: false, error: '',
      async init() {
        if (!CH.Auth.token()) return;
        try { location.replace(await CH.afterLogin(await CH.api('GET', '/me'))); } catch (e) { CH.Auth.clear(); }
      },
      async submit() {
        this.error = '';
        if (!CH.isEmail(this.email) || !this.password) { this.error = tr('login.fill'); return; }
        this.loading = true;
        try {
          const me = await CH.login(this.email.trim(), this.password);
          location.href = await CH.afterLogin(me);
        } catch (e) { this.error = Alpine.store('i').err(e.message); } finally { this.loading = false; }
      },
    };
  });

  // ---------- 2FA page (/security): set up an authenticator app, enter the code, or manage the app ----------
  Alpine.data('securityPage', function () {
    return {
      state: 'loading', // loading | off | enroll | challenge | ok | error
      me: null, factors: [], setup: null, code: '', loading: false, error: '', removing: false,
      async init() {
        if (!CH.Auth.token()) { location.replace('/login'); return; }
        try { this.me = await CH.api('GET', '/me'); } catch (e) { if (e.status !== 401) { this.error = Alpine.store('i').err(e.message); this.state = 'error'; } return; }
        await this.load();
      },
      async load() {
        this.error = '';
        if (this.me && this.me.features && this.me.features.mfa === false) { this.state = 'off'; return; }
        try {
          const st = await CH.mfaState();
          this.factors = CH.verifiedFactors(st);
          this.state = CH.mfaNext(st);
        } catch (e) { this.error = Alpine.store('i').err(e.message); this.state = 'error'; }
      },
      get home() { return this.me ? CH.homeFor(this.me) : '/login'; },
      secret() { return this.setup ? CH.groupSecret(this.setup.secret) : ''; },
      // QR drawn here from the otpauth address (no image from the network); empty if the QR script is missing
      qr() {
        if (!this.setup || typeof window.qrcode !== 'function') return '';
        try { const q = window.qrcode(0, 'M'); q.addData(this.setup.uri); q.make(); return q.createDataURL(5, 4); } catch (e) { return ''; }
      },
      async startSetup() {
        this.loading = true; this.error = '';
        try {
          // a unique name, so an unfinished earlier setup never blocks a new one
          const name = 'CaafiHub ' + new Date().toISOString().slice(0, 16).replace('T', ' ');
          this.setup = await CH.api('POST', '/auth/mfa/factors', { friendly_name: name });
          this.code = '';
        } catch (e) { this.error = Alpine.store('i').err(e.message); } finally { this.loading = false; }
      },
      // challenge + verify; on success the server returns a new (2FA-passed) session
      async check(factorId) {
        const c = CH.normCode(this.code);
        this.error = '';
        if (c.length !== 6) { this.error = tr('mfa.need6'); return false; }
        this.loading = true;
        try {
          const ch = await CH.api('POST', '/auth/mfa/factors/' + factorId + '/challenge', {});
          const v = await CH.api('POST', '/auth/mfa/factors/' + factorId + '/verify', { challenge_id: ch.challenge_id, code: c });
          CH.Auth.setSession(v);
          this.code = '';
          return true;
        } catch (e) {
          this.error = e.message === 'MFA request was rejected' ? tr('mfa.wrong') : Alpine.store('i').err(e.message);
          return false;
        } finally { this.loading = false; }
      },
      async finishSetup() {
        if (!this.setup) return;
        if (await this.check(this.setup.factor_id)) { this.setup = null; app().toast(tr('mfa.set_ok')); await this.load(); }
      },
      async enterCode() {
        if (!this.factors.length) return;
        if (await this.check(this.factors[0].id)) location.href = this.home;
      },
      async remove(f) {
        if (!(await ask(tr('mfa.remove_q'), { danger: true, yes: tr('mfa.remove') }))) return;
        this.removing = true;
        try {
          await CH.api('DELETE', '/auth/mfa/factors/' + f.id);
          CH.Auth.clear(); // the server signed this session out; log in again to set up a new app
          location.href = '/login';
        } catch (e) { fail(e); } finally { this.removing = false; }
      },
      async logout() { await CH.logout(); location.href = '/login'; },
    };
  });

  // "Forgot password", step 1: ask for a reset email. The server answers the same for every address.
  Alpine.data('forgotForm', function () {
    return {
      email: '', loading: false, sent: false, error: '',
      async submit() {
        this.error = '';
        if (!CH.isEmail(this.email)) { this.error = tr('reg.err_email'); return; }
        this.loading = true;
        try {
          await CH.api('POST', '/auth/forgot', { email: this.email.trim() });
          this.sent = true;
        } catch (e) { this.error = Alpine.store('i').err(e.message); } finally { this.loading = false; }
      },
    };
  });

  // Step 2: the email link lands here with a recovery session in the URL fragment (#access_token=...&type=recovery).
  // The token is taken out of the address bar at once and only ever sent to our own server.
  Alpine.data('resetForm', function () {
    return {
      token: '', password: '', password2: '', show: false, loading: false, done: false, bad: false, error: '',
      init() {
        const p = CH.recoveryFromHash(location.hash);
        if (location.hash) { try { history.replaceState(null, '', location.pathname); } catch (e) { /* ignore */ } }
        if (p.token) this.token = p.token; else this.bad = true;
      },
      async submit() {
        this.error = '';
        if (this.password.length < 8) { this.error = tr('reg.err_pw'); return; }
        if (this.password !== this.password2) { this.error = tr('reset.mismatch'); return; }
        this.loading = true;
        try {
          await CH.api('POST', '/auth/reset', { access_token: this.token, password: this.password });
          CH.Auth.clear(); // every session was signed out on the server
          this.token = ''; this.password = ''; this.password2 = '';
          this.done = true;
        } catch (e) {
          if (e.message === 'reset link is invalid or has expired') { this.bad = true; this.token = ''; }
          else this.error = Alpine.store('i').err(e.message);
        } finally { this.loading = false; }
      },
    };
  });

  Alpine.data('registerWizard', function () {
    return {
      step: 1, loading: false, error: '', show: false, types: [],
      form: { org_type: '', business_kind: '', org_name: '', license_no: '', city: '', district: '', name: '', email: '', password: '', password2: '' },
      async init() {
        try { this.types = (await CH.api('GET', '/meta/org-types')).org_types; } catch (e) { this.types = ['customer', 'retailer', 'wholesaler']; }
        const pre = new URLSearchParams(location.search).get('type'); // landing page deep-links
        const map = { customer: ['customer', ''], pharmacy: ['retailer', 'pharmacy'], clinic: ['retailer', 'clinic'], wholesaler: ['wholesaler', ''], distributor: ['distributor', ''], manufacturer: ['manufacturer', ''] };
        if (pre && map[pre] && this.types.indexOf(map[pre][0]) >= 0) { this.pick(map[pre][0], map[pre][1]); }
      },
      // customer: 1 type -> 2 account; business: 1 type -> 2 business -> 3 account
      get isBusiness() { return !!this.form.org_type && this.form.org_type !== 'customer'; },
      get lastStep() { return this.isBusiness ? 3 : 2; }, // the last step is always the account step
      get accountStep() { return this.lastStep; },
      get options() {
        const out = [];
        const self = this;
        ORG_TYPES.forEach(function (ty) {
          if (self.types.indexOf(ty) < 0) return;
          if (ty === 'retailer') {
            out.push({ id: 'pharmacy', org_type: 'retailer', kind: 'pharmacy', icon: 'pill' });
            out.push({ id: 'clinic', org_type: 'retailer', kind: 'clinic', icon: 'clinic' });
          } else {
            out.push({ id: ty, org_type: ty, kind: '', icon: ty === 'customer' ? 'user' : (ty === 'wholesaler' ? 'box' : (ty === 'distributor' ? 'truck' : 'factory')) });
          }
        });
        return out;
      },
      pick(orgType, kind) { this.form.org_type = orgType; this.form.business_kind = kind || ''; this.error = ''; this.step = 2; },
      isPicked(o) { return this.form.org_type === o.org_type && this.form.business_kind === o.kind; },
      get strength() { return CH.passwordStrength(this.form.password); },
      validate(step) {
        const f = this.form;
        if (step === 1 && !f.org_type) return tr('reg.err_type');
        if (this.isBusiness && step === 2) {
          if (!f.org_name.trim()) return tr('reg.err_org');
          if (!f.license_no.trim()) return tr('reg.err_license');
          if (!CH.placeOk(f.city) || !CH.placeOk(f.district)) return tr('reg.err_location');
        }
        if (step === this.accountStep) {
          if (!f.name.trim()) return tr('reg.err_name');
          if (!CH.isEmail(f.email)) return tr('reg.err_email');
          if (!this.strength.ok) return tr('reg.err_pw');
          if (f.password !== f.password2) return tr('reg.err_pw2');
        }
        return '';
      },
      next() {
        this.error = this.validate(this.step);
        if (!this.error && this.step < this.lastStep) this.step++;
      },
      back() { this.error = ''; if (this.step > 1) this.step--; },
      async submit() {
        this.error = this.validate(this.step);
        if (this.error) return;
        const f = this.form;
        const body = this.isBusiness
          ? { org_type: f.org_type, org_name: f.org_name.trim(), license_no: f.license_no.trim(), city: f.city.trim(), district: f.district.trim(), name: f.name.trim(), email: f.email.trim(), password: f.password }
          : { org_type: 'customer', org_name: f.name.trim(), name: f.name.trim(), email: f.email.trim(), password: f.password }; // a customer is a one-person organization
        if (f.org_type === 'retailer') body.business_kind = f.business_kind || 'pharmacy';
        this.loading = true;
        try {
          await CH.api('POST', '/auth/register', body);
          const me = await CH.login(f.email.trim(), f.password);
          location.href = await CH.afterLogin(me);
        } catch (e) { this.error = Alpine.store('i').err(e.message); } finally { this.loading = false; }
      },
    };
  });

  // ---------- dashboard shell ----------
  // Prescriptions: find out once per page whether the feature is on and what this user may do with it.
  async function loadRx(me) {
    const o = me && me.org;
    app().rx = null; app().rxRows = [];
    if (!o || o.status !== 'verified' || (o.org_type !== 'customer' && o.org_type !== 'retailer')) return;
    if (me.features && me.features.prescriptions === false) { app().rx = 'off'; return; } // no request while switched off
    try {
      app().rxRows = await CH.api('GET', '/prescriptions');
      app().rx = o.org_type === 'customer' ? 'customer' : 'pharmacist';
    } catch (e) { app().rx = e.message === 'Prescription review is not enabled' ? 'off' : 'none'; }
  }
  async function refreshRx() {
    try { app().rxRows = await CH.api('GET', '/prescriptions'); } catch (e) { fail(e); }
  }
  // open a protected file in a new tab (falls back to download where pop-ups are blocked)
  async function openFile(path, name) {
    const blob = await CH.fetchFile(path);
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url; a.download = name; a.rel = 'noopener';
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(function () { URL.revokeObjectURL(url); }, 60000);
  }

  Alpine.data('dash', function (home, tabsCsv) {
    const tabs = tabsCsv.split(',');
    return {
      tab: (location.hash || '').slice(1) || tabs[0], ready: false, loadError: '',
      async init() {
        if (!CH.Auth.token()) { location.replace('/login'); return; }
        try {
          const me = await CH.api('GET', '/me');
          const h = CH.homeFor(me);
          if (h !== home) { location.replace(h); return; }
          app().me = me;
          try {
            app().mfa = (me.features && me.features.mfa === false) ? { enabled: false, aal: 'aal1', factors: [] } : await CH.mfaState();
            const next = CH.mfaNext(app().mfa);
            if (next === 'enroll' || next === 'challenge') { location.replace('/security'); return; }
          } catch (e) { app().mfa = null; } // the server still enforces 2FA on every protected call
          await loadRx(me);
          if (tabs.indexOf(this.tab) < 0 || !app().canTab(this.tab)) {
            this.tab = tabs.filter(function (t) { return app().canTab(t); })[0] || tabs[0];
          }
          this.ready = true;
        } catch (e) { if (e.status !== 401) this.loadError = Alpine.store('i').err(e.message); }
      },
      go(t) {
        if (tabs.indexOf(t) < 0 || !app().canTab(t)) return; // never land on a page this role does not have
        if (this.tab === t) return;
        this.tab = t; try { history.replaceState(null, '', '#' + t); } catch (e) { /* ignore */ }
        try { window.scrollTo(0, 0); } catch (e) { /* ignore */ }
      },
      hasTab(t) { return tabs.indexOf(t) >= 0; },
      async refreshMe() { try { app().me = await CH.api('GET', '/me'); } catch (e) { fail(e); } },
      async logout() { await CH.logout(); location.href = '/login'; },
    };
  });

  // ---------- business location prompt (businesses created before locations existed) ----------
  Alpine.data('locationForm', function () {
    return {
      city: '', district: '', saving: false,
      async save() {
        if (!CH.placeOk(this.city) || !CH.placeOk(this.district)) { app().toast(tr('reg.err_location'), 'err'); return; }
        this.saving = true;
        try {
          const r = await CH.api('POST', '/me/location', { city: this.city.trim(), district: this.district.trim() });
          app().me.org.city = r.city; app().me.org.district = r.district;
          app().toast(tr('loc.saved'));
        } catch (e) { fail(e); } finally { this.saving = false; }
      },
    };
  });

  // ---------- buying: search + cart + checkout ----------
  Alpine.data('shop', function () {
    const cart = CH.createCart(CH.env.cartStorage);
    return {
      q: '', loading: true, results: [], cartOpen: false, pay: 'cod', placing: false,
      lines: [], total: 0, count: 0, seller: '', problems: [], address: '', phone: '', area: '',
      credits: [], form: 'all', otcOnly: false, areaOpen: false, areaDraft: '', lastOrder: null,
      forms: ['tablet', 'capsule', 'syrup', 'sachet', 'inhaler', 'injection'],
      // customer storefront: filter what the search returned by pack type / no prescription
      get shown() {
        const self = this;
        return this.results.filter(function (l) {
          return (self.form === 'all' || CH.packKind(l.form) === self.form) && (!self.otcOnly || !l.requires_prescription);
        });
      },
      // business "buy stock": the same medicine from several suppliers, side by side (cheapest first)
      get compare() {
        const by = {}; const out = [];
        this.results.forEach(function (l) {
          let g = by[l.medicine_id];
          if (!g) { g = by[l.medicine_id] = { medicine_id: l.medicine_id, name: l.name, strength: l.strength, form: l.form, generic_name: l.generic_name, requires_prescription: l.requires_prescription, offers: [] }; out.push(g); }
          g.offers.push(l);
        });
        out.forEach(function (g) { g.offers.sort(function (a, b) { return a.unit_price_cents - b.unit_price_cents; }); });
        return out;
      },
      creditFrom(sellerId) { return this.credits.find(function (c) { return c.seller_org_id === sellerId && c.active; }) || null; },
      // most recent order as a buyer, for the "Buy again" card (customers)
      async loadLast() {
        if (this.buyerType !== 'customer') return;
        try {
          const rows = await CH.api('GET', '/orders');
          this.lastOrder = rows.find(function (r) { return r.my_role === 'buyer' && r.status !== 'cancelled'; }) || null;
        } catch (e) { this.lastOrder = null; }
      },
      async buyAgain() {
        if (!this.lastOrder) return;
        try {
          const r = await CH.api('GET', '/orders/' + this.lastOrder.id + '/reorder');
          if (!r.items.length) { app().toast(tr('orders.reorder_none'), 'err'); return; }
          this.reorder(r);
        } catch (e) { fail(e); }
      },
      openArea() { this.areaDraft = this.area; this.areaOpen = true; },
      saveArea() { this.area = this.areaDraft.trim(); this.areaOpen = false; this.search(); },
      init() {
        try { this.area = CH.env.cartStorage.getItem('ch.area') || ''; } catch (e) { /* ignore */ }
        this.loadCredit();
        // last delivery details used on this device (cleared on logout)
        try { const d = JSON.parse(CH.env.cartStorage.getItem('ch.delivery') || '{}'); this.address = d.address || ''; this.phone = d.phone || ''; } catch (e) { /* ignore */ }
        this.sync(); this.search(); this.loadLast();
      },
      get deliveryReady() { return CH.deliveryOk(this.address, this.phone); },
      // credit line (pay later) from the seller in the cart, if that seller gave this business one
      async loadCredit() {
        if (this.buyerType === 'customer' || !this.buyerType) return;
        try { this.credits = (await CH.api('GET', '/credit')).received; } catch (e) { this.credits = []; }
      },
      get creditLine() {
        const sid = this.lines.length ? cart.state().seller_org_id : null; // this.lines: reactive dependency
        return this.credits.find(function (c) { return c.seller_org_id === sid && c.active; }) || null;
      },
      get creditOk() { const c = this.creditLine; return !!c && c.overdue_cents === 0 && this.total <= c.available_cents; },
      get buyerType() { return app().org ? app().org.org_type : ''; },
      rxLocked(l) { return this.buyerType === 'customer' && !!l.requires_prescription; },
      // ---- customer: send a prescription for a medicine that needs one (feature switch on the server) ----
      rxFor: null, rxQty: 1, rxFile: null, rxBusy: false, rxErr: '',
      get rxOn() { return app().rx === 'customer'; },
      rxStart(l) { this.rxFor = l; this.rxQty = Math.max(1, Number(l.min_order_qty) || 1); this.rxFile = null; this.rxErr = ''; },
      rxPick(ev) { this.rxFile = (ev.target.files && ev.target.files[0]) || null; this.rxErr = this.rxFile ? (CH.rxFileProblem(this.rxFile) ? tr(CH.rxFileProblem(this.rxFile)) : '') : ''; },
      async rxSend() {
        const l = this.rxFor; if (!l) return;
        const problem = CH.rxFileProblem(this.rxFile);
        const qty = parseInt(this.rxQty, 10);
        this.rxErr = '';
        if (problem) { this.rxErr = tr(problem); return; }
        if (!(qty >= (Number(l.min_order_qty) || 1))) { this.rxErr = tr('rx.err_qty', { n: l.min_order_qty || 1 }); return; }
        const fd = new FormData();
        fd.append('listing_id', String(l.id)); fd.append('qty', String(qty)); fd.append('document', this.rxFile);
        this.rxBusy = true;
        try {
          await CH.api('POST', '/prescriptions', fd);
          this.rxFor = null;
          app().toast(tr('rx.sent'));
          await refreshRx();
        } catch (e) { this.rxErr = Alpine.store('i').err(e.message); } finally { this.rxBusy = false; }
      },
      async rxOpenDoc(r) { try { await openFile('/prescriptions/' + r.id + '/document', 'prescription-' + r.id); } catch (e) { fail(e); } },
      async search() {
        this.loading = true;
        try { CH.env.cartStorage.setItem('ch.area', this.area.trim()); } catch (e) { /* ignore */ }
        const qs = '?q=' + encodeURIComponent(this.q.trim()) + (this.area.trim() ? '&area=' + encodeURIComponent(this.area.trim()) : '');
        try { this.results = await CH.api('GET', '/listings' + qs); } catch (e) { fail(e); } finally { this.loading = false; }
      },
      sync() {
        // fresh copies: the cart mutates its line objects in place, which Alpine cannot see (stale qty/line totals)
        this.lines = cart.lines().map(function (l) { return Object.assign({}, l); });
        this.total = cart.total();
        this.count = cart.count();
        this.seller = cart.state().seller_name || '';
        this.problems = cart.issues(this.buyerType);
        if (this.pay === 'credit' && !this.creditLine) this.pay = 'cod'; // seller changed: no credit with the new one
        this.requote();
      },
      // what the server says this cart costs (goods + app fee); the page never works fees out itself
      quote: null, quoteSeq: 0, quoteTimer: null,
      requote() {
        clearTimeout(this.quoteTimer);
        if (!this.lines.length) { this.quote = null; return; }
        const self = this;
        this.quoteTimer = setTimeout(async function () {
          const seq = ++self.quoteSeq;
          const items = cart.lines().map(function (l) { return { listing_id: l.listing_id, qty: l.qty }; });
          try {
            const q = await CH.api('POST', '/checkout/quote', { items: items });
            if (seq === self.quoteSeq) self.quote = q;
          } catch (e) { if (seq === self.quoteSeq) self.quote = null; } // the server still prices the order itself
        }, 250);
      },
      get payTotal() { return this.quote ? this.quote.buyer_total_cents : this.total; },
      async add(l) {
        let r = cart.add(l);
        if (!r.ok && r.error === 'one_seller') {
          if (!(await ask(tr('cart.switch_seller', { seller: cart.state().seller_name }), { title: tr('cart.new_cart'), yes: tr('cart.clear_add') }))) return;
          cart.clear();
          r = cart.add(l);
        }
        if (!r.ok) { this.sync(); app().toast(tr('cart.err_' + r.error), 'err'); return; } // sync: the cart may have been cleared
        this.sync();
        app().toast(tr('cart.added', { name: l.name }));
      },
      // Fill the cart from "Order again" (one seller per order, so one seller per cart still holds).
      async reorder(r) {
        if (cart.lines().length && cart.state().seller_org_id !== r.items[0].seller_org_id
            && !(await ask(tr('cart.switch_seller', { seller: cart.state().seller_name }), { title: tr('cart.new_cart'), yes: tr('cart.clear_add') }))) return;
        cart.clear();
        r.items.forEach(function (it) { if (cart.add(it).ok) cart.setQty(it.id, it.qty); });
        this.sync();
        this.cartOpen = true;
        if (r.unavailable.length) app().toast(tr('orders.reorder_missing', { names: r.unavailable.join(', ') }), 'err');
      },
      place(l) { return [l.seller_district, l.seller_city].filter(Boolean).join(', '); },
      // the box always shows what will be ordered (the cart clamps to 1..stock)
      setQty(id, v, el) {
        cart.setQty(id, v); this.sync();
        if (el) { const l = this.lines.find(function (x) { return x.listing_id === id; }); el.value = l ? l.qty : ''; }
      },
      step(id, d, cur) { cart.setQty(id, cur + d); this.sync(); },
      remove(id) { cart.remove(id); this.sync(); if (!this.count) this.cartOpen = false; },
      problemText(p) { return tr('cart.issue_' + p.code, { name: p.name, min: p.min }); },
      async checkout() {
        if (this.placing || !this.lines.length || this.problems.length) return;
        if (!this.deliveryReady) { app().toast(tr('cart.need_delivery'), 'err'); return; }
        if (this.pay === 'credit' && !this.creditOk) { app().toast(tr('cart.credit_short'), 'err'); return; }
        this.placing = true;
        try {
          // price lock: ask the server for the total right now; if it is not what the buyer sees, show it and stop
          const items = cart.lines().map(function (l) { return { listing_id: l.listing_id, qty: l.qty }; });
          clearTimeout(this.quoteTimer); this.quoteSeq++;
          const fresh = await CH.api('POST', '/checkout/quote', { items: items });
          const shown = this.payTotal;
          this.quote = fresh;
          if (fresh.buyer_total_cents !== shown) {
            app().toast(tr('cart.total_changed', { amount: Alpine.store('i').money(fresh.buyer_total_cents) }), 'err');
            return;
          }
          const delivery = { address: this.address, phone: this.phone };
          const body = cart.payload(this.pay, delivery);
          body.expected_total_cents = fresh.buyer_total_cents; // the server refuses the order if its total differs
          const order = await CH.api('POST', '/orders', body);
          try { CH.env.cartStorage.setItem('ch.delivery', JSON.stringify(delivery)); } catch (e) { /* ignore */ }
          cart.clear(); this.sync(); this.cartOpen = false;
          this.pay = 'cod';
          window.dispatchEvent(new CustomEvent('ch-credit')); // available credit may have changed
          app().toast(tr('cart.placed', { id: order.id }));
          window.dispatchEvent(new CustomEvent('ch-orders'));
          window.dispatchEvent(new CustomEvent('ch-goto', { detail: 'orders' }));
          this.search(); // availability changed
          this.loadLast();
        } catch (e) {
          if (e.message === 'The total changed. Check the new total and order again.') { this.requote(); }
          fail(e); this.search();
        } finally { this.placing = false; }
      },
    };
  });

  // ---------- orders (buyer and seller side) ----------
  Alpine.data('orders', function () {
    return {
      rows: [], loading: true, filter: 'all', status: '', detail: null, busy: false, driver: { name: '', phone: '' }, sel: [],
      async init() { await this.load(); },
      async load() {
        try { this.rows = await CH.api('GET', '/orders'); } catch (e) { fail(e); } finally { this.loading = false; }
        // sidebar badge: orders waiting for me (as seller) to confirm
        app().badges.orders = this.rows.filter(function (r) { return r.my_role === 'seller' && r.status === 'placed'; }).length;
        const ids = this.rows.map(function (r) { return r.id; });
        this.sel = this.sel.filter(function (id) { return ids.indexOf(id) >= 0; });
      },
      // seller: confirm several new orders at once (each still goes through the API's own checks)
      canPick(o) { return o.my_role === 'seller' && o.status === 'placed'; },
      toggleSel(id) { const i = this.sel.indexOf(id); if (i >= 0) this.sel.splice(i, 1); else this.sel.push(id); },
      async bulkConfirm() {
        const ids = this.sel.slice(); if (!ids.length) return;
        this.busy = true; let ok = 0; let err = null;
        for (let i = 0; i < ids.length; i++) {
          try { await CH.api('POST', '/orders/' + ids[i] + '/status', { status: 'confirmed' }); ok++; } catch (e) { err = err || e; }
        }
        this.sel = []; this.busy = false;
        if (ok) app().toast(tr('orders.bulk_done', { n: ok }));
        if (err) fail(err);
        await this.load();
        window.dispatchEvent(new CustomEvent('ch-stock'));
      },
      stepTitle(s) { return tr('status.' + s); },
      get both() { return app().caps.can_sell && app().caps.can_buy; },
      get shown() {
        const self = this;
        return this.rows.filter(function (r) {
          const roleOk = self.filter === 'all' || (self.filter === 'buy' && r.my_role === 'buyer') || (self.filter === 'sell' && r.my_role === 'seller');
          return roleOk && (!self.status || r.status === self.status);
        });
      },
      actions(status, role) { return CH.actionsFor(status, role); },
      async open(id) {
        try {
          const o = await CH.api('GET', '/orders/' + id);
          o.role = CH.roleIn(o, app().org.id);
          o.money = null;
          this.detail = o;
          if (o.payment_method === 'mobile_money') {
            const self = this;
            CH.api('GET', '/orders/' + id + '/finance')
              .then(function (m) { if (self.detail && self.detail.id === o.id) self.detail.money = m; })
              .catch(function () { /* older server or nothing recorded: the section stays hidden */ });
          }
          this.driver = { name: o.driver_name || '', phone: o.driver_phone || '' };
        } catch (e) { fail(e); }
      },
      async act(id, to) {
        if (to === 'cancelled' && !(await ask(tr('orders.confirm_cancel'), { yes: tr('act.cancelled'), danger: true }))) return;
        this.busy = true;
        try {
          await CH.api('POST', '/orders/' + id + '/status', { status: to });
          app().toast(tr('orders.updated'));
          await this.load();
          if (this.detail && this.detail.id === id) await this.open(id);
          window.dispatchEvent(new CustomEvent('ch-stock'));  // a cancel restocks batches
          window.dispatchEvent(new CustomEvent('ch-credit')); // ...and frees credit
        } catch (e) { fail(e); } finally { this.busy = false; }
      },
      get today() { return CH.env.today(); },
      // time a step happened ("3 Dec 14:05"), from the order's event log; '' if not recorded
      when(step) {
        const evs = (this.detail && this.detail.events) || [];
        let ev = null;
        for (let i = evs.length - 1; i >= 0; i--) if (evs[i].kind === step) { ev = evs[i]; break; }
        return ev ? CH.shortTime(ev.created_at) : '';
      },
      async setDriver(id) {
        const name = this.driver.name.trim();
        if (name.length < 2 || !CH.phoneOk(this.driver.phone)) { app().toast(tr('track.err_driver'), 'err'); return; }
        this.busy = true;
        try {
          await CH.api('POST', '/orders/' + id + '/driver', { driver_name: name, driver_phone: this.driver.phone.trim() });
          app().toast(tr('track.saved'));
          await this.open(id);
        } catch (e) { fail(e); } finally { this.busy = false; }
      },
      async markPaid(id) {
        if (!(await ask(tr('orders.confirm_paid'), { yes: tr('orders.mark_paid') }))) return;
        this.busy = true;
        try {
          await CH.api('POST', '/orders/' + id + '/paid');
          app().toast(tr('orders.updated'));
          await this.load();
          if (this.detail && this.detail.id === id) await this.open(id);
          window.dispatchEvent(new CustomEvent('ch-credit'));
        } catch (e) { fail(e); } finally { this.busy = false; }
      },
      // "Order again": today's stock and prices for the same items, sent to the shop's cart.
      async reorder(id) {
        this.busy = true;
        try {
          const r = await CH.api('GET', '/orders/' + id + '/reorder');
          if (!r.items.length) { app().toast(tr('orders.reorder_none'), 'err'); return; }
          this.detail = null;
          window.dispatchEvent(new CustomEvent('ch-goto', { detail: app().org.org_type === 'customer' ? 'shop' : 'buy' }));
          window.dispatchEvent(new CustomEvent('ch-reorder', { detail: r }));
        } catch (e) { fail(e); } finally { this.busy = false; }
      },
      steps: ['placed', 'confirmed', 'shipped', 'delivered'],
      stepIndex(s) { return this.steps.indexOf(s); },
    };
  });

  // ---------- business credit (pay later) ----------
  Alpine.data('credit', function () {
    return {
      loading: true, given: [], received: [], candidates: [], form: null, saving: false,
      async init() { await this.load(); },
      async load() {
        try {
          const r = await CH.api('GET', '/credit');
          this.given = r.given; this.received = r.received; this.candidates = r.candidates;
        } catch (e) { fail(e); } finally { this.loading = false; }
      },
      get termOptions() {
        const t = this.form ? Number(this.form.terms) : 30;
        return [7, 14, 30, 45, 60, 90].concat([7, 14, 30, 45, 60, 90].indexOf(t) < 0 ? [t] : []).sort(function (a, b) { return a - b; });
      },
      usedPct(c) { return c.limit_cents ? Math.min(100, Math.round(100 * c.owed_cents / c.limit_cents)) : 0; },
      edit(row) {
        const existing = row.limit_cents !== undefined;
        this.form = {
          buyer_org_id: existing ? row.buyer_org_id : row.id,
          name: existing ? row.other_name : row.name,
          limit: existing ? (row.limit_cents / 100).toFixed(2) : '',
          terms: existing ? row.terms_days : 30,
          active: existing ? !!row.active : true,
        };
      },
      async save() {
        const cents = CH.toCents(this.form.limit);
        if (!cents) { app().toast(tr('credit.err_limit'), 'err'); return; }
        this.saving = true;
        try {
          await CH.api('POST', '/credit', { buyer_org_id: this.form.buyer_org_id, limit_cents: cents, terms_days: this.form.terms, active: this.form.active });
          app().toast(tr('credit.saved'));
          this.form = null;
          await this.load();
        } catch (e) { fail(e); } finally { this.saving = false; }
      },
    };
  });

  // ---------- selling: listings + batches ----------
  Alpine.data('inventory', function () {
    return {
      groups: [], loading: true, creating: false,
      q: '', meds: [], medicine: null, price: '', moq: 1, saving: false,
      batch: { listing_id: null, batch_no: '', expiry: '', qty: '' },
      minShelf: MIN_SHELF,
      async init() { await this.load(); },
      async load() {
        try { this.groups = CH.groupInventory(await CH.api('GET', '/my/inventory')); } catch (e) { fail(e); } finally { this.loading = false; }
      },
      async searchMeds() {
        if (this.q.trim().length < 2) { this.meds = []; return; }
        try { this.meds = await CH.api('GET', '/medicines?q=' + encodeURIComponent(this.q.trim())); } catch (e) { fail(e); }
      },
      pick(m) { this.medicine = m; this.meds = []; this.q = ''; },
      async createListing() {
        const cents = CH.toCents(this.price);
        const moq = parseInt(this.moq, 10);
        if (!this.medicine) { app().toast(tr('inv.err_medicine'), 'err'); return; }
        if (!cents) { app().toast(tr('inv.err_price'), 'err'); return; }
        if (!(moq >= 1)) { app().toast(tr('inv.err_moq'), 'err'); return; }
        this.saving = true;
        try {
          await CH.api('POST', '/listings', { medicine_id: this.medicine.id, unit_price_cents: cents, min_order_qty: moq });
          app().toast(tr('inv.listing_created'));
          this.medicine = null; this.price = ''; this.moq = 1; this.creating = false;
          await this.load();
        } catch (e) { fail(e); } finally { this.saving = false; }
      },
      startBatch(id) { this.batch = { listing_id: id, batch_no: '', expiry: '', qty: '' }; },
      async addBatch() {
        const b = this.batch;
        const qty = parseInt(b.qty, 10);
        if (!b.batch_no.trim()) { app().toast(tr('inv.err_batch_no'), 'err'); return; }
        if (!/^\d{4}-\d{2}-\d{2}$/.test(b.expiry)) { app().toast(tr('inv.err_expiry'), 'err'); return; }
        if (!(qty >= 1)) { app().toast(tr('inv.err_qty'), 'err'); return; }
        this.saving = true;
        try {
          await CH.api('POST', '/listings/' + b.listing_id + '/batches', { batch_no: b.batch_no.trim(), expiry_date: b.expiry, qty: qty });
          app().toast(tr('inv.batch_added'));
          this.batch.listing_id = null;
          await this.load();
        } catch (e) { fail(e); } finally { this.saving = false; }
      },
      shelf(b) { return CH.shelfStatus(b.expiry_date, this.minShelf); },
      sellable(g) { const self = this; return g.batches.reduce(function (n, b) { return n + (self.shelf(b).state === 'ok' ? b.qty_on_hand : 0); }, 0); },
      onHand(g) { return g.batches.reduce(function (n, b) { return n + b.qty_on_hand; }, 0); },
      // every batch across my listings, the one expiring first on top (orders take batches in this order)
      get byExpiry() {
        const out = [];
        this.groups.forEach(function (g) { g.batches.forEach(function (b) { if (b.qty_on_hand > 0) out.push({ g: g, b: b }); }); });
        return out.sort(function (x, y) { return x.b.expiry_date < y.b.expiry_date ? -1 : (x.b.expiry_date > y.b.expiry_date ? 1 : 0); });
      },
      months(b) { return CH.monthsLeft(b.expiry_date, CH.env.today()); },
      monthsClass(b) { const m = this.months(b); return m <= 3 ? 'bad' : (m <= 6 ? 'warn' : 'ok'); },
      get batchListing() { const id = this.batch.listing_id; return this.groups.find(function (g) { return g.listing_id === id; }) || null; },
    };
  });

  // ---------- business home (pharmacy, clinic, wholesaler): what needs doing today ----------
  Alpine.data('bizHome', function () {
    return {
      loading: true, orders: [], groups: [], received: [], given: [],
      async init() { await this.load(); },
      async load() {
        const caps = app().caps;
        try {
          const r = await Promise.all([
            CH.api('GET', '/orders'),
            caps.can_sell ? CH.api('GET', '/my/inventory') : Promise.resolve([]),
            CH.api('GET', '/credit'),
          ]);
          this.orders = r[0]; this.groups = CH.groupInventory(r[1]); this.received = r[2].received; this.given = r[2].given;
          app().badges.orders = this.toConfirm.length;
        } catch (e) { fail(e); } finally { this.loading = false; }
      },
      get toConfirm() { return this.orders.filter(function (o) { return o.my_role === 'seller' && o.status === 'placed'; }); },
      get toSend() { return this.orders.filter(function (o) { return o.my_role === 'seller' && o.status === 'confirmed'; }); },
      get onTheWay() { return this.orders.filter(function (o) { return o.my_role === 'buyer' && o.status === 'shipped'; }); },
      shelf(b) { return CH.shelfStatus(b.expiry_date, MIN_SHELF); },
      sellable(g) { const self = this; return g.batches.reduce(function (n, b) { return n + (self.shelf(b).state === 'ok' ? b.qty_on_hand : 0); }, 0); },
      get outOfStock() { const self = this; return this.groups.filter(function (g) { return self.sellable(g) === 0; }); },
      get nearExpiry() {
        const self = this; const out = [];
        this.groups.forEach(function (g) { g.batches.forEach(function (b) { if (b.qty_on_hand > 0 && self.shelf(b).state === 'near') out.push({ g: g, b: b, days: self.shelf(b).days }); }); });
        return out;
      },
      get iOwe() { return this.received.reduce(function (n, c) { return n + c.owed_cents; }, 0); },
      get iOweLate() { return this.received.reduce(function (n, c) { return n + c.overdue_cents; }, 0); },
      get owedLate() { return this.given.reduce(function (n, c) { return n + c.overdue_cents; }, 0); },
      get lateBuyers() { return this.given.filter(function (c) { return c.overdue_cents > 0; }); },
      get nothingToDo() { return !this.toConfirm.length && !this.toSend.length && !this.outOfStock.length && !this.nearExpiry.length && !this.iOweLate && !this.lateBuyers.length; },
      greet() { const h = new Date().getHours(); return tr(h < 12 ? 'home.morning' : (h < 17 ? 'home.afternoon' : 'home.evening')); },
    };
  });

  // ---------- admin ----------
  const ADMIN_STATUSES = ['pending', 'verified', 'suspended'];
  async function allOrgs() {
    const r = await Promise.all(ADMIN_STATUSES.map(function (s) { return CH.api('GET', '/admin/orgs?status=' + s); }));
    return r[0].concat(r[1], r[2]);
  }
  async function setOrgStatus(row, st, reason) {
    const body = { status: st };
    if (st === 'suspended') body.reason = reason;
    await CH.api('POST', '/admin/orgs/' + row.id + '/status', body);
    app().toast(tr('admin.done_' + st, { name: row.name }));
    window.dispatchEvent(new CustomEvent('ch-admin'));
  }
  // asks for the moderation note; resolves to the trimmed reason or false
  function askReason(row, rejecting) {
    return ask(tr(rejecting ? 'admin.reject_q' : 'admin.confirm_suspend', { name: row.name }), {
      title: tr(rejecting ? 'admin.reject_t' : 'admin.suspend_t'), yes: tr(rejecting ? 'act.reject' : 'act.suspend'), danger: true,
      input: true, label: tr('admin.reason'), placeholder: tr('admin.reason_ph'),
    });
  }
  function setBadge(orgs) { app().badges.review = orgs.filter(function (o) { return o.status === 'pending'; }).length; }

  Alpine.data('adminHome', function () {
    return {
      orgs: [], trade: [], log: [], loading: true, stuck: null, credit: null, expiry: null,
      async init() { await this.load(); },
      async load() {
        try {
          const r = await Promise.all([allOrgs(), CH.api('GET', '/admin/trade-relationships'), CH.api('GET', '/admin/audit-log')]);
          this.orgs = r[0]; this.trade = r[1]; this.log = r[2].slice(0, 6); setBadge(this.orgs);
        } catch (e) { fail(e); } finally { this.loading = false; }
        const self = this;
        const opt = function (path) { return CH.api('GET', path).catch(function () { return null; }); }; // optional on older servers
        const r2 = await Promise.all([opt('/admin/orders?stuck=1&per_page=100'), opt('/admin/risks/credit?per_page=100'), opt('/admin/risks/expiry?per_page=100')]);
        self.stuck = r2[0]; self.credit = r2[1]; self.expiry = r2[2];
        if (self.stuck) app().badges.orders = self.stuck.data.length;
      },
      many(p) { return p ? (p.data.length + (p.next_page_url ? '+' : '')) : ''; },
      get overdueMore() { return !!(this.credit && this.credit.next_page_url); },
      get overdueTotal() { return this.credit ? this.credit.data.reduce(function (n, c) { return n + Number(c.overdue_cents || 0); }, 0) : 0; },
      count(st) { return this.orgs.filter(function (o) { return o.status === st; }).length; },
      countType(t) { return this.orgs.filter(function (o) { return o.status === 'verified' && o.org_type === t; }).length; },
      get pending() { return this.orgs.filter(function (o) { return o.status === 'pending'; }); },
      get enabledTrades() { return this.trade.filter(function (x) { return x.enabled; }).length; },
      types: ORG_TYPES,
      maxType() { const self = this; return Math.max.apply(null, ORG_TYPES.map(function (t) { return self.countType(t); }).concat([1])); },
      async verify(o) { try { await setOrgStatus(o, 'verified'); await this.load(); } catch (e) { fail(e); } },
      describe(a) { return describeAudit(a, this.orgs); },
    };
  });

  Alpine.data('adminReview', function () {
    return {
      rows: [], loading: true, busy: false,
      async init() { await this.load(); },
      async load() {
        try { this.rows = await CH.api('GET', '/admin/orgs?status=pending'); app().badges.review = this.rows.length; } catch (e) { fail(e); } finally { this.loading = false; }
      },
      async approve(o) { this.busy = true; try { await setOrgStatus(o, 'verified'); await this.load(); } catch (e) { fail(e); } finally { this.busy = false; } },
      // only a Super Admin may reject (the API lets Reviewers approve only)
      get canReject() { return app().adminScope === 'super'; },
      async reject(o) {
        const reason = await askReason(o, true); if (!reason) return;
        this.busy = true; try { await setOrgStatus(o, 'suspended', reason); await this.load(); } catch (e) { fail(e); } finally { this.busy = false; }
      },
    };
  });

  Alpine.data('adminOrgs', function () {
    return {
      rows: [], loading: true, q: '', type: 'all', status: 'all', open: null, busy: false, types: ORG_TYPES,
      async init() { await this.load(); },
      async load() {
        try { this.rows = await allOrgs(); setBadge(this.rows); } catch (e) { fail(e); } finally { this.loading = false; }
        if (this.open) { const id = this.open.id; this.open = this.rows.find(function (r) { return r.id === id; }) || null; }
      },
      get shown() {
        const q = this.q.trim().toLowerCase(); const self = this;
        return this.rows.filter(function (o) {
          return (self.type === 'all' || o.org_type === self.type) && (self.status === 'all' || o.status === self.status)
            && (!q || [o.name, o.license_no, o.city, o.district].join(' ').toLowerCase().indexOf(q) >= 0);
        }).sort(function (a, b) { return b.id - a.id; });
      },
      label(o) { return o.org_type === 'retailer' ? tr(o.business_kind === 'clinic' ? 'land.clinic' : 'land.pharmacy') : tr('type.' + o.org_type); },
      place(o) { return [o.district, o.city].filter(Boolean).join(', '); },
      async set(o, st) {
        let reason = null;
        if (st === 'suspended') { reason = await askReason(o, o.status === 'pending'); if (!reason) return; }
        this.busy = true;
        try { await setOrgStatus(o, st, reason); await this.load(); } catch (e) { fail(e); } finally { this.busy = false; }
      },
    };
  });

  // ---------- Super Admin: commission & fee management, revenue, live preview, change history ----------
  // Every amount shown here comes from the server (rules, preview, revenue). Changes are new dated versions with a reason.
  Alpine.data('adminFees', function () {
    const blank = function () { return { type: null, channel: 'b2c', category: 'prescription', seller: '', pct: '', enabled: true, fee: '', belowOn: false, below: '', first: false, when: 'now', at: '', reason: '' }; };
    return {
      data: null, rev: null, days: 30, log: [], sellers: [], err: '', busy: false, ed: blank(), edErr: '',
      act: { open: false, reason: '', word: '', err: '' },
      get active() { return !!(this.data && this.data.activation && this.data.activation.active); },
      async activate() {
        const a = this.act; a.err = '';
        if (!CH.reasonOk(a.reason)) { a.err = tr('fee.err_reason'); return; }
        if (a.word.trim() !== 'ACTIVATE') { a.err = tr('fee.err_word'); return; }
        if (!(await ask(tr('fee.q_activate'), { yes: tr('fee.activate'), danger: true }))) return;
        this.busy = true;
        try {
          await CH.api('POST', '/admin/fees/activation', { active: true, confirm: 'ACTIVATE', reason: a.reason.trim() });
          this.act = { open: false, reason: '', word: '', err: '' };
          app().toast(tr('fee.activated')); await Promise.all([this.load(), this.loadLog()]); this.preview();
        } catch (e) { a.err = Alpine.store('i').err(e.message); } finally { this.busy = false; }
      },
      async deactivate() {
        const reason = await ask(tr('fee.q_deactivate'), { input: true, label: tr('fee.reason'), yes: tr('fee.deactivate'), danger: true });
        if (!reason) return;
        try {
          await CH.api('POST', '/admin/fees/activation', { active: false, reason: reason });
          app().toast(tr('fee.deactivated')); await Promise.all([this.load(), this.loadLog()]); this.preview();
        } catch (e) { fail(e); }
      },
      pv: { channel: 'b2c', amount: '12.00', rx: false, seller: '' }, pvr: null, pvErr: '', pvTimer: null,
      channels: ['b2c', 'b2b_pharmacy', 'b2b_clinic', 'b2b_other'],
      async init() { await Promise.all([this.load(), this.loadRev(), this.loadLog(), this.loadSellers()]); this.preview(); },
      async load() { try { this.data = await CH.api('GET', '/admin/fees'); this.err = ''; } catch (e) { this.err = Alpine.store('i').err(e.message); } },
      async loadRev() { try { this.rev = await CH.api('GET', '/admin/revenue?days=' + this.days); } catch (e) { fail(e); } },
      async loadLog() { try { this.log = await CH.api('GET', '/admin/fees/audit-log'); } catch (e) { this.log = []; } },
      async loadSellers() {
        try {
          const rows = await CH.api('GET', '/admin/orgs?status=verified');
          this.sellers = rows.filter(function (o) { return o.org_type !== 'customer'; });
        } catch (e) { this.sellers = []; }
      },
      pct(b) { return b == null ? '—' : CH.bpsToPct(b) + '%'; },
      rule(scope, channel, category) {
        const list = (this.data && this.data.commission) || [];
        return list.filter(function (r) { return r.scope === scope && r.channel === channel && (category == null || r.category === category); })[0] || null;
      },
      get categoryRules() { return ((this.data && this.data.commission) || []).filter(function (r) { return r.scope === 'category'; }); },
      get sellerRules() { return ((this.data && this.data.commission) || []).filter(function (r) { return r.scope === 'seller'; }); },
      fee(ch) { return this.data && this.data.platform_fees ? this.data.platform_fees[ch] : null; },
      get scheduled() {
        const d = this.data && this.data.scheduled;
        if (!d) return [];
        return d.commission.map(function (r) { return Object.assign({ kind: 'commission' }, r); })
          .concat(d.platform_fees.map(function (r) { return Object.assign({ kind: 'app-fee' }, r); }));
      },
      open(type, r) {
        const e = blank(); e.type = type;
        if (type === 'default') { e.channel = r.channel; e.pct = CH.bpsToPct(r.bps); }
        if (type === 'appfee') {
          const f = this.fee(r) || {}; e.channel = r; e.enabled = !!f.enabled; e.fee = ((f.fixed_cents || 0) / 100).toFixed(2);
          e.belowOn = f.small_order_below_cents != null; e.below = e.belowOn ? (f.small_order_below_cents / 100).toFixed(2) : '3.00'; e.first = !!f.first_order_free;
        }
        this.ed = e; this.edErr = '';
      },
      when() {
        if (this.ed.when === 'now') return null;
        const t = new Date(this.ed.at);
        return isNaN(t.getTime()) || t.getTime() <= Date.now() ? false : t.toISOString();
      },
      async save() {
        const e = this.ed; this.edErr = '';
        const at = this.when();
        if (at === false) { this.edErr = tr('fee.err_when'); return; }
        if (!CH.reasonOk(e.reason)) { this.edErr = tr('fee.err_reason'); return; }
        let path, body, summary;
        if (e.type === 'appfee') {
          const fixed = CH.moneyToCents(e.fee);
          const below = e.belowOn ? CH.moneyToCents(e.below) : null;
          if (fixed === null || fixed > 1000) { this.edErr = tr('fee.err_fee'); return; }
          if (e.belowOn && (below === null || below < 1)) { this.edErr = tr('fee.err_below'); return; }
          path = '/admin/fees/app-fee';
          body = { channel: e.channel, enabled: e.enabled, fixed_cents: fixed, small_order_below_cents: below, first_order_free: e.first };
          summary = tr('fee.q_appfee', { who: tr('fee.ch_' + e.channel), fee: e.enabled ? Alpine.store('i').money(fixed) : tr('fee.off') });
        } else {
          const bps = CH.pctToBps(e.pct);
          if (bps === null) { this.edErr = tr('fee.err_pct'); return; }
          path = '/admin/fees/commission';
          body = { scope: e.type, bps: bps };
          if (e.type !== 'seller') body.channel = e.channel;
          if (e.type === 'category') body.category = e.category;
          if (e.type === 'seller') {
            if (!e.seller) { this.edErr = tr('fee.err_seller'); return; }
            body.seller_org_id = Number(e.seller);
          }
          summary = tr('fee.q_commission', { what: this.label(body), pct: CH.bpsToPct(bps) + '%' });
        }
        body.reason = e.reason.trim();
        if (at) body.effective_from = at;
        summary += ' ' + (at ? tr('fee.q_from', { at: new Date(at).toLocaleString() }) : tr('fee.q_now'));
        if (!(await ask(summary, { yes: tr('common.save') }))) return;
        this.busy = true;
        try {
          if (path === '/admin/fees/app-fee') await CH.api('POST', '/admin/fees/app-fee', body);
          else await CH.api('POST', '/admin/fees/commission', body);
          app().toast(tr(at ? 'fee.scheduled_ok' : 'fee.saved'));
          this.ed = blank();
          await Promise.all([this.load(), this.loadLog()]); this.preview();
        } catch (er) { this.edErr = Alpine.store('i').err(er.message); } finally { this.busy = false; }
      },
      label(r) {
        if (r.scope === 'seller') {
          const s = this.sellers.filter(function (o) { return o.id === Number(r.seller_org_id); })[0];
          return tr('fee.for_seller', { name: (s && s.name) || r.seller_name || ('#' + r.seller_org_id) });
        }
        const base = tr('fee.ch_' + r.channel);
        return r.scope === 'category' ? base + ' · ' + tr('fee.cat_' + r.category) : base;
      },
      async remove(r) {
        const reason = await ask(tr('fee.q_remove', { what: this.label(r) }), { input: true, label: tr('fee.reason'), yes: tr('fee.remove'), danger: true });
        if (!reason) return; // cancelled (the dialog itself checks the reason)
        const body = { scope: r.scope, bps: null, reason: String(reason).trim() };
        if (r.scope === 'seller') body.seller_org_id = Number(r.seller_org_id); else { body.channel = r.channel; body.category = r.category; }
        try { await CH.api('POST', '/admin/fees/commission', body); app().toast(tr('fee.saved')); await Promise.all([this.load(), this.loadLog()]); this.preview(); } catch (e) { fail(e); }
      },
      async cancel(r) {
        if (!(await ask(tr('fee.q_cancel'), { danger: true, yes: tr('fee.cancel') }))) return;
        try {
          if (r.kind === 'commission') await CH.api('DELETE', '/admin/fees/commission/' + r.id);
          else await CH.api('DELETE', '/admin/fees/app-fee/' + r.id);
          app().toast(tr('fee.cancelled')); await Promise.all([this.load(), this.loadLog()]);
        } catch (e) { fail(e); }
      },
      preview() {
        clearTimeout(this.pvTimer);
        const self = this;
        this.pvTimer = setTimeout(async function () {
          const cents = CH.moneyToCents(self.pv.amount);
          self.pvErr = '';
          if (!cents) { self.pvr = null; self.pvErr = tr('fee.err_amount'); return; }
          try {
            self.pvr = await CH.api('POST', '/admin/fees/preview', { channel: self.pv.channel, subtotal_cents: cents, prescription: self.pv.rx,
              seller_org_id: self.pv.seller ? Number(self.pv.seller) : null });
          } catch (e) { self.pvr = null; self.pvErr = Alpine.store('i').err(e.message); }
        }, 250);
      },
      logText(a) {
        const d = a.details || {};
        if (a.action === 'fees.commission') return this.label({ scope: d.scope, channel: d.channel, category: d.category, seller_org_id: d.seller_org_id }) + ': ' + this.pct(d.old_bps) + ' → ' + (d.new_bps === null ? tr('fee.removed') : this.pct(d.new_bps));
        if (a.action === 'fees.app_fee') {
          const v = function (x) { return !x ? '—' : (x.enabled ? Alpine.store('i').money(x.fixed_cents) : tr('fee.off')); };
          return tr('fee.ch_' + d.channel) + ' · ' + tr('fee.app_fee') + ': ' + v(d.old) + ' → ' + v(d.new);
        }
        if (a.action === 'fees.activation') return d.new ? tr('fee.log_on') : tr('fee.log_off');
        return tr('fee.cancelled');
      },
    };
  });

  // ---------- assistant: a chat helper for customers and pharmacies/clinics (no external AI) ----------
  // It reads the user's message (CH.assistIntent), answers from the user's own data through the normal API,
  // and offers buttons that use the existing screens. Nothing is stored or sent anywhere else.
  Alpine.data('assistant', function () {
    let seq = 0;
    return {
      open: false, msgs: [], input: '', busy: false,
      get business() { return !!(app().org && app().org.org_type !== 'customer'); },
      get chips() {
        const c = this.business
          ? ['incoming', 'stock', 'find', 'credit', 'order', 'contact']
          : ['find', 'order', 'pay', 'delivery', 'contact'];
        if (app().rx === 'customer' || app().rx === 'pharmacist') c.splice(2, 0, 'rx');
        return c;
      },
      toggle() {
        this.open = !this.open;
        if (this.open && !this.msgs.length) this.bot(tr('bot.hello', { name: (app().me && app().me.user.name) || '' }), { chips: true });
        if (this.open) this.$nextTick(() => { const el = this.$refs.input; if (el) el.focus(); });
      },
      bot(text, extra) { this.msgs.push(Object.assign({ id: ++seq, from: 'bot', text: text, items: [], actions: [] }, extra || {})); this.scroll(); },
      scroll() { this.$nextTick(() => { const el = this.$refs.log; if (el) el.scrollTop = el.scrollHeight; }); },
      chip(k) { this.ask(tr('bot.chip_' + k), k); },
      send() { const t = this.input.trim(); if (!t || this.busy) return; this.input = ''; this.ask(t); },
      async ask(text, forced) {
        this.msgs.push({ id: ++seq, from: 'me', text: text.slice(0, 300) }); this.scroll();
        const it = forced ? { intent: forced, term: '', orderId: null } : CH.assistIntent(text);
        this.busy = true;
        try { await this.answer(it); }
        catch (e) { this.bot(Alpine.store('i').err(e && e.message)); }
        finally { this.busy = false; }
      },
      async answer(it) {
        const k = it.intent;
        if (k === 'help') return this.bot(tr('bot.menu'), { chips: true });
        if (k === 'find') return this.find(it.term);
        if (k === 'order') return this.order(it.orderId);
        if (k === 'incoming') return this.incoming();
        if (k === 'stock') return this.stock();
        if (k === 'credit') return this.credit();
        if (k === 'rx') return this.rx();
        if (k === 'contact') {
          return this.bot(tr('bot.faq_contact', { email: CH.SUPPORT_EMAIL }), { actions: [{ kind: 'mail', label: tr('bot.email_us'), to: CH.SUPPORT_EMAIL }] });
        }
        if (k === 'pay' || k === 'delivery' || k === 'security') {
          return this.bot(tr('bot.faq_' + k + (this.business && (k === 'pay' || k === 'delivery') ? '_biz' : '')));
        }
        return this.bot(tr('bot.unknown'), { chips: true });
      },
      async find(term) {
        if (!term) return this.bot(tr('bot.which_med'));
        const rows = await CH.api('GET', '/listings?q=' + encodeURIComponent(term));
        if (!rows.length) return this.bot(tr('bot.no_med', { q: term }), { actions: [{ kind: 'search', label: tr('bot.see_all'), term: term }] });
        const top = rows.slice().sort(function (a, b) { return a.unit_price_cents - b.unit_price_cents; }).slice(0, 3);
        const items = top.map(function (l) {
          return { title: l.name + (l.strength ? ' ' + l.strength : ''), sub: l.seller_name + (l.seller_district ? ' · ' + l.seller_district : ''),
            right: Alpine.store('i').money(l.unit_price_cents), note: l.requires_prescription ? tr('store.rx') : (l.min_order_qty > 1 ? tr('bot.moq', { n: l.min_order_qty }) : '') };
        });
        this.bot(tr('bot.found', { n: rows.length, q: term }), { items: items, actions: [{ kind: 'search', label: tr('bot.open_shop'), term: term }] });
      },
      async order(id) {
        const rows = await CH.api('GET', '/orders');
        let row = null;
        if (id) row = rows.filter(function (r) { return r.id === id; })[0] || null;
        else row = rows.filter(function (r) { return r.my_role === 'buyer'; })[0] || rows[0] || null;
        if (id && !row) return this.bot(tr('bot.no_order', { id: id }));
        if (!row) return this.bot(tr('bot.no_orders'), { actions: [{ kind: 'goto', label: tr('bot.chip_find'), tab: this.business ? 'buy' : 'shop' }] });
        const o = await CH.api('GET', '/orders/' + row.id);
        const other = row.my_role === 'buyer' ? o.seller_name : o.buyer_name;
        const acts = [{ kind: 'goto', label: tr('bot.open_orders'), tab: 'orders' }];
        if (o.driver_name && o.driver_phone && o.status !== 'delivered' && o.status !== 'cancelled') acts.unshift({ kind: 'tel', label: tr('bot.call_driver', { name: o.driver_name }), tel: o.driver_phone });
        if (row.my_role === 'buyer' && (o.status === 'delivered' || o.status === 'cancelled')) acts.push({ kind: 'reorder', label: tr('orders.reorder'), id: o.id });
        this.bot(tr('bot.order_' + (row.my_role === 'buyer' ? 'buy' : 'sell'), { id: o.id, status: tr('status.' + o.status), other: other || '', total: Alpine.store('i').money(row.my_role === 'buyer' && o.fees ? o.fees.buyer_total_cents : o.total_cents) })
          + (o.driver_name && o.status === 'shipped' ? ' ' + tr('bot.on_way', { name: o.driver_name }) : ''), { actions: acts });
      },
      async incoming() {
        if (!this.business) return this.bot(tr('bot.biz_only'));
        const rows = (await CH.api('GET', '/orders')).filter(function (r) { return r.my_role === 'seller' && r.status === 'placed'; });
        if (!rows.length) return this.bot(tr('bot.no_incoming'));
        this.bot(tr('bot.incoming', { n: rows.length }), {
          items: rows.slice(0, 5).map(function (r) { return { title: '#' + r.id + ' · ' + r.buyer_name, sub: r.created_at, right: Alpine.store('i').money(r.total_cents), note: tr('pay.' + r.payment_method) }; }),
          actions: [{ kind: 'goto', label: tr('bot.open_orders'), tab: 'orders' }],
        });
      },
      async stock() {
        if (!this.business) return this.bot(tr('bot.biz_only'));
        const a = CH.stockAlerts(CH.groupInventory(await CH.api('GET', '/my/inventory')), 90, 10);
        if (!a.expiring.length && !a.low.length) return this.bot(tr('bot.stock_ok'));
        const items = a.expiring.slice(0, 4).map(function (x) {
          return { title: x.name + (x.strength ? ' ' + x.strength : ''), sub: tr('inv.batch') + ' ' + x.batch_no + ' · ' + x.qty, right: x.days < 0 ? tr('shelf.expired') : tr('bot.days_left', { n: x.days }), bad: true };
        }).concat(a.low.slice(0, 4).map(function (x) {
          return { title: x.name + (x.strength ? ' ' + x.strength : ''), sub: tr('bot.low_stock'), right: String(x.qty) };
        }));
        this.bot(tr('bot.stock', { e: a.expiring.length, l: a.low.length }), { items: items, actions: [{ kind: 'goto', label: tr('bot.open_stock'), tab: 'sell' }] });
      },
      async credit() {
        if (!this.business) return this.bot(tr('bot.credit_customer'));
        const c = await CH.api('GET', '/credit');
        const owe = (c.received || []).filter(function (r) { return r.owed_cents > 0 || r.active; });
        const sum = function (rows, f) { return rows.reduce(function (t, r) { return t + (Number(r[f]) || 0); }, 0); };
        if (!owe.length && !(c.given || []).length) return this.bot(tr('bot.no_credit'));
        const items = owe.slice(0, 4).map(function (r) {
          return { title: r.other_name, sub: tr('bot.can_use', { amount: Alpine.store('i').money(r.available_cents) }), right: Alpine.store('i').money(r.owed_cents), bad: r.overdue_cents > 0, note: r.overdue_cents > 0 ? tr('credit.overdue') : '' };
        });
        this.bot(tr('bot.credit', { owe: Alpine.store('i').money(sum(owe, 'owed_cents')), late: Alpine.store('i').money(sum(owe, 'overdue_cents')), owed: Alpine.store('i').money(sum(c.given || [], 'owed_cents')) }),
          { items: items, actions: [{ kind: 'goto', label: tr('bot.open_credit'), tab: 'credit' }] });
      },
      async rx() {
        const mode = app().rx;
        if (mode === 'customer') {
          const rows = app().rxRows;
          if (!rows.length) return this.bot(tr('bot.rx_none'));
          return this.bot(tr('bot.rx_mine', { n: rows.length }), {
            items: rows.slice(0, 5).map(function (r) { return { title: r.medicine_name + (r.strength ? ' ' + r.strength : ''), sub: r.seller_name, right: tr('rx.st_' + r.status), bad: r.status === 'rejected' }; }),
            actions: [{ kind: 'goto', label: tr('bot.open_orders'), tab: 'orders' }],
          });
        }
        if (mode === 'pharmacist') {
          const n = app().rxRows.filter(function (r) { return r.status === 'pending'; }).length;
          return this.bot(tr('bot.rx_queue', { n: n }), { actions: [{ kind: 'goto', label: tr('tab.rx'), tab: 'rx' }] });
        }
        return this.bot(tr('bot.rx_off'));
      },
      act(a) {
        if (a.kind === 'goto') window.dispatchEvent(new CustomEvent('ch-goto', { detail: a.tab }));
        else if (a.kind === 'search') window.dispatchEvent(new CustomEvent('ch-search', { detail: a.term }));
        else if (a.kind === 'reorder') window.dispatchEvent(new CustomEvent('ch-reorder', { detail: a.id }));
        else if (a.kind === 'tel') { location.href = 'tel:' + String(a.tel).replace(/[ -]/g, ''); return; }
        else if (a.kind === 'mail') { location.href = 'mailto:' + a.to + '?subject=' + encodeURIComponent('CaafiHub'); return; }
        if (window.matchMedia && window.matchMedia('(max-width: 640px)').matches) this.open = false; // phones: show the screen
      },
    };
  });

  // ---------- pharmacist: prescriptions sent to this pharmacy / clinic ----------
  Alpine.data('rxQueue', function () {
    return {
      filter: 'pending', open: null, decision: '', reason: '', busy: false, err: '',
      get rows() {
        const f = this.filter;
        return app().rxRows.filter(function (r) { return f === 'all' || r.status === f; });
      },
      get pendingCount() { return app().rxRows.filter(function (r) { return r.status === 'pending'; }).length; },
      init() { app().badges.rx = this.pendingCount; },
      async reload() { await refreshRx(); app().badges.rx = this.pendingCount; },
      start(r) { this.open = r; this.decision = ''; this.reason = ''; this.err = ''; },
      async doc(r) { try { await openFile('/prescriptions/' + r.id + '/document', 'prescription-' + r.id); } catch (e) { fail(e); } },
      async review() {
        const r = this.open; if (!r) return;
        const reason = this.reason.trim();
        this.err = '';
        if (this.decision !== 'approved' && this.decision !== 'rejected') { this.err = tr('rx.err_decision'); return; }
        if (reason.length < 3) { this.err = tr('rx.err_reason'); return; }
        this.busy = true;
        try {
          await CH.api('POST', '/prescriptions/' + r.id + '/review', { decision: this.decision, reason: reason });
          app().toast(tr(this.decision === 'approved' ? 'rx.approved_t' : 'rx.rejected_t'));
          this.open = null;
          await this.reload();
        } catch (e) { this.err = Alpine.store('i').err(e.message); } finally { this.busy = false; }
      },
    };
  });

  // ---------- Super Admin: who may review prescriptions at a pharmacy / clinic ----------
  Alpine.data('adminPharmacists', function () {
    return {
      org: null, data: null, err: '', busy: false, form: { uid: null, license: '', until: '' },
      get today() { return CH.env.today(); },
      async show(o) {
        this.org = o; this.data = null; this.err = ''; this.form = { uid: null, license: '', until: '' };
        try { this.data = await CH.api('GET', '/admin/orgs/' + o.id + '/staff'); } catch (e) { this.err = Alpine.store('i').err(e.message); }
      },
      start(u) { this.form = { uid: u.id, license: u.license_reference || '', until: '' }; this.err = ''; },
      async grant() {
        const lic = this.form.license.trim();
        this.err = '';
        if (lic.length < 2 || lic.length > 160) { this.err = tr('rx.err_license'); return; }
        if (!/^\d{4}-\d{2}-\d{2}$/.test(this.form.until) || this.form.until < CH.env.today()) { this.err = tr('rx.err_until'); return; }
        this.busy = true;
        try {
          await CH.api('POST', '/admin/pharmacists/' + this.form.uid + '/authorize', { license_reference: lic, valid_until: this.form.until });
          app().toast(tr('rx.granted'));
          await this.show(this.org);
        } catch (e) { this.err = Alpine.store('i').err(e.message); } finally { this.busy = false; }
      },
      async revoke(u) {
        if (!(await ask(tr('rx.revoke_q', { name: u.name }), { danger: true, yes: tr('rx.revoke') }))) return;
        this.busy = true;
        try { await CH.api('DELETE', '/admin/pharmacists/' + u.id + '/authorize'); app().toast(tr('rx.revoked')); await this.show(this.org); }
        catch (e) { this.err = Alpine.store('i').err(e.message); } finally { this.busy = false; }
      },
    };
  });

  Alpine.data('adminTrade', function () {
    return {
      rows: [], loading: true, types: ORG_TYPES,
      async init() { await this.load(); },
      async load() {
        try { this.rows = await CH.api('GET', '/admin/trade-relationships'); } catch (e) { fail(e); } finally { this.loading = false; }
      },
      on(s, b) { return !!this.rows.find(function (r) { return r.seller_type === s && r.buyer_type === b && r.enabled; }); },
      async toggle(s, b, ev) {
        const next = !this.on(s, b);
        const msg = tr(next ? 'admin.confirm_enable' : 'admin.confirm_disable', { s: tr('type.' + s), b: tr('type.' + b) });
        if (!(await ask(msg, { title: tr('admin.trade_title'), yes: next ? tr('admin.allow') : tr('admin.turn_off'), danger: !next }))) {
          if (ev) ev.target.checked = !next; // cancelled: put the switch back
          return;
        }
        try {
          await CH.api('POST', '/admin/trade-relationships', { seller_type: s, buyer_type: b, enabled: next });
          app().toast(tr('admin.updated'));
        } catch (e) { fail(e); }
        await this.load();
      },
    };
  });

  Alpine.data('adminMeds', function () {
    return {
      q: '', rows: [], loading: true, saving: false, adding: false,
      f: { name: '', generic_name: '', strength: '', form: '', requires_prescription: false },
      async init() { await this.load(); },
      async load() {
        this.loading = true;
        try { this.rows = await CH.api('GET', '/medicines?q=' + encodeURIComponent(this.q.trim())); } catch (e) { fail(e); } finally { this.loading = false; }
      },
      async create() {
        if (!this.f.name.trim()) { app().toast(tr('admin.err_name'), 'err'); return; }
        const body = { name: this.f.name.trim(), requires_prescription: this.f.requires_prescription };
        const self = this;
        ['generic_name', 'strength', 'form'].forEach(function (k) { if (self.f[k].trim()) body[k] = self.f[k].trim(); });
        this.saving = true;
        try {
          await CH.api('POST', '/medicines', body);
          app().toast(tr('admin.med_added'));
          this.f = { name: '', generic_name: '', strength: '', form: '', requires_prescription: false };
          this.adding = false;
          await this.load();
        } catch (e) { fail(e); } finally { this.saving = false; }
      },
    };
  });

  // paginated admin lists (/admin/orders, /admin/risks/*): Laravel simple pagination { data, next_page_url }
  function pager(path) {
    return {
      rows: [], page: 1, more: false, loading: true, missing: false, seq: 0,
      query() { return ''; },
      // reset=true: first page for the current filters; false: the next page. Only the newest request may write.
      async load(reset) {
        const append = reset === false;
        const page = append ? this.page + 1 : 1;
        const my = ++this.seq;
        this.loading = true;
        try {
          const q = this.query();
          const r = await CH.api('GET', path + '?page=' + page + '&per_page=50' + (q ? '&' + q : ''));
          if (my !== this.seq) return; // a newer filter or page was asked for meanwhile
          this.rows = append ? this.rows.concat(r.data) : r.data;
          this.page = page; this.more = !!r.next_page_url; this.missing = false;
        } catch (e) {
          if (my !== this.seq) return;
          if (e && e.status === 404) this.missing = true; else fail(e); // 404: the server does not have this view yet
        } finally { if (my === this.seq) this.loading = false; }
      },
      async next() { if (!this.loading) await this.load(false); },
    };
  }

  Alpine.data('adminOrders', function () {
    return Object.assign(pager('/admin/orders'), {
      status: '', stuckOnly: false,
      get full() { return app().adminScope === 'super'; }, // Support gets operational fields only
      get today() { return CH.env.today(); },
      query() { const q = []; if (this.status) q.push('status=' + this.status); if (this.stuckOnly) q.push('stuck=1'); return q.join('&'); },
      setStatus(s) { this.status = s; this.stuckOnly = false; this.load(); },
      setStuck() { this.stuckOnly = !this.stuckOnly; this.status = ''; this.load(); },
      party(name, type) { return name || tr('type.' + type); }, // customer names are never sent
      init() { this.load(); },

      // ---- money held by CaafiHub (Super Admin; mobile-money orders) ----
      money: null, rec: null, moneyRef: '', moneyBusy: false, moneyErr: '',
      plan() { return CH.moneyPlan(this.rec, this.money); }, // a method: Object.assign would freeze a getter
      async openMoney(o) {
        this.money = o; this.rec = null; this.moneyRef = ''; this.moneyErr = '';
        try { this.rec = await CH.api('GET', '/admin/finance/orders/' + o.id + '/reconciliation'); }
        catch (e) { this.moneyErr = Alpine.store('i').err(e.message); }
      },
      async record(a) {
        const ref = this.moneyRef.trim();
        this.moneyErr = '';
        if (!CH.refOk(ref)) { this.moneyErr = tr('fin.err_ref'); return; }
        const q = tr('fin.confirm_' + a.kind, { amount: Alpine.store('i').money(a.amount), ref: ref, id: this.money.id });
        if (!(await ask(q, { yes: tr('fin.do_' + a.kind), danger: a.kind === 'refund' }))) return;
        this.moneyBusy = true;
        try {
          const currency = (this.rec && this.rec.currency) || CURRENCY;
          const r = await CH.api('POST', '/admin/finance/orders/' + this.money.id + '/' + a.kind, { external_reference: ref, amount_cents: a.amount, currency: currency });
          app().toast(tr(r && r.replayed ? 'fin.replayed' : 'fin.saved'));
          this.moneyRef = '';
          await this.openMoney(this.money);
        } catch (e) { this.moneyErr = Alpine.store('i').err(e.message); } finally { this.moneyBusy = false; }
      },
    });
  });

  Alpine.data('adminRisk', function () {
    const credit = pager('/admin/risks/credit'); const expiry = pager('/admin/risks/expiry');
    expiry.days = 30; expiry.query = function () { return 'days=' + this.days; };
    return {
      credit: credit, expiry: expiry,
      init() { this.credit.load(); this.expiry.load(); },
      setDays(n) { this.expiry.days = n; this.expiry.load(); },
      daysLeft(b) { return CH.shelfStatus(b.expiry_date, 0).days; },
    };
  });

  // activity log: turn audit rows into a plain sentence
  function describeAudit(a, orgs) {
    const d = a.details || {};
    if (a.action === 'org.status') {
      const o = (orgs || []).find(function (x) { return String(x.id) === String(a.target_id); });
      const name = o ? o.name : '#' + a.target_id;
      const key = d.to === 'verified' ? (d.from === 'suspended' ? 'log.reinstated' : 'log.approved')
        : (d.to === 'suspended' ? (d.from === 'pending' ? 'log.rejected' : 'log.suspended') : 'log.set_pending');
      return { what: tr(key), detail: name + (d.reason ? ' — ' + d.reason : '') };
    }
    if (a.action === 'trade.set') {
      const p = String(a.target_id).split('>');
      return { what: tr(d.to ? 'log.trade_on' : 'log.trade_off'), detail: tr('type.' + p[0]) + ' → ' + tr('type.' + p[1]) };
    }
    if (a.action === 'medicine.create') {
      return { what: tr('log.medicine'), detail: [d.name, d.strength, d.form].filter(Boolean).join(' ') || '#' + a.target_id };
    }
    return { what: a.action, detail: a.target_type + ' ' + a.target_id };
  }

  Alpine.data('adminLog', function () {
    return {
      rows: [], orgs: [], loading: true,
      async init() { await this.load(); },
      async load() {
        try { const r = await Promise.all([CH.api('GET', '/admin/audit-log'), allOrgs()]); this.rows = r[0]; this.orgs = r[1]; } catch (e) { fail(e); } finally { this.loading = false; }
      },
      describe(a) { return describeAudit(a, this.orgs); },
      when(a) { return CH.shortTime(a.created_at); },
    };
  });
});
