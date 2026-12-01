{{-- Admin dashboard panels. Admins cannot trade; they verify organizations, manage the trade map and the medicine catalog. --}}

{{-- overview --}}
<section x-show="tab === 'overview'" class="stack" x-data="adminHome()">
  <div class="kpis">
    <button type="button" class="kpi" x-bind:class="{ warn: counts.pending > 0 }" x-on:click="go('orgs')">
      <span class="kpi-ico"><svg class="ico"><use href="#i-clock"/></svg></span><div><b x-text="counts.pending"></b><small x-text="$store.i.t('admin.pending')"></small></div>
    </button>
    <div class="kpi ok"><span class="kpi-ico"><svg class="ico"><use href="#i-badge"/></svg></span><div><b x-text="counts.verified"></b><small x-text="$store.i.t('admin.verified')"></small></div></div>
    <div class="kpi" x-bind:class="{ bad: counts.suspended > 0 }"><span class="kpi-ico"><svg class="ico"><use href="#i-lock"/></svg></span><div><b x-text="counts.suspended"></b><small x-text="$store.i.t('admin.suspended')"></small></div></div>
    <button type="button" class="kpi" x-on:click="go('trade')">
      <span class="kpi-ico"><svg class="ico"><use href="#i-sliders"/></svg></span><div><b x-text="enabledTrades + ' / ' + trade.length"></b><small x-text="$store.i.t('admin.trades_on')"></small></div>
    </button>
  </div>

  <section class="card stack">
    <h3 x-text="$store.i.t('admin.needs_review')"></h3>
    <p class="muted" x-show="!loading && pending.length === 0" x-text="$store.i.t('admin.all_clear')"></p>
    <ul class="rows">
      <template x-for="o in pending" x-bind:key="o.id">
        <li>
          <span class="avatar" x-text="o.name.slice(0, 1).toUpperCase()"></span>
          <div class="grow">
            <strong x-text="o.name"></strong>
            <span class="badge" x-text="$store.i.t('type.' + o.org_type)"></span>
            <div class="muted small" x-text="$store.i.t('f.license') + ': ' + (o.license_no || '—')"></div>
          </div>
          <button type="button" class="btn primary sm" x-on:click="verify(o.id)" x-text="$store.i.t('act.verify')"></button>
        </li>
      </template>
    </ul>
    <button type="button" class="btn ghost sm" x-show="counts.pending > 0" x-on:click="go('orgs')" x-text="$store.i.t('admin.open_orgs')"></button>
  </section>
</section>

{{-- organizations --}}
<section x-show="tab === 'orgs'" class="stack" x-data="adminOrgs()">
  <div class="pills">
    <template x-for="s in ['pending','verified','suspended']" x-bind:key="s">
      <button type="button" class="pill" x-bind:class="{ on: status === s }" x-on:click="setFilter(s)" x-text="$store.i.t('admin.' + s)"></button>
    </template>
  </div>
  <p class="center muted" x-show="loading" x-text="$store.i.t('common.loading')"></p>
  <div class="empty card" x-show="!loading && rows.length === 0" x-cloak><p x-text="$store.i.t('admin.no_orgs')"></p></div>
  <div class="table-wrap card" x-show="rows.length" x-cloak>
    <table class="table">
      <thead><tr>
        <th x-text="$store.i.t('f.org_name')"></th><th x-text="$store.i.t('f.type')"></th>
        <th x-text="$store.i.t('f.license')"></th><th class="hide-sm" x-text="$store.i.t('admin.created')"></th><th></th>
      </tr></thead>
      <tbody>
        <template x-for="o in rows" x-bind:key="o.id">
          <tr>
            <td><div class="row"><span class="avatar" x-text="o.name.slice(0, 1).toUpperCase()"></span><strong x-text="o.name"></strong></div></td>
            <td>
              <span class="badge" x-text="$store.i.t('type.' + o.org_type)"></span>
              <span class="badge" x-show="o.business_kind === 'clinic'" x-text="$store.i.t('land.clinic')"></span>
            </td>
            <td x-text="o.license_no || '—'"></td>
            <td class="hide-sm muted small" x-text="o.created_at"></td>
            <td class="actions">
              <button type="button" class="btn primary sm" x-show="o.status !== 'verified'" x-on:click="set(o, 'verified')" x-text="o.status === 'suspended' ? $store.i.t('act.reinstate') : $store.i.t('act.verify')"></button>
              <button type="button" class="btn danger sm" x-show="o.status !== 'suspended'" x-on:click="set(o, 'suspended')" x-text="o.status === 'pending' ? $store.i.t('act.reject') : $store.i.t('act.suspend')"></button>
            </td>
          </tr>
        </template>
      </tbody>
    </table>
  </div>
</section>

{{-- trade map --}}
<section x-show="tab === 'trade'" class="stack" x-data="adminTrade()">
  <p class="muted" x-text="$store.i.t('admin.trade_help')"></p>
  <ul class="rows card">
    <template x-for="r in rows" x-bind:key="r.seller_type + r.buyer_type">
      <li>
        <div class="grow">
          <strong x-text="$store.i.t('type.' + r.seller_type)"></strong>
          <svg class="ico sm"><use href="#i-arrow"/></svg>
          <strong x-text="$store.i.t('type.' + r.buyer_type)"></strong>
          <span class="badge" x-bind:class="isV1(r) ? 'status-delivered' : ''" x-text="isV1(r) ? 'V1' : 'V2'"></span>
        </div>
        <label class="switch"><input type="checkbox" x-bind:checked="!!r.enabled" x-on:change="toggle(r, $event)"><i></i></label>
      </li>
    </template>
  </ul>
  <form class="card stack" x-on:submit.prevent="add()">
    <h3 x-text="$store.i.t('admin.add_rel')"></h3>
    <div class="grid cols-3">
      <label class="field"><span x-text="$store.i.t('admin.seller')"></span>
        <select class="select" x-model="seller"><template x-for="t in types" x-bind:key="t"><option x-bind:value="t" x-text="$store.i.t('type.' + t)"></option></template></select></label>
      <label class="field"><span x-text="$store.i.t('admin.buyer')"></span>
        <select class="select" x-model="buyer"><template x-for="t in types" x-bind:key="t"><option x-bind:value="t" x-text="$store.i.t('type.' + t)"></option></template></select></label>
      <label class="field"><span x-text="$store.i.t('admin.enabled')"></span>
        <select class="select" x-model="enabled"><option x-bind:value="true" x-text="$store.i.t('common.yes')"></option><option x-bind:value="false" x-text="$store.i.t('common.no')"></option></select></label>
    </div>
    <div class="row actions"><button type="submit" class="btn primary" x-text="$store.i.t('common.save')"></button></div>
  </form>
</section>

{{-- medicine catalog --}}
<section x-show="tab === 'medicines'" class="stack" x-data="adminMeds()">
  <form class="card stack" x-on:submit.prevent="create()">
    <h3 x-text="$store.i.t('admin.add_med')"></h3>
    <div class="grid cols-2">
      <label class="field"><span x-text="$store.i.t('inv.medicine')"></span><input type="text" x-model="f.name"></label>
      <label class="field"><span x-text="$store.i.t('admin.generic')"></span><input type="text" x-model="f.generic_name"></label>
      <label class="field"><span x-text="$store.i.t('admin.strength')"></span><input type="text" x-model="f.strength" placeholder="500mg"></label>
      <label class="field"><span x-text="$store.i.t('admin.form')"></span><input type="text" x-model="f.form" placeholder="tablet"></label>
    </div>
    <label class="radio"><input type="checkbox" x-model="f.requires_prescription"><span x-text="$store.i.t('admin.rx')"></span></label>
    <div class="row actions"><button type="submit" class="btn primary" x-bind:disabled="saving" x-text="$store.i.t('common.save')"></button></div>
  </form>

  <label class="searchbar card">
    <svg class="ico"><use href="#i-search"/></svg>
    <input type="search" x-model="q" x-on:input.debounce.300ms="load()" x-bind:placeholder="$store.i.t('admin.search_med')">
  </label>
  <div class="table-wrap card">
    <table class="table">
      <thead><tr>
        <th x-text="$store.i.t('inv.medicine')"></th><th x-text="$store.i.t('admin.generic')"></th>
        <th x-text="$store.i.t('admin.strength')"></th><th x-text="$store.i.t('admin.form')"></th><th>Rx</th>
      </tr></thead>
      <tbody>
        <template x-for="m in rows" x-bind:key="m.id">
          <tr>
            <td><strong x-text="m.name"></strong></td><td x-text="m.generic_name || '—'"></td>
            <td x-text="m.strength || '—'"></td><td x-text="m.form || '—'"></td>
            <td><span class="badge rx" x-show="m.requires_prescription">Rx</span></td>
          </tr>
        </template>
      </tbody>
    </table>
  </div>
</section>
