{{-- Orders as buyer and/or seller. Buttons are offered per the status machine; the API enforces it. --}}
<div class="stack" x-data="orders()" x-on:ch-orders.window="load()">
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
      <article class="card order-row">
        <button type="button" class="order-main" x-on:click="open(o.id)">
          <strong x-text="'#' + o.id"></strong>
          <span class="grow" x-text="o.my_role === 'buyer' ? o.seller_name : o.buyer_name"></span>
          <span class="badge" x-show="both" x-text="$store.i.t('role.' + o.my_role)"></span>
          <span class="badge" x-bind:class="'status-' + o.status" x-text="$store.i.t('status.' + o.status)"></span>
          <span class="badge status-cancelled" x-show="o.payment_method === 'credit' && !o.paid_at && o.status !== 'cancelled' && o.due_date < today" x-text="$store.i.t('credit.overdue')"></span>
          <strong x-text="$store.i.money(o.total_cents)"></strong>
          <span class="muted small hide-sm" x-text="o.created_at"></span>
        </button>
        <div class="row actions" x-show="actions(o.status, o.my_role).length">
          <template x-for="a in actions(o.status, o.my_role)" x-bind:key="a">
            <button type="button" class="btn sm" x-bind:class="a === 'cancelled' ? 'danger' : 'primary'" x-bind:disabled="busy" x-on:click="act(o.id, a)" x-text="$store.i.t('act.' + a)"></button>
          </template>
        </div>
      </article>
    </template>
  </div>

  {{-- order detail --}}
  <div class="overlay" x-show="detail" x-cloak x-transition.opacity x-on:click.self="detail = null" x-on:keydown.escape.window="detail = null">
    <aside class="sheet" role="dialog" aria-modal="true" x-show="detail">
      <template x-if="detail">
        <div class="stack">
          <header class="row between">
            <h2 x-text="$store.i.t('orders.order') + ' #' + detail.id"></h2>
            <button type="button" class="icon-btn" x-on:click="detail = null" x-bind:aria-label="$store.i.t('common.close')"><svg class="ico"><use href="#i-x"/></svg></button>
          </header>

          <ol class="timeline" x-show="detail.status !== 'cancelled'">
            <template x-for="(s, i) in steps" x-bind:key="s">
              <li x-bind:class="{ done: i <= stepIndex(detail.status), current: s === detail.status }"><i></i><span x-text="$store.i.t('status.' + s)"></span><small class="when" x-text="when(s)"></small></li>
            </template>
          </ol>
          <p class="alert err" x-show="detail.status === 'cancelled'"><span x-text="$store.i.t('status.cancelled')"></span></p>

          {{-- who is bringing it --}}
          <div class="card driver-card" x-show="detail.driver_name">
            <svg class="ico"><use href="#i-truck"/></svg>
            <div class="grow">
              <small class="muted" x-text="$store.i.t('track.driver')"></small>
              <strong class="block" x-text="detail.driver_name"></strong>
            </div>
            <a class="btn sm" x-bind:href="'tel:' + (detail.driver_phone || '').replace(/[ -]/g, '')">
              <svg class="ico sm"><use href="#i-phone"/></svg><span x-text="detail.driver_phone"></span>
            </a>
          </div>

          {{-- seller: set / change the driver --}}
          <form class="stack driver-form" x-show="detail.role === 'seller' && detail.status !== 'delivered' && detail.status !== 'cancelled'" x-on:submit.prevent="setDriver(detail.id)">
            <strong x-text="detail.driver_name ? $store.i.t('track.change_driver') : $store.i.t('track.add_driver')"></strong>
            <div class="grid cols-2">
              <label class="field"><span x-text="$store.i.t('track.driver_name')"></span><input type="text" maxlength="60" x-model="driver.name" autocomplete="off"></label>
              <label class="field"><span x-text="$store.i.t('cart.phone')"></span><input type="tel" inputmode="tel" maxlength="24" x-model="driver.phone" placeholder="+252 61 234 5678" autocomplete="off"></label>
            </div>
            <button type="submit" class="btn" x-bind:disabled="busy" x-text="$store.i.t('common.save')"></button>
          </form>

          <dl class="facts">
            <div><dt x-text="$store.i.t('orders.buyer')"></dt><dd x-text="detail.buyer_name"></dd></div>
            <div><dt x-text="$store.i.t('orders.seller')"></dt><dd x-text="detail.seller_name"></dd></div>
            <div><dt x-text="$store.i.t('cart.pay')"></dt><dd x-text="$store.i.t('pay.' + detail.payment_method)"></dd></div>
            <div x-show="detail.payment_method === 'credit'"><dt x-text="$store.i.t('orders.due')"></dt>
              <dd>
                <span x-text="detail.due_date"></span>
                <span class="badge status-delivered" x-show="detail.paid_at" x-text="$store.i.t('orders.paid')"></span>
                <span class="badge status-cancelled" x-show="!detail.paid_at && detail.status !== 'cancelled' && detail.due_date < today" x-text="$store.i.t('credit.overdue')"></span>
              </dd>
            </div>
            <div x-show="detail.delivery_address"><dt x-text="$store.i.t('cart.address')"></dt><dd x-text="detail.delivery_address"></dd></div>
            <div x-show="detail.delivery_phone"><dt x-text="$store.i.t('cart.phone')"></dt><dd><a x-bind:href="'tel:' + (detail.delivery_phone || '').replace(/[ -]/g, '')" x-text="detail.delivery_phone"></a></dd></div>
            <div><dt x-text="$store.i.t('orders.placed_at')"></dt><dd x-text="detail.created_at"></dd></div>
          </dl>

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
          <div class="row between total-row"><span x-text="$store.i.t('cart.total')"></span><strong class="price lg" x-text="$store.i.money(detail.total_cents)"></strong></div>

          <button type="button" class="btn primary block" x-show="detail.role === 'seller' && detail.payment_method === 'credit' && !detail.paid_at && detail.status !== 'cancelled'" x-bind:disabled="busy" x-on:click="markPaid(detail.id)">
            <svg class="ico"><use href="#i-check"/></svg><span x-text="$store.i.t('orders.mark_paid')"></span>
          </button>
          <button type="button" class="btn block" x-show="detail.role === 'buyer'" x-bind:disabled="busy" x-on:click="reorder(detail.id)">
            <svg class="ico"><use href="#i-repeat"/></svg><span x-text="$store.i.t('orders.reorder')"></span>
          </button>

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
