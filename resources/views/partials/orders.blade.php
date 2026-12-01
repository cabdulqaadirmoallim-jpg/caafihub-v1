{{-- Orders as buyer and/or seller. Buttons are offered per the status machine; the API enforces it. --}}
<div class="stack" x-data="orders()" x-on:ch-orders.window="load()">

  {{-- business roles: what needs attention --}}
  <div class="kpis" x-show="both || $store.app.org.org_type !== 'customer'" x-cloak>
    <div class="kpi" x-bind:class="{ warn: needsAction > 0 }"><span class="kpi-ico"><svg class="ico"><use href="#i-clock"/></svg></span><div><b x-text="needsAction"></b><small x-text="$store.i.t('orders.kpi_action')"></small></div></div>
    <div class="kpi"><span class="kpi-ico"><svg class="ico"><use href="#i-truck"/></svg></span><div><b x-text="counts.open"></b><small x-text="$store.i.t('orders.kpi_open')"></small></div></div>
    <div class="kpi ok"><span class="kpi-ico"><svg class="ico"><use href="#i-check"/></svg></span><div><b x-text="counts.delivered"></b><small x-text="$store.i.t('status.delivered')"></small></div></div>
    <div class="kpi"><span class="kpi-ico"><svg class="ico"><use href="#i-receipt"/></svg></span><div><b x-text="rows.length"></b><small x-text="$store.i.t('orders.kpi_all')"></small></div></div>
  </div>

  <div class="row wrap">
    <div class="pills" x-show="both" x-cloak>
      <button type="button" class="pill" x-bind:class="{ on: filter === 'all' }" x-on:click="filter = 'all'" x-text="$store.i.t('orders.all')"></button>
      <button type="button" class="pill" x-bind:class="{ on: filter === 'buy' }" x-on:click="filter = 'buy'" x-text="$store.i.t('orders.buying')"></button>
      <button type="button" class="pill" x-bind:class="{ on: filter === 'sell' }" x-on:click="filter = 'sell'" x-text="$store.i.t('orders.selling')"></button>
    </div>
    <div class="spacer"></div>
    <select class="select" x-model="status" x-bind:aria-label="$store.i.t('orders.status')">
      <option value="" x-text="$store.i.t('orders.any_status')"></option>
      <template x-for="s in ['placed','confirmed','shipped','delivered','cancelled']" x-bind:key="s">
        <option x-bind:value="s" x-text="$store.i.t('status.' + s)"></option>
      </template>
    </select>
  </div>

  <p class="center muted" x-show="loading" x-text="$store.i.t('common.loading')"></p>
  <div class="empty card" x-show="!loading && shown.length === 0" x-cloak>
    <svg class="ico xl"><use href="#i-receipt"/></svg>
    <p x-text="$store.i.t('orders.empty')"></p>
  </div>

  <div class="stack">
    <template x-for="o in shown" x-bind:key="o.id">
      <article class="card ocard">
        <div class="ocard-head">
          <div><span x-text="$store.i.t('orders.placed_at')"></span><b x-text="o.created_at"></b></div>
          <div><span x-text="$store.i.t('cart.total')"></span><b x-text="$store.i.money(o.total_cents)"></b></div>
          <div><span x-text="o.my_role === 'buyer' ? $store.i.t('orders.seller') : $store.i.t('orders.buyer')"></span><b x-text="o.my_role === 'buyer' ? o.seller_name : o.buyer_name"></b></div>
          <div class="grow"><span x-text="$store.i.t('orders.order')"></span><b x-text="'#' + o.id"></b></div>
        </div>
        <div class="ocard-body">
          <div class="row between wrap">
            <div class="row">
              <span class="badge" x-bind:class="'status-' + o.status" x-text="$store.i.t('status.' + o.status)"></span>
              <span class="badge" x-show="both" x-text="$store.i.t('role.' + o.my_role)"></span>
            </div>
            <button type="button" class="btn ghost sm" x-on:click="open(o.id)"><span x-text="$store.i.t('orders.details')"></span><svg class="ico sm"><use href="#i-chev"/></svg></button>
          </div>
          <div x-show="o.status !== 'cancelled'">
            <div class="track">
              <template x-for="(s, i) in steps" x-bind:key="s"><i x-bind:class="{ on: i <= stepIndex(o.status) }"></i></template>
            </div>
            <div class="track-labels">
              <template x-for="s in steps" x-bind:key="s"><span x-bind:class="{ cur: s === o.status }" x-text="$store.i.t('status.' + s)"></span></template>
            </div>
          </div>
          <div class="row actions" x-show="actions(o.status, o.my_role).length">
            <template x-for="a in actions(o.status, o.my_role)" x-bind:key="a">
              <button type="button" class="btn sm" x-bind:class="a === 'cancelled' ? 'danger' : 'primary'" x-bind:disabled="busy" x-on:click="act(o.id, a)" x-text="$store.i.t('act.' + a)"></button>
            </template>
          </div>
        </div>
      </article>
    </template>
  </div>

  {{-- order detail --}}
  <div class="overlay" x-show="detail" x-cloak x-transition.opacity x-on:click.self="detail = null" x-on:keydown.escape.window="detail = null">
    <aside class="sheet wide" role="dialog" aria-modal="true" x-show="detail">
      <template x-if="detail">
        <div class="stack">
          <header class="row between">
            <h2 x-text="$store.i.t('orders.order') + ' #' + detail.id"></h2>
            <button type="button" class="icon-btn" x-on:click="detail = null" x-bind:aria-label="$store.i.t('common.close')"><svg class="ico"><use href="#i-x"/></svg></button>
          </header>

          <ol class="timeline" x-show="detail.status !== 'cancelled'">
            <template x-for="(s, i) in steps" x-bind:key="s">
              <li x-bind:class="{ done: i <= stepIndex(detail.status), current: s === detail.status }"><i></i><span x-text="$store.i.t('status.' + s)"></span></li>
            </template>
          </ol>
          <p class="alert err" x-show="detail.status === 'cancelled'"><span x-text="$store.i.t('status.cancelled')"></span></p>

          <dl class="facts">
            <div><dt x-text="$store.i.t('orders.buyer')"></dt><dd x-text="detail.buyer_name"></dd></div>
            <div><dt x-text="$store.i.t('orders.seller')"></dt><dd x-text="detail.seller_name"></dd></div>
            <div><dt x-text="$store.i.t('cart.pay')"></dt><dd x-text="$store.i.t('pay.' + detail.payment_method)"></dd></div>
            <div><dt x-text="$store.i.t('orders.placed_at')"></dt><dd x-text="detail.created_at"></dd></div>
          </dl>

          <div class="table-wrap">
            <table class="table">
              <thead><tr>
                <th x-text="$store.i.t('inv.medicine')"></th><th x-text="$store.i.t('inv.batch')"></th><th x-text="$store.i.t('inv.expiry')"></th>
                <th class="num" x-text="$store.i.t('orders.qty')"></th><th class="num" x-text="$store.i.t('orders.line')"></th>
              </tr></thead>
              <tbody>
                <template x-for="(it, n) in detail.items" x-bind:key="n">
                  <tr>
                    <td x-text="it.name"></td><td x-text="it.batch_no"></td><td x-text="it.expiry_date"></td>
                    <td class="num" x-text="it.qty"></td><td class="num" x-text="$store.i.money(it.qty * it.unit_price_cents)"></td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
          <div class="row between total-row"><span x-text="$store.i.t('cart.total')"></span><strong class="price lg" x-text="$store.i.money(detail.total_cents)"></strong></div>

          <div class="row actions" x-show="actions(detail.status, detail.role).length">
            <template x-for="a in actions(detail.status, detail.role)" x-bind:key="a">
              <button type="button" class="btn" x-bind:class="a === 'cancelled' ? 'danger' : 'primary'" x-bind:disabled="busy" x-on:click="act(detail.id, a)" x-text="$store.i.t('act.' + a)"></button>
            </template>
          </div>
        </div>
      </template>
    </aside>
  </div>
</div>
