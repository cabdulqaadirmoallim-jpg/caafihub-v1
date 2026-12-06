{{-- Orders as buyer and/or seller. Buttons follow the status machine (CH.actionsFor); the API enforces it. --}}
<div class="stack" x-data="orders()" x-on:ch-orders.window="load()">
  <div class="head">
    <div>
      <h2 x-text="$store.i.t('orders.title')"></h2>
      <p class="muted small" x-show="$store.app.caps.can_sell" x-text="$store.i.t('orders.help_seller')"></p>
    </div>
    <div class="segs" x-show="both" x-cloak>
      <button type="button" class="seg" x-bind:class="{ on: filter === 'all' }" x-on:click="filter = 'all'" x-text="$store.i.t('orders.all')"></button>
      <button type="button" class="seg" x-bind:class="{ on: filter === 'sell' }" x-on:click="filter = 'sell'" x-text="$store.i.t('orders.selling')"></button>
      <button type="button" class="seg" x-bind:class="{ on: filter === 'buy' }" x-on:click="filter = 'buy'" x-text="$store.i.t('orders.buying')"></button>
    </div>
    <select class="select" style="width:auto" x-model="status" x-bind:aria-label="$store.i.t('orders.status')">
      <option value="" x-text="$store.i.t('orders.any_status')"></option>
      <template x-for="s in ['placed','confirmed','shipped','delivered','cancelled']" x-bind:key="s">
        <option x-bind:value="s" x-text="$store.i.t('status.' + s)"></option>
      </template>
    </select>
  </div>

  {{-- bulk confirm (sellers) --}}
  <div class="panel row wrap" x-show="sel.length" x-cloak style="border-color:var(--blue)">
    <strong class="grow" x-text="$store.i.t('orders.selected', { n: sel.length })"></strong>
    <button type="button" class="btn ghost sm" x-on:click="sel = []" x-text="$store.i.t('common.cancel')"></button>
    <button type="button" class="btn pri sm" x-bind:disabled="busy" x-on:click="bulkConfirm()" x-text="$store.i.t('orders.confirm_selected')"></button>
  </div>

  <p class="center muted" x-show="loading" x-text="$store.i.t('common.loading')"></p>
  <div class="empty panel" x-show="!loading && shown.length === 0" x-cloak>
    <svg class="ico xl"><use href="#i-receipt"/></svg>
    <p x-text="$store.i.t('orders.empty')"></p>
  </div>

  <div class="ostack">
    <template x-for="o in shown" x-bind:key="o.id">
      <article class="panel ocard">
        <div class="row wrap">
          <input type="checkbox" class="check" style="width:22px;height:22px;accent-color:var(--blue)" x-show="canPick(o)" x-bind:checked="sel.indexOf(o.id) >= 0" x-on:change="toggleSel(o.id)" x-bind:aria-label="$store.i.t('orders.pick', { id: o.id })">
          <button type="button" class="btn ghost sm" x-on:click="open(o.id)"><strong x-text="'#' + o.id"></strong></button>
          <span class="party" x-text="o.my_role === 'buyer' ? o.seller_name : o.buyer_name"></span>
          <span class="pill" x-show="both" x-text="$store.i.t('role.' + o.my_role)"></span>
          <span class="pill" x-bind:class="'st-' + o.status" x-text="$store.i.t('status.' + o.status)"></span>
          <span class="pill bad" x-show="o.payment_method === 'credit' && !o.paid_at && o.status !== 'cancelled' && o.due_date < today" x-text="$store.i.t('credit.overdue')"></span>
          <strong class="price" x-text="$store.i.money(o.my_role === 'buyer' && o.buyer_total_cents ? o.buyer_total_cents : o.total_cents)"></strong>
        </div>
        <ol class="track" x-show="o.status !== 'cancelled'" x-bind:aria-label="$store.i.t('orders.progress')">
          <template x-for="(s, i) in steps" x-bind:key="s">
            <li x-bind:class="{ done: i <= stepIndex(o.status), now: s === o.status }" x-text="stepTitle(s)"></li>
          </template>
        </ol>
        <div class="row wrap">
          <span class="muted small meta" x-text="$store.i.t('pay.' + o.payment_method) + ' · ' + o.created_at"></span>
          <button type="button" class="btn ghost sm" x-on:click="open(o.id)" x-text="$store.i.t('orders.details')"></button>
          <button type="button" class="btn buy sm" x-show="o.my_role === 'buyer'" x-bind:disabled="busy" x-on:click="reorder(o.id)">
            <svg class="ico sm"><use href="#i-repeat"/></svg><span x-text="$store.i.t('orders.reorder')"></span>
          </button>
          <template x-for="a in actions(o.status, o.my_role)" x-bind:key="a">
            <button type="button" class="btn sm" x-bind:class="a === 'cancelled' ? 'danger' : 'pri'" x-bind:disabled="busy" x-on:click="act(o.id, a)" x-text="$store.i.t('act.' + a)"></button>
          </template>
        </div>
      </article>
    </template>
  </div>

  {{-- order detail --}}
  <div class="scrim" x-show="detail" x-cloak x-on:click.self="detail = null" x-on:keydown.escape.window="if (!$store.app.ask) { detail = null }">
    <aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="order-title">
      <template x-if="detail">
        <div style="display:contents">
          <div class="dh">
            <h3 id="order-title" x-text="$store.i.t('orders.order') + ' #' + detail.id"></h3><span class="sp"></span>
            <span class="pill" x-bind:class="'st-' + detail.status" x-text="$store.i.t('status.' + detail.status)"></span>
            <button type="button" class="icon-btn" x-on:click="detail = null" x-bind:aria-label="$store.i.t('common.close')"><svg class="ico"><use href="#i-x"/></svg></button>
          </div>
          <div class="db">
            <ol class="track" x-show="detail.status !== 'cancelled'">
              <template x-for="(s, i) in steps" x-bind:key="s">
                <li x-bind:class="{ done: i <= stepIndex(detail.status), now: s === detail.status }"><span x-text="stepTitle(s)"></span><small x-text="when(s)"></small></li>
              </template>
            </ol>
            <p class="alert err" x-show="detail.status === 'cancelled'" x-text="$store.i.t('status.cancelled')"></p>

            {{-- who is bringing it --}}
            <div class="panel row" x-show="detail.driver_name">
              <svg class="ico lg" style="color:var(--blue)"><use href="#i-truck"/></svg>
              <div class="grow"><small class="muted" x-text="$store.i.t('track.driver')"></small><strong style="display:block" x-text="detail.driver_name"></strong></div>
              <a class="btn sm" x-bind:href="'tel:' + (detail.driver_phone || '').replace(/[ -]/g, '')"><svg class="ico sm"><use href="#i-phone"/></svg><span x-text="detail.driver_phone"></span></a>
            </div>

            {{-- seller: set / change the driver --}}
            <form class="stack" x-show="detail.role === 'seller' && detail.status !== 'delivered' && detail.status !== 'cancelled'" x-on:submit.prevent="setDriver(detail.id)">
              <h3 x-text="detail.driver_name ? $store.i.t('track.change_driver') : $store.i.t('track.add_driver')"></h3>
              <div class="grid cols-2">
                <label class="field"><span x-text="$store.i.t('track.driver_name')"></span><input type="text" maxlength="60" x-model="driver.name" autocomplete="off"></label>
                <label class="field"><span x-text="$store.i.t('cart.phone')"></span><input type="tel" inputmode="tel" maxlength="24" x-model="driver.phone" placeholder="+252 61 234 5678" autocomplete="off"></label>
              </div>
              <div><button type="submit" class="btn pri" x-bind:disabled="busy" x-text="$store.i.t('common.save')"></button></div>
            </form>

            <dl class="facts">
              <div><dt x-text="$store.i.t('orders.buyer')"></dt><dd x-text="detail.buyer_name"></dd></div>
              <div><dt x-text="$store.i.t('orders.seller')"></dt><dd x-text="detail.seller_name"></dd></div>
              <div><dt x-text="$store.i.t('cart.pay')"></dt><dd x-text="$store.i.t('pay.' + detail.payment_method)"></dd></div>
              <div x-show="detail.payment_method === 'credit'"><dt x-text="$store.i.t('orders.due')"></dt>
                <dd><span x-text="detail.due_date"></span>
                  <span class="pill ok" x-show="detail.paid_at" x-text="$store.i.t('orders.paid')"></span>
                  <span class="pill bad" x-show="!detail.paid_at && detail.status !== 'cancelled' && detail.due_date < today" x-text="$store.i.t('credit.overdue')"></span></dd>
              </div>
              <div x-show="detail.money && detail.money.status !== 'unrecorded'"><dt x-text="$store.i.t('fin.money')"></dt>
                <dd><span class="pill" x-bind:class="detail.money ? 'fin-' + detail.money.status : ''" x-text="detail.money ? $store.i.t('fin.party_' + detail.money.status) : ''"></span>
                  <small class="muted" style="display:block" x-show="detail.role === 'seller' && detail.money && detail.money.status === 'settled'"
                         x-text="detail.money ? $store.i.t('fin.you_got', { amount: $store.i.money(detail.money.recorded_settlement_cents), fee: $store.i.money(detail.money.commission_cents) }) : ''"></small>
                  <small class="muted" style="display:block" x-show="detail.role === 'buyer' && detail.money && detail.money.status === 'refunded'"
                         x-text="detail.money ? $store.i.t('fin.refund_to_you', { amount: $store.i.money(detail.money.recorded_refund_cents) }) : ''"></small></dd>
              </div>
              <div x-show="detail.delivery_address"><dt x-text="$store.i.t('cart.address')"></dt><dd x-text="detail.delivery_address"></dd></div>
              <div x-show="detail.delivery_phone"><dt x-text="$store.i.t('cart.phone')"></dt><dd><a x-bind:href="'tel:' + (detail.delivery_phone || '').replace(/[ -]/g, '')" x-text="detail.delivery_phone"></a></dd></div>
              <div><dt x-text="$store.i.t('orders.placed_at')"></dt><dd x-text="detail.created_at"></dd></div>
            </dl>

            <div class="tbl-wrap">
              <table class="tbl stack-sm">
                <thead><tr>
                  <th x-text="$store.i.t('inv.medicine')"></th><th x-text="$store.i.t('inv.batch')"></th><th x-text="$store.i.t('inv.expiry')"></th>
                  <th class="num" x-text="$store.i.t('orders.qty')"></th><th class="num" x-text="$store.i.t('orders.line')"></th>
                </tr></thead>
                <tbody>
                  <template x-for="(it, n) in detail.items" x-bind:key="n">
                    <tr><td x-text="it.name"></td><td x-text="it.batch_no"></td><td x-text="it.expiry_date"></td>
                      <td class="num" x-text="it.qty"></td><td class="num" x-text="$store.i.money(it.qty * it.unit_price_cents)"></td></tr>
                  </template>
                </tbody>
              </table>
            </div>
            <template x-if="detail.fees && detail.fees.locked">
              <div class="fee-lines">
                <div class="row between"><span x-text="$store.i.t('fee.goods')"></span><span x-text="$store.i.money(detail.fees.subtotal_cents)"></span></div>
                <div class="row between" x-show="detail.fees.app_fee_cents > 0 || detail.fees.app_fee_exemption"><span x-text="$store.i.t('fee.app_fee')"></span>
                  <span x-text="detail.fees.app_fee_exemption ? $store.i.t('fee.free') : $store.i.money(detail.fees.app_fee_cents)"></span></div>
                <template x-if="detail.role === 'seller'">
                  <div class="stack tight">
                    <div class="row between"><span x-text="$store.i.t('fee.commission')"></span><span x-text="'− ' + $store.i.money(detail.fees.commission_cents)"></span></div>
                    <div class="row between"><b x-text="$store.i.t('fee.payout')"></b><b x-text="$store.i.money(detail.fees.seller_payout_cents)"></b></div>
                    <small class="muted" x-show="detail.payment_method !== 'mobile_money' && (detail.fees.commission_cents + detail.fees.app_fee_cents) > 0"
                           x-text="$store.i.t('fee.owe_note', { amount: $store.i.money(detail.fees.commission_cents + detail.fees.app_fee_cents) })"></small>
                  </div>
                </template>
              </div>
            </template>
            <div class="row between"><span x-text="detail.role === 'seller' ? $store.i.t('fee.buyer_pays') : $store.i.t('cart.total')"></span>
              <strong class="price lg" x-text="$store.i.money(detail.fees ? detail.fees.buyer_total_cents : detail.total_cents)"></strong></div>
          </div>
          <div class="df">
            <button type="button" class="btn pri block" x-show="detail.role === 'seller' && detail.payment_method === 'credit' && !detail.paid_at && detail.status !== 'cancelled'" x-bind:disabled="busy" x-on:click="markPaid(detail.id)">
              <svg class="ico"><use href="#i-check"/></svg><span x-text="$store.i.t('orders.mark_paid')"></span>
            </button>
            <button type="button" class="btn buy block" x-show="detail.role === 'buyer'" x-bind:disabled="busy" x-on:click="reorder(detail.id)">
              <svg class="ico"><use href="#i-repeat"/></svg><span x-text="$store.i.t('orders.reorder')"></span>
            </button>
            <div class="row wrap" x-show="actions(detail.status, detail.role).length">
              <template x-for="a in actions(detail.status, detail.role)" x-bind:key="a">
                <button type="button" class="btn grow" x-bind:class="a === 'cancelled' ? 'danger' : 'pri'" x-bind:disabled="busy" x-on:click="act(detail.id, a)" x-text="$store.i.t('act.' + a)"></button>
              </template>
            </div>
          </div>
        </div>
      </template>
    </aside>
  </div>
</div>
