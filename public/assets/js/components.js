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
      form: { org_type: '', business_kind: '', org_name: '', license_no: '', city: '', district: '', name: '', email: '', password: '', password2: '' },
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
          location.href = CH.homeFor(me);
        } catch (e) { this.error = Alpine.store('i').err(e.message); } finally { this.loading = false; }
      },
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
      credits: [],
      init() {
        try { this.area = CH.env.cartStorage.getItem('ch.area') || ''; } catch (e) { /* ignore */ }
        this.loadCredit();
        // last delivery details used on this device (cleared on logout)
        try { const d = JSON.parse(CH.env.cartStorage.getItem('ch.delivery') || '{}'); this.address = d.address || ''; this.phone = d.phone || ''; } catch (e) { /* ignore */ }
        this.sync(); this.search();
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
      async search() {
        this.loading = true;
        try { CH.env.cartStorage.setItem('ch.area', this.area.trim()); } catch (e) { /* ignore */ }
        const qs = '?q=' + encodeURIComponent(this.q.trim()) + (this.area.trim() ? '&area=' + encodeURIComponent(this.area.trim()) : '');
        try { this.results = await CH.api('GET', '/listings' + qs); } catch (e) { fail(e); } finally { this.loading = false; }
      },
      sync() {
        this.lines = cart.lines().slice();
        this.total = cart.total();
        this.count = cart.count();
        this.seller = cart.state().seller_name || '';
        this.problems = cart.issues(this.buyerType);
        if (this.pay === 'credit' && !this.creditLine) this.pay = 'cod'; // seller changed: no credit with the new one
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
      // Fill the cart from "Order again" (one seller per order, so one seller per cart still holds).
      reorder(r) {
        if (cart.lines().length && cart.state().seller_org_id !== r.items[0].seller_org_id
            && !confirm(tr('cart.switch_seller', { seller: cart.state().seller_name }))) return;
        cart.clear();
        r.items.forEach(function (it) { if (cart.add(it).ok) cart.setQty(it.id, it.qty); });
        this.sync();
        this.cartOpen = true;
        if (r.unavailable.length) app().toast(tr('orders.reorder_missing', { names: r.unavailable.join(', ') }), 'err');
      },
      place(l) { return [l.seller_district, l.seller_city].filter(Boolean).join(', '); },
      setQty(id, v) { cart.setQty(id, v); this.sync(); },
      step(id, d, cur) { cart.setQty(id, cur + d); this.sync(); },
      remove(id) { cart.remove(id); this.sync(); if (!this.count) this.cartOpen = false; },
      problemText(p) { return tr('cart.issue_' + p.code, { name: p.name, min: p.min }); },
      async checkout() {
        if (this.placing || !this.lines.length || this.problems.length) return;
        if (!this.deliveryReady) { app().toast(tr('cart.need_delivery'), 'err'); return; }
        if (this.pay === 'credit' && !this.creditOk) { app().toast(tr('cart.credit_short'), 'err'); return; }
        this.placing = true;
        try {
          const delivery = { address: this.address, phone: this.phone };
          const order = await CH.api('POST', '/orders', cart.payload(this.pay, delivery));
          try { CH.env.cartStorage.setItem('ch.delivery', JSON.stringify(delivery)); } catch (e) { /* ignore */ }
          cart.clear(); this.sync(); this.cartOpen = false;
          this.pay = 'cod';
          window.dispatchEvent(new CustomEvent('ch-credit')); // available credit may have changed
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
      rows: [], loading: true, filter: 'all', status: '', detail: null, busy: false, driver: { name: '', phone: '' },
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
      actions(status, role) { return CH.actionsFor(status, role); },
      async open(id) {
        try {
          const o = await CH.api('GET', '/orders/' + id);
          o.role = CH.roleIn(o, app().org.id);
          this.detail = o;
          this.driver = { name: o.driver_name || '', phone: o.driver_phone || '' };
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
        if (!confirm(tr('orders.confirm_paid'))) return;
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
