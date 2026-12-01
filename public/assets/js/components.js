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
    toasts: [],
    get org() { return this.me ? this.me.org : null; },
    get caps() { return (this.me && this.me.capabilities) || { can_sell: false, can_buy: false }; },
    get isAdmin() { return !!(this.me && this.me.user.role === 'admin'); },
    get verified() { return this.isAdmin || !!(this.org && this.org.status === 'verified'); },
    toast: function (msg, type) {
      const id = Date.now() + Math.random();
      this.toasts.push({ id: id, msg: msg, type: type || 'ok' });
      const self = this;
      setTimeout(function () { self.toasts = self.toasts.filter(function (x) { return x.id !== id; }); }, 4500);
    },
  });

  // ---------- public pages ----------
  Alpine.data('loginForm', function () {
    return {
      email: '', password: '', show: false, loading: false, error: '',
      async init() {
        if (!CH.Auth.token()) return;
        try { location.replace(CH.homeFor(await CH.api('GET', '/me'))); } catch (e) { CH.Auth.clear(); }
      },
      async submit() {
        this.error = '';
        if (!CH.isEmail(this.email) || !this.password) { this.error = tr('login.fill'); return; }
        this.loading = true;
        try {
          const me = await CH.login(this.email.trim(), this.password);
          location.href = CH.homeFor(me);
        } catch (e) { this.error = Alpine.store('i').err(e.message); } finally { this.loading = false; }
      },
    };
  });

  Alpine.data('registerWizard', function () {
    return {
      step: 1, loading: false, error: '', show: false, types: [],
      form: { org_type: '', business_kind: '', org_name: '', license_no: '', name: '', email: '', password: '', password2: '' },
      async init() {
        try { this.types = (await CH.api('GET', '/meta/org-types')).org_types; } catch (e) { this.types = ['customer', 'retailer', 'wholesaler']; }
        const pre = new URLSearchParams(location.search).get('type'); // landing page deep-links
        const map = { customer: ['customer', ''], pharmacy: ['retailer', 'pharmacy'], clinic: ['retailer', 'clinic'], wholesaler: ['wholesaler', ''], distributor: ['distributor', ''] };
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
            out.push({ id: ty, org_type: ty, kind: '', icon: ty === 'customer' ? 'user' : (ty === 'wholesaler' ? 'box' : (ty === 'distributor' ? 'truck' : 'store')) });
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
          ? { org_type: f.org_type, org_name: f.org_name.trim(), license_no: f.license_no.trim(), name: f.name.trim(), email: f.email.trim(), password: f.password }
          : { org_type: 'customer', org_name: f.name.trim(), name: f.name.trim(), email: f.email.trim(), password: f.password }; // a customer is a one-person organization
        if (f.org_type === 'retailer') body.business_kind = f.business_kind || 'pharmacy';
        this.loading = true;
        try {
          await CH.api('POST', '/auth/register', body);
          const me = await CH.login(f.email.trim(), f.password);
          location.href = CH.homeFor(me);
        } catch (e) { this.error = Alpine.store('i').err(e.message); } finally { this.loading = false; }
      },
    };
  });

  // ---------- customer storefront header: search box + cart badge (cart state is owned by shop()) ----------
  Alpine.data('storeHead', function () {
    return {
      q: '', count: 0,
      init() {
        const self = this;
        window.addEventListener('ch-cart', function (e) { self.count = e.detail.count; });
      },
      submit() {
        window.dispatchEvent(new CustomEvent('ch-goto', { detail: 'shop' }));
        window.dispatchEvent(new CustomEvent('ch-search', { detail: this.q.trim() }));
      },
      openCart() { window.dispatchEvent(new CustomEvent('ch-cart-open')); },
    };
  });

  // ---------- dashboard shell ----------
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
          if (tabs.indexOf(this.tab) < 0) this.tab = tabs[0];
          this.ready = true;
        } catch (e) { if (e.status !== 401) this.loadError = Alpine.store('i').err(e.message); }
      },
      go(t) { this.tab = t; try { history.replaceState(null, '', '#' + t); } catch (e) { /* ignore */ } },
      async refreshMe() { try { app().me = await CH.api('GET', '/me'); } catch (e) { fail(e); } },
      logout() { CH.Auth.clear(); location.href = '/login'; },
    };
  });

  // ---------- buying: search + cart + checkout ----------
  Alpine.data('shop', function () {
    const cart = CH.createCart(CH.env.cartStorage);
    return {
      q: '', loading: true, results: [], cartOpen: false, pay: 'cod', placing: false,
      lines: [], total: 0, count: 0, seller: '', problems: [],
      quickTerms: ['Paracetamol', 'Ibuprofen', 'Vitamin C', 'Amoxicillin', 'ORS', 'Zinc'], // shortcuts into the search box, not a catalogue
      init() { this.sync(); this.search(); },
      price(c) { return CH.moneyParts(c, CURRENCY); },
      formIcon(l) { // product tile icon from the medicine form
        const f = String(l.form || '').toLowerCase();
        if (/syrup|suspension|liquid|solution|drop/.test(f)) return 'bottle';
        if (/inject|ampoule|vial/.test(f)) return 'syringe';
        if (/cream|ointment|gel|lotion/.test(f)) return 'tube';
        return 'pill';
      },
      get buyerType() { return app().org ? app().org.org_type : ''; },
      rxLocked(l) { return this.buyerType === 'customer' && !!l.requires_prescription; },
      async search() {
        this.loading = true;
        try { this.results = await CH.api('GET', '/listings?q=' + encodeURIComponent(this.q.trim())); } catch (e) { fail(e); } finally { this.loading = false; }
      },
      sync() {
        this.lines = cart.lines().slice();
        this.total = cart.total();
        this.count = cart.count();
        this.seller = cart.state().seller_name || '';
        this.problems = cart.issues(this.buyerType);
        window.dispatchEvent(new CustomEvent('ch-cart', { detail: { count: this.count, total: this.total } }));
      },
      add(l) {
        let r = cart.add(l);
        if (!r.ok && r.error === 'one_seller') {
          if (!confirm(tr('cart.switch_seller', { seller: cart.state().seller_name }))) return;
          cart.clear();
          r = cart.add(l);
        }
        if (!r.ok) { app().toast(tr('cart.err_' + r.error), 'err'); return; }
        this.sync();
        app().toast(tr('cart.added', { name: l.name }));
      },
      setQty(id, v) { cart.setQty(id, v); this.sync(); },
      step(id, d, cur) { cart.setQty(id, cur + d); this.sync(); },
      remove(id) { cart.remove(id); this.sync(); if (!this.count) this.cartOpen = false; },
      problemText(p) { return tr('cart.issue_' + p.code, { name: p.name, min: p.min }); },
      async checkout() {
        if (this.placing || !this.lines.length || this.problems.length) return;
        this.placing = true;
        try {
          const order = await CH.api('POST', '/orders', cart.payload(this.pay));
          cart.clear(); this.sync(); this.cartOpen = false;
          app().toast(tr('cart.placed', { id: order.id }));
          window.dispatchEvent(new CustomEvent('ch-orders'));
          window.dispatchEvent(new CustomEvent('ch-goto', { detail: 'orders' }));
          this.search(); // availability changed
        } catch (e) { fail(e); this.search(); } finally { this.placing = false; }
      },
    };
  });

  // ---------- orders (buyer and seller side) ----------
  Alpine.data('orders', function () {
    return {
      rows: [], loading: true, filter: 'all', status: '', detail: null, busy: false,
      async init() { await this.load(); },
      async load() {
        try { this.rows = await CH.api('GET', '/orders'); } catch (e) { fail(e); } finally { this.loading = false; }
      },
      get both() { return app().caps.can_sell && app().caps.can_buy; },
      get shown() {
        const self = this;
        return this.rows.filter(function (r) {
          const roleOk = self.filter === 'all' || (self.filter === 'buy' && r.my_role === 'buyer') || (self.filter === 'sell' && r.my_role === 'seller');
          return roleOk && (!self.status || r.status === self.status);
        });
      },
      get needsAction() { const self = this; return this.rows.filter(function (r) { return self.actions(r.status, r.my_role).length > 0; }).length; },
      get counts() {
        const c = { open: 0, delivered: 0 };
        this.rows.forEach(function (r) { if (r.status === 'delivered') c.delivered++; else if (r.status !== 'cancelled') c.open++; });
        return c;
      },
      actions(status, role) { return CH.actionsFor(status, role); },
      async open(id) {
        try {
          const o = await CH.api('GET', '/orders/' + id);
          o.role = CH.roleIn(o, app().org.id);
          this.detail = o;
        } catch (e) { fail(e); }
      },
      async act(id, to) {
        if (to === 'cancelled' && !confirm(tr('orders.confirm_cancel'))) return;
        this.busy = true;
        try {
          await CH.api('POST', '/orders/' + id + '/status', { status: to });
          app().toast(tr('orders.updated'));
          await this.load();
          if (this.detail && this.detail.id === id) await this.open(id);
          window.dispatchEvent(new CustomEvent('ch-stock')); // a cancel restocks batches
        } catch (e) { fail(e); } finally { this.busy = false; }
      },
      steps: ['placed', 'confirmed', 'shipped', 'delivered'],
      stepIndex(s) { return this.steps.indexOf(s); },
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
      get totals() {
        const self = this;
        const t = { onHand: 0, sellable: 0, near: 0, expired: 0 };
        this.groups.forEach(function (g) {
          t.onHand += self.onHand(g); t.sellable += self.sellable(g);
          g.batches.forEach(function (b) { const st = self.shelf(b).state; if (st === 'near') t.near++; else if (st === 'expired') t.expired++; });
        });
        return t;
      },
    };
  });

  // ---------- admin ----------
  Alpine.data('adminHome', function () {
    return {
      counts: { pending: 0, verified: 0, suspended: 0 }, pending: [], trade: [], loading: true,
      async init() { await this.load(); },
      async load() {
        try {
          const r = await Promise.all([
            CH.api('GET', '/admin/orgs?status=pending'), CH.api('GET', '/admin/orgs?status=verified'),
            CH.api('GET', '/admin/orgs?status=suspended'), CH.api('GET', '/admin/trade-relationships'),
          ]);
          this.counts = { pending: r[0].length, verified: r[1].length, suspended: r[2].length };
          this.pending = r[0].slice(0, 5);
          this.trade = r[3];
        } catch (e) { fail(e); } finally { this.loading = false; }
      },
      get enabledTrades() { return this.trade.filter(function (x) { return x.enabled; }).length; },
      async verify(id) {
        try { await CH.api('POST', '/admin/orgs/' + id + '/status', { status: 'verified' }); app().toast(tr('admin.updated')); await this.load(); } catch (e) { fail(e); }
      },
    };
  });

  Alpine.data('adminOrgs', function () {
    return {
      status: 'pending', rows: [], loading: true,
      async init() { await this.load(); },
      async load() {
        this.loading = true;
        try { this.rows = await CH.api('GET', '/admin/orgs?status=' + this.status); } catch (e) { fail(e); } finally { this.loading = false; }
      },
      setFilter(s) { this.status = s; this.load(); },
      async set(row, st) {
        if (st === 'suspended' && !confirm(tr('admin.confirm_suspend', { name: row.name }))) return;
        try {
          await CH.api('POST', '/admin/orgs/' + row.id + '/status', { status: st });
          app().toast(tr('admin.updated'));
          await this.load();
        } catch (e) { fail(e); }
      },
    };
  });

  Alpine.data('adminTrade', function () {
    return {
      rows: [], loading: true, types: ORG_TYPES, seller: 'wholesaler', buyer: 'retailer', enabled: true,
      v1: ['wholesaler>retailer', 'distributor>retailer', 'retailer>customer'],
      async init() { await this.load(); },
      async load() {
        try { this.rows = await CH.api('GET', '/admin/trade-relationships'); } catch (e) { fail(e); } finally { this.loading = false; }
      },
      isV1(r) { return this.v1.indexOf(r.seller_type + '>' + r.buyer_type) >= 0; },
      async save(s, b, en) {
        try {
          await CH.api('POST', '/admin/trade-relationships', { seller_type: s, buyer_type: b, enabled: en });
          app().toast(tr('admin.updated'));
          await this.load();
        } catch (e) { fail(e); await this.load(); }
      },
      toggle(r, ev) {
        const next = !r.enabled;
        const msg = tr(next ? 'admin.confirm_enable' : 'admin.confirm_disable', { s: tr('type.' + r.seller_type), b: tr('type.' + r.buyer_type) });
        if (confirm(msg)) this.save(r.seller_type, r.buyer_type, next);
        else if (ev) ev.target.checked = !!r.enabled; // cancelled: put the switch back
      },
      add() { this.save(this.seller, this.buyer, this.enabled); },
    };
  });

  Alpine.data('adminMeds', function () {
    return {
      q: '', rows: [], loading: true, saving: false,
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
          await this.load();
        } catch (e) { fail(e); } finally { this.saving = false; }
      },
    };
  });
});
