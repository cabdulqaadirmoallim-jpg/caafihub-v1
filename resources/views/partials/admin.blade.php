{{-- Super admin. Admins cannot trade; they approve businesses, manage who can buy from whom and the medicine catalogue.
     Every change is written to the activity log by the server (admin_audit_log). --}}

{{-- overview --}}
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

{{-- approvals --}}
<section x-show="tab === 'review'" class="stack" x-data="adminReview()" x-on:ch-admin.window="load()">
  <div class="head"><div>
    <h2 x-text="$store.i.t('admin.review_t')"></h2>
    <p class="muted" x-text="$store.i.t('admin.review_d')"></p>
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
      <button type="button" class="btn danger" x-bind:disabled="busy" x-on:click="reject(o)" x-text="$store.i.t('act.reject')"></button>
      <button type="button" class="btn pri" x-bind:disabled="busy" x-on:click="approve(o)" x-text="$store.i.t('admin.approve')"></button>
    </article>
  </template>
</section>

{{-- all businesses --}}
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
              <td><span class="pill" x-bind:class="o.status === 'verified' ? 'ok' : (o.status === 'pending' ? 'warn' : 'bad')" x-text="$store.i.t('admin.' + o.status)"></span></td>
              <td class="num">
                <button type="button" class="btn pri sm" x-show="o.status !== 'verified'" x-bind:disabled="busy" x-on:click="set(o, 'verified')" x-text="o.status === 'suspended' ? $store.i.t('act.reinstate') : $store.i.t('admin.approve')"></button>
                <button type="button" class="btn danger sm" x-show="o.status === 'verified'" x-bind:disabled="busy" x-on:click="set(o, 'suspended')" x-text="$store.i.t('act.suspend')"></button>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>
  </div>
</section>

{{-- who can buy from whom --}}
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

{{-- medicine catalogue --}}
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

{{-- activity log --}}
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
