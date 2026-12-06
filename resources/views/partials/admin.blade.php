{{-- Super admin. Admins cannot trade; they approve businesses, manage who can buy from whom and the medicine catalogue.
     Every change is written to the activity log by the server (admin_audit_log). --}}

{{-- overview --}}
<template x-if="$store.app.canTab('overview')">
<section x-show="tab === 'overview'" class="stack loose" x-data="adminHome()" x-on:ch-admin.window="load()">
  <div class="head"><div>
    <h2 x-text="$store.i.t('admin.overview_t')"></h2>
    <p class="muted" x-text="$store.i.t('admin.overview_d')"></p>
  </div></div>
  <div class="kpis">
    <button type="button" class="kpi" x-bind:class="{ alertk: count('pending') > 0 }" x-on:click="go('review')"><b x-text="count('pending')"></b><span x-text="$store.i.t('admin.k_pending')"></span></button>
    <button type="button" class="kpi" x-on:click="go('orgs')"><b x-text="count('verified')"></b><span x-text="$store.i.t('admin.k_verified')"></span></button>
    <button type="button" class="kpi" x-on:click="go('orgs')"><b x-text="count('suspended')"></b><span x-text="$store.i.t('admin.k_suspended')"></span></button>
    <button type="button" class="kpi" x-on:click="go('trade')"><b x-text="enabledTrades"></b><span x-text="$store.i.t('admin.k_trades')"></span></button>
    <button type="button" class="kpi" x-show="stuck" x-cloak x-bind:class="{ alertk: stuck && stuck.data.length }" x-on:click="go('orders')"><b x-text="many(stuck)"></b><span x-text="$store.i.t('admin.k_stuck')"></span></button>
    <button type="button" class="kpi" x-show="credit" x-cloak x-bind:class="{ alertk: overdueTotal > 0 }" x-on:click="go('risk')"><b class="price" x-text="$store.i.money(overdueTotal) + (overdueMore ? '+' : '')"></b><span x-text="$store.i.t('admin.k_overdue')"></span></button>
    <button type="button" class="kpi" x-show="expiry" x-cloak x-on:click="go('risk')"><b x-text="many(expiry)"></b><span x-text="$store.i.t('admin.k_expiry')"></span></button>
  </div>
  <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:18px">
    <section class="panel">
      <h3 style="margin-bottom:4px" x-text="$store.i.t('admin.attention')"></h3>
      <p class="muted" style="padding:12px 0" x-show="!loading && pending.length === 0" x-text="$store.i.t('admin.all_clear')"></p>
      <template x-for="o in pending.slice(0, 5)" x-bind:key="o.id">
        <div class="task">
          <span class="pill warn" x-text="$store.i.t('admin.pending')"></span>
          <div class="grow"><b x-text="o.name"></b><div class="muted small" x-text="$store.i.t('type.' + o.org_type) + ' · ' + (o.license_no || '—')"></div></div>
          <button type="button" class="btn pri sm" x-on:click="go('review')" x-text="$store.i.t('admin.review')"></button>
        </div>
      </template>
    </section>
    <section class="panel stack tight">
      <h3 x-text="$store.i.t('admin.by_type')"></h3>
      <template x-for="t in types" x-bind:key="t">
        <div style="display:grid;grid-template-columns:130px minmax(0,1fr) 32px;gap:10px;align-items:center" class="small">
          <span x-text="$store.i.t('type.' + t)"></span>
          <div class="meter" style="height:12px"><i x-bind:style="'width:' + (countType(t) / maxType() * 100) + '%'"></i></div>
          <span class="num" x-text="countType(t)"></span>
        </div>
      </template>
      <h3 style="margin-top:12px" x-text="$store.i.t('admin.recent')"></h3>
      <p class="muted small" x-show="!loading && !log.length" x-text="$store.i.t('admin.no_log')"></p>
      <template x-for="a in log" x-bind:key="a.id">
        <div class="small" style="border-top:1px solid var(--line);padding-top:6px">
          <b x-text="describe(a).what"></b> <span x-text="describe(a).detail"></span>
          <span class="muted tiny" style="display:block" x-text="a.admin_email + ' · ' + a.created_at"></span>
        </div>
      </template>
    </section>
  </div>
</section>
</template>

{{-- approvals --}}
<template x-if="$store.app.canTab('review')">
<section x-show="tab === 'review'" class="stack" x-data="adminReview()" x-on:ch-admin.window="load()">
  <div class="head"><div>
    <h2 x-text="$store.i.t('admin.review_t')"></h2>
    <p class="muted" x-text="$store.i.t('admin.review_d')"></p>
    <p class="muted small" x-show="!canReject" x-text="$store.i.t('admin.reviewer_note')"></p>
  </div></div>
  <p class="center muted" x-show="loading" x-text="$store.i.t('common.loading')"></p>
  <div class="empty panel" x-show="!loading && rows.length === 0" x-cloak>
    <svg class="ico xl"><use href="#i-shield"/></svg><p x-text="$store.i.t('admin.all_clear')"></p>
  </div>
  <template x-for="o in rows" x-bind:key="o.id">
    <article class="panel row wrap">
      <div class="grow" style="min-width:220px">
        <b style="font-size:17px" x-text="o.name"></b>
        <div class="muted small" x-text="[$store.i.t('type.' + o.org_type), o.business_kind === 'clinic' ? $store.i.t('land.clinic') : '', [o.district, o.city].filter(Boolean).join(', '), o.created_at].filter(Boolean).join(' · ')"></div>
      </div>
      <div><div class="muted tiny" x-text="$store.i.t('f.license')"></div><b x-text="o.license_no || '—'"></b></div>
      <button type="button" class="btn danger" x-show="canReject" x-bind:disabled="busy" x-on:click="reject(o)" x-text="$store.i.t('act.reject')"></button>
      <button type="button" class="btn pri" x-bind:disabled="busy" x-on:click="approve(o)" x-text="$store.i.t('admin.approve')"></button>
    </article>
  </template>
</section>
</template>

{{-- all businesses --}}
<template x-if="$store.app.canTab('orgs')">
<section x-show="tab === 'orgs'" class="stack" x-data="adminOrgs()" x-on:ch-admin.window="load()">
  <div class="head"><div><h2 x-text="$store.i.t('tab.orgs')"></h2></div></div>
  <div class="row wrap">
    <label class="search bordered" style="flex:2 1 260px"><input type="search" x-model="q" x-bind:placeholder="$store.i.t('admin.search_orgs')" x-bind:aria-label="$store.i.t('admin.search_orgs')"></label>
    <select class="select" style="flex:1 1 160px;width:auto" x-model="type" x-bind:aria-label="$store.i.t('f.type')">
      <option value="all" x-text="$store.i.t('admin.any_type')"></option>
      <template x-for="t in types" x-bind:key="t"><option x-bind:value="t" x-text="$store.i.t('type.' + t)"></option></template>
    </select>
    <select class="select" style="flex:1 1 160px;width:auto" x-model="status" x-bind:aria-label="$store.i.t('orders.status')">
      <option value="all" x-text="$store.i.t('orders.any_status')"></option>
      <template x-for="s in ['pending','verified','suspended']" x-bind:key="s"><option x-bind:value="s" x-text="$store.i.t('admin.' + s)"></option></template>
    </select>
  </div>
  <p class="center muted" x-show="loading" x-text="$store.i.t('common.loading')"></p>
  <div class="panel" x-show="!loading" x-cloak>
    <p class="muted" x-show="!shown.length" x-text="$store.i.t('admin.no_orgs')"></p>
    <div class="tbl-wrap" x-show="shown.length">
      <table class="tbl stack-sm">
        <thead><tr>
          <th x-text="$store.i.t('f.org_name')"></th><th x-text="$store.i.t('f.type')"></th><th x-text="$store.i.t('f.district')"></th>
          <th x-text="$store.i.t('f.license')"></th><th x-text="$store.i.t('orders.status')"></th><th></th>
        </tr></thead>
        <tbody>
          <template x-for="o in shown" x-bind:key="o.id">
            <tr>
              <td><b x-text="o.name"></b><div class="tiny muted" x-text="o.created_at"></div></td>
              <td x-text="label(o)"></td>
              <td x-text="place(o) || '—'"></td>
              <td x-text="o.license_no || '—'"></td>
              <td><span class="pill" x-bind:class="o.status === 'verified' ? 'ok' : (o.status === 'pending' ? 'warn' : 'bad')" x-text="$store.i.t('admin.' + o.status)"></span>
                <div class="tiny muted" x-show="o.suspension_reason" x-text="o.suspension_reason"></div></td>
              <td class="num">
                <button type="button" class="btn pri sm" x-show="o.status !== 'verified'" x-bind:disabled="busy" x-on:click="set(o, 'verified')" x-text="o.status === 'suspended' ? $store.i.t('act.reinstate') : $store.i.t('admin.approve')"></button>
                <button type="button" class="btn danger sm" x-show="o.status === 'verified'" x-bind:disabled="busy" x-on:click="set(o, 'suspended')" x-text="$store.i.t('act.suspend')"></button>
                <button type="button" class="btn sm" x-show="o.status === 'verified' && o.org_type === 'retailer'" x-on:click="$dispatch('ch-pharmacists', o)" x-text="$store.i.t('rx.pharmacists')"></button>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>
  </div>

  @include('partials.rx-pharmacists')
</section>
</template>

{{-- all orders (Super Admin: full; Support: operational fields only — the API decides) --}}
<template x-if="$store.app.canTab('orders')">
<section x-show="tab === 'orders'" class="stack" x-data="adminOrders()">
  <div class="head"><div>
    <h2 x-text="$store.i.t('admin.orders_t')"></h2>
    <p class="muted" x-text="full ? $store.i.t('admin.orders_d') : $store.i.t('admin.orders_d_support')"></p>
  </div></div>
  <div class="segs">
    <button type="button" class="seg" x-bind:class="{ on: !status && !stuckOnly }" x-on:click="setStatus('')" x-text="$store.i.t('orders.all')"></button>
    <button type="button" class="seg" x-bind:class="{ on: stuckOnly }" x-on:click="setStuck()" x-text="$store.i.t('admin.stuck')"></button>
    <template x-for="s in ['placed','confirmed','shipped','delivered','cancelled']" x-bind:key="s">
      <button type="button" class="seg" x-bind:class="{ on: status === s }" x-on:click="setStatus(s)" x-text="$store.i.t('status.' + s)"></button>
    </template>
  </div>
  <div class="empty panel" x-show="missing" x-cloak><p x-text="$store.i.t('admin.not_ready')"></p></div>
  <div class="panel" x-show="!missing">
    <p class="center muted" x-show="loading && !rows.length" x-text="$store.i.t('common.loading')"></p>
    <p class="muted" x-show="!loading && !rows.length" x-text="$store.i.t('admin.no_orders')"></p>
    <div class="tbl-wrap" x-show="rows.length">
      <table class="tbl stack-sm">
        <thead><tr>
          <th x-text="$store.i.t('orders.order')"></th><th x-text="$store.i.t('orders.buyer')"></th><th x-text="$store.i.t('orders.seller')"></th>
          <th class="num" x-show="full" x-text="$store.i.t('cart.total')"></th><th x-show="full" x-text="$store.i.t('cart.pay')"></th>
          <th x-text="$store.i.t('orders.status')"></th><th x-text="$store.i.t('orders.placed_at')"></th><th x-show="full"></th>
        </tr></thead>
        <tbody>
          <template x-for="o in rows" x-bind:key="o.id">
            <tr>
              <td><b x-text="'#' + o.id"></b></td>
              <td x-text="party(o.buyer_name, o.buyer_type)"></td>
              <td x-text="party(o.seller_name, o.seller_type)"></td>
              <td class="num price" x-show="full" x-text="$store.i.money(o.total_cents)"></td>
              <td x-show="full"><span x-text="o.payment_method ? $store.i.t('pay.' + o.payment_method) : ''"></span>
                <span class="pill bad" x-show="o.payment_method === 'credit' && !o.paid_at && o.status !== 'cancelled' && o.due_date && o.due_date < today" x-text="$store.i.t('credit.overdue')"></span></td>
              <td><span class="pill" x-bind:class="'st-' + o.status" x-text="$store.i.t('status.' + o.status)"></span>
                <span class="pill bad" x-show="Number(o.stuck) === 1" x-text="$store.i.t('admin.stuck_pill')"></span></td>
              <td class="nowrap" x-text="o.created_at"></td>
              <td x-show="full"><button type="button" class="btn sm" x-show="o.payment_method === 'mobile_money'" x-on:click="openMoney(o)">
                <svg class="ico sm"><use href="#i-wallet"/></svg><span x-text="$store.i.t('fin.money')"></span></button></td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>
    <div class="center" style="margin-top:12px" x-show="more"><button type="button" class="btn ghost" x-bind:disabled="loading" x-on:click="next()" x-text="$store.i.t('admin.more')"></button></div>
  </div>
  <p class="muted small" x-text="$store.i.t('admin.orders_note')"></p>

  {{-- money for one mobile-money order: what CaafiHub received, paid out or refunded --}}
  <div class="scrim" x-show="money" x-cloak x-on:click.self="money = null" x-on:keydown.escape.window="if (!$store.app.ask) { money = null }">
    <aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="money-title">
      <template x-if="money">
        <div style="display:contents">
          <div class="dh">
            <h3 id="money-title" x-text="$store.i.t('fin.title', { id: money.id })"></h3><span class="sp"></span>
            <span class="pill" x-bind:class="'fin-' + plan().status" x-text="$store.i.t('fin.st_' + plan().status)"></span>
            <button type="button" class="icon-btn" x-on:click="money = null" x-bind:aria-label="$store.i.t('common.close')"><svg class="ico"><use href="#i-x"/></svg></button>
          </div>
          <div class="db">
            <p class="muted" x-text="$store.i.t('fin.how')"></p>
            <p class="alert err" role="alert" x-show="moneyErr" x-text="moneyErr"></p>
            <p class="muted" x-show="!rec && !moneyErr" x-text="$store.i.t('common.loading')"></p>
            <template x-if="rec">
              <div class="stack">
                <dl class="facts">
                  <div><dt x-text="$store.i.t('cart.total')"></dt><dd class="price" x-text="$store.i.money(money.total_cents)"></dd></div>
                  <div><dt x-text="$store.i.t('fin.received')"></dt><dd x-text="$store.i.money(rec.recorded_payment_cents)"></dd></div>
                  <div x-show="rec.fees"><dt x-text="$store.i.t('fin.commission')"></dt><dd x-text="rec.fees ? $store.i.money(rec.fees.commission_cents) : ''"></dd></div>
                  <div x-show="rec.fees && rec.fees.app_fee_cents > 0"><dt x-text="$store.i.t('fee.app_fee')"></dt><dd x-text="rec.fees ? $store.i.money(rec.fees.app_fee_cents) : ''"></dd></div>
                  <div><dt x-text="$store.i.t('fin.paid_out')"></dt><dd x-text="$store.i.money(rec.recorded_settlement_cents)"></dd></div>
                  <div><dt x-text="$store.i.t('fin.refunded')"></dt><dd x-text="$store.i.money(rec.recorded_refund_cents)"></dd></div>
                  <div><dt x-text="$store.i.t('fin.held')"></dt><dd><strong x-text="$store.i.money(rec.clearing_balance_cents)"></strong></dd></div>
                </dl>
                <p class="alert info" x-show="plan().reason === 'not_delivered'" x-text="$store.i.t('fin.wait_delivery')"></p>
                <template x-if="plan().actions.length">
                  <div class="stack">
                    <label class="field">
                      <span x-text="$store.i.t('fin.ref')"></span>
                      <input type="text" maxlength="120" autocomplete="off" spellcheck="false" x-model="moneyRef" placeholder="MP-2026-000123">
                      <small x-text="$store.i.t('fin.ref_help')"></small>
                    </label>
                    <template x-for="a in plan().actions" x-bind:key="a.kind">
                      <button type="button" class="btn block" x-bind:class="a.kind === 'refund' ? 'danger' : 'pri'" x-bind:disabled="moneyBusy" x-on:click="record(a)"
                              x-text="$store.i.t('fin.do_' + a.kind) + ' · ' + $store.i.money(a.amount)"></button>
                    </template>
                  </div>
                </template>
                <template x-if="rec.entries && rec.entries.length">
                  <div class="tbl-wrap">
                    <table class="tbl stack-sm">
                      <thead><tr><th x-text="$store.i.t('admin.when')"></th><th x-text="$store.i.t('fin.kind')"></th><th class="num" x-text="$store.i.t('fin.amount')"></th><th x-text="$store.i.t('fin.ref')"></th></tr></thead>
                      <tbody>
                        <template x-for="e in rec.entries" x-bind:key="e.id">
                          <tr><td class="nowrap" x-text="e.created_at"></td><td x-text="$store.i.t('fin.k_' + e.kind)"></td>
                            <td class="num" x-text="$store.i.money(e.amount_cents)"></td><td x-text="e.external_reference || '—'"></td></tr>
                        </template>
                      </tbody>
                    </table>
                  </div>
                </template>
                <p class="muted small" x-text="$store.i.t('fin.not_verified')"></p>
              </div>
            </template>
          </div>
        </div>
      </template>
    </aside>
  </div>
</section>
</template>

{{-- credit and expiry risk (Super Admin) --}}
<template x-if="$store.app.canTab('risk')">
<section x-show="tab === 'risk'" class="stack loose" x-data="adminRisk()">
  <div class="head"><div>
    <h2 x-text="$store.i.t('admin.risk_t')"></h2>
    <p class="muted" x-text="$store.i.t('admin.risk_d')"></p>
  </div></div>
  <div class="empty panel" x-show="credit.missing" x-cloak><p x-text="$store.i.t('admin.not_ready')"></p></div>
  <section class="panel" x-show="!credit.missing">
    <h3 style="margin-bottom:8px" x-text="$store.i.t('admin.credit_risk')"></h3>
    <p class="muted" x-show="!credit.loading && !credit.rows.length" x-text="$store.i.t('admin.no_credit_risk')"></p>
    <div class="tbl-wrap" x-show="credit.rows.length">
      <table class="tbl stack-sm">
        <thead><tr><th x-text="$store.i.t('orders.buyer')"></th><th x-text="$store.i.t('buy.supplier')"></th><th class="num" x-text="$store.i.t('credit.limit')"></th>
          <th class="num" x-text="$store.i.t('credit.owed')"></th><th class="num" x-text="$store.i.t('credit.overdue')"></th><th x-text="$store.i.t('orders.status')"></th></tr></thead>
        <tbody>
          <template x-for="c in credit.rows" x-bind:key="c.id">
            <tr><td><b x-text="c.buyer_name"></b></td><td x-text="c.seller_name"></td>
              <td class="num price" x-text="$store.i.money(c.limit_cents)"></td><td class="num price" x-text="$store.i.money(c.owed_cents)"></td>
              <td class="num price bad-t" x-text="$store.i.money(c.overdue_cents)"></td>
              <td><span class="pill bad" x-show="Number(c.overdue_cents) > 0" x-text="$store.i.t('credit.overdue')"></span>
                <span class="pill warn" x-show="Number(c.overdue_cents) === 0" x-text="$store.i.t('admin.at_limit')"></span>
                <span class="pill" x-show="!Number(c.active)" x-text="$store.i.t('credit.paused')"></span></td></tr>
          </template>
        </tbody>
      </table>
    </div>
    <div class="center" style="margin-top:12px" x-show="credit.more"><button type="button" class="btn ghost" x-bind:disabled="credit.loading" x-on:click="credit.next()" x-text="$store.i.t('admin.more')"></button></div>
  </section>
  <section class="panel" x-show="!expiry.missing">
    <div class="row wrap between" style="margin-bottom:8px">
      <h3 x-text="$store.i.t('admin.expiry_risk')"></h3>
      <div class="segs"><template x-for="n in [30, 60, 90]" x-bind:key="n">
        <button type="button" class="seg" x-bind:class="{ on: expiry.days === n }" x-on:click="setDays(n)" x-text="$store.i.t('credit.days', { n: n })"></button>
      </template></div>
    </div>
    <p class="muted" x-show="!expiry.loading && !expiry.rows.length" x-text="$store.i.t('admin.no_expiry_risk')"></p>
    <div class="tbl-wrap" x-show="expiry.rows.length">
      <table class="tbl stack-sm">
        <thead><tr><th x-text="$store.i.t('inv.medicine')"></th><th x-text="$store.i.t('orders.seller')"></th><th x-text="$store.i.t('inv.batch')"></th>
          <th class="num" x-text="$store.i.t('inv.qty')"></th><th x-text="$store.i.t('inv.expiry')"></th></tr></thead>
        <tbody>
          <template x-for="b in expiry.rows" x-bind:key="b.id">
            <tr><td><b x-text="b.medicine_name + (b.strength ? ' ' + b.strength : '')"></b>
                <span class="pill" x-show="!Number(b.listing_active)" x-text="$store.i.t('admin.listing_off')"></span></td>
              <td x-text="b.seller_name"></td><td x-text="b.batch_no"></td><td class="num" x-text="b.qty_on_hand"></td>
              <td><span class="nowrap" x-text="b.expiry_date"></span>
                <span class="pill" x-bind:class="b.risk === 'expired' ? 'bad' : 'warn'" x-text="b.risk === 'expired' ? $store.i.t('shelf.expired') : $store.i.t('admin.expires_in', { n: daysLeft(b) })"></span></td></tr>
          </template>
        </tbody>
      </table>
    </div>
    <div class="center" style="margin-top:12px" x-show="expiry.more"><button type="button" class="btn ghost" x-bind:disabled="expiry.loading" x-on:click="expiry.next()" x-text="$store.i.t('admin.more')"></button></div>
  </section>
</section>
</template>

{{-- who can buy from whom --}}
<template x-if="$store.app.canTab('trade')">
<section x-show="tab === 'trade'" class="stack" x-data="adminTrade()">
  <div class="head"><div>
    <h2 x-text="$store.i.t('admin.trade_title')"></h2>
    <p class="muted" x-text="$store.i.t('admin.trade_help')"></p>
  </div></div>
  <div class="panel tbl-wrap">
    <table class="tbl">
      <thead><tr><th x-text="$store.i.t('admin.matrix')"></th>
        <template x-for="b in types" x-bind:key="'h' + b"><th x-text="$store.i.t('type.' + b)"></th></template></tr></thead>
      <tbody>
        <template x-for="s in types" x-bind:key="s">
          <tr>
            <td><b x-text="$store.i.t('type.' + s)"></b></td>
            <template x-for="b in types" x-bind:key="s + b">
              <td>
                <span class="muted" x-show="s === b || s === 'customer'">—</span>
                <label class="switch" x-show="s !== b && s !== 'customer'">
                  <input type="checkbox" x-bind:checked="on(s, b)" x-on:change="toggle(s, b, $event)" x-bind:aria-label="$store.i.t('type.' + s) + ' → ' + $store.i.t('type.' + b)"><i></i>
                </label>
              </td>
            </template>
          </tr>
        </template>
      </tbody>
    </table>
  </div>
</section>
</template>

{{-- medicine catalogue --}}
<template x-if="$store.app.canTab('medicines')">
<section x-show="tab === 'medicines'" class="stack" x-data="adminMeds()">
  <div class="head">
    <div><h2 x-text="$store.i.t('admin.catalogue')"></h2><p class="muted" x-text="$store.i.t('admin.catalogue_d')"></p></div>
    <button type="button" class="btn pri" x-on:click="adding = true"><svg class="ico"><use href="#i-plus"/></svg><span x-text="$store.i.t('admin.add_med')"></span></button>
  </div>
  <label class="search bordered"><input type="search" x-model="q" x-on:input.debounce.300ms="load()" x-bind:placeholder="$store.i.t('admin.search_med')" x-bind:aria-label="$store.i.t('admin.search_med')"></label>
  <div class="panel tbl-wrap">
    <table class="tbl stack-sm">
      <thead><tr>
        <th x-text="$store.i.t('inv.medicine')"></th><th x-text="$store.i.t('admin.generic')"></th>
        <th x-text="$store.i.t('admin.strength')"></th><th x-text="$store.i.t('admin.form')"></th><th x-text="$store.i.t('admin.rx_col')"></th>
      </tr></thead>
      <tbody>
        <template x-for="m in rows" x-bind:key="m.id">
          <tr>
            <td><div class="row" style="flex-wrap:nowrap"><span class="art s40"><svg class="pack" width="32" height="32" x-bind:style="$store.pk.style(m.id)"><use x-bind:href="$store.pk.kind(m.form)"/></svg></span><b x-text="m.name"></b></div></td>
            <td x-text="m.generic_name || '—'"></td><td x-text="m.strength || '—'"></td><td x-text="m.form || '—'"></td>
            <td><span class="pill" x-bind:class="m.requires_prescription ? 'bad' : 'ok'" x-text="m.requires_prescription ? $store.i.t('admin.rx_yes') : $store.i.t('admin.rx_no')"></span></td>
          </tr>
        </template>
      </tbody>
    </table>
  </div>

  <div class="scrim" x-show="adding" x-cloak x-on:click.self="adding = false" x-on:keydown.escape.window="if (!$store.app.ask) { adding = false }">
    <form class="drawer" role="dialog" aria-modal="true" aria-labelledby="am-title" x-on:submit.prevent="create()">
      <div class="dh"><h3 id="am-title" x-text="$store.i.t('admin.add_med')"></h3><span class="sp"></span>
        <button type="button" class="icon-btn" x-on:click="adding = false" x-bind:aria-label="$store.i.t('common.close')"><svg class="ico"><use href="#i-x"/></svg></button></div>
      <div class="db">
        <label class="field"><span x-text="$store.i.t('inv.medicine')"></span><input type="text" x-model="f.name"></label>
        <label class="field"><span x-text="$store.i.t('admin.generic')"></span><input type="text" x-model="f.generic_name"></label>
        <div class="grid cols-2">
          <label class="field"><span x-text="$store.i.t('admin.strength')"></span><input type="text" x-model="f.strength" placeholder="500mg"></label>
          <label class="field"><span x-text="$store.i.t('admin.form')"></span><input type="text" x-model="f.form" placeholder="tablet" list="med-forms"></label>
        </div>
        <datalist id="med-forms"><option value="tablet"></option><option value="capsule"></option><option value="syrup"></option><option value="sachet"></option><option value="inhaler"></option><option value="injection"></option><option value="cream"></option><option value="drops"></option></datalist>
        <label class="opt" x-bind:class="{ on: f.requires_prescription }"><input type="checkbox" x-model="f.requires_prescription">
          <span><b x-text="$store.i.t('admin.rx')"></b><br><span class="muted small" x-text="$store.i.t('admin.rx_help')"></span></span></label>
      </div>
      <div class="df"><button type="submit" class="btn pri block" x-bind:disabled="saving" x-text="$store.i.t('common.save')"></button></div>
    </form>
  </div>
</section>
</template>

{{-- activity log --}}
<template x-if="$store.app.canTab('log')">
<section x-show="tab === 'log'" class="stack" x-data="adminLog()" x-on:ch-admin.window="load()">
  <div class="head"><div>
    <h2 x-text="$store.i.t('tab.log')"></h2>
    <p class="muted" x-text="$store.i.t('admin.log_d')"></p>
  </div>
  <button type="button" class="btn ghost sm" x-on:click="load()" x-text="$store.i.t('admin.refresh')"></button></div>
  <p class="center muted" x-show="loading" x-text="$store.i.t('common.loading')"></p>
  <div class="panel" x-show="!loading" x-cloak>
    <p class="muted" x-show="!rows.length" x-text="$store.i.t('admin.no_log')"></p>
    <div class="tbl-wrap" x-show="rows.length">
      <table class="tbl stack-sm">
        <thead><tr><th x-text="$store.i.t('admin.when')"></th><th x-text="$store.i.t('admin.who')"></th><th x-text="$store.i.t('admin.what')"></th><th x-text="$store.i.t('admin.detail')"></th></tr></thead>
        <tbody>
          <template x-for="a in rows" x-bind:key="a.id">
            <tr><td class="nowrap" x-text="when(a) || a.created_at"></td><td x-text="a.admin_email"></td><td><b x-text="describe(a).what"></b></td><td x-text="describe(a).detail"></td></tr>
          </template>
        </tbody>
      </table>
    </div>
  </div>
</section>
</template>
