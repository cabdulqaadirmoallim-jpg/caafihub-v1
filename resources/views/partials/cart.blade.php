{{-- Cart drawer + checkout. Lives inside a shop() scope (storefront or business "buy stock"). --}}
<div class="scrim" x-show="cartOpen" x-cloak x-on:click.self="cartOpen = false" x-on:keydown.escape.window="if (!$store.app.ask) { cartOpen = false }">
  <aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="cart-title">
    <div class="dh">
      <h3 id="cart-title" x-text="$store.i.t('cart.title')"></h3><span class="sp"></span>
      <button type="button" class="icon-btn" x-on:click="cartOpen = false" x-bind:aria-label="$store.i.t('common.close')"><svg class="ico"><use href="#i-x"/></svg></button>
    </div>
    <div class="db">
      <div class="empty" x-show="!lines.length">
        <svg class="ico xl"><use href="#i-cart"/></svg>
        <p x-text="$store.i.t('cart.empty')"></p>
      </div>
      <p class="muted small" x-show="lines.length"><span x-text="$store.i.t('cart.from')"></span> <strong style="color:var(--ink)" x-text="seller"></strong></p>
      <template x-for="ln in lines" x-bind:key="ln.listing_id">
        <div class="line">
          <span class="art s56"><svg class="pack" width="42" height="42" x-bind:style="$store.pk.style(ln.listing_id)"><use x-bind:href="$store.pk.kind(ln.form)"/></svg></span>
          <div>
            <strong x-text="ln.name + (ln.strength ? ' ' + ln.strength : '')"></strong>
            <div class="muted tiny" x-text="$store.i.money(ln.unit_price_cents) + ' ' + $store.i.t('shop.each')"></div>
            <button type="button" class="btn ghost sm" style="margin-top:6px;min-height:30px;padding:2px 10px" x-on:click="remove(ln.listing_id)" x-text="$store.i.t('common.remove')"></button>
          </div>
          <div class="stack tight" style="justify-items:end;align-items:flex-end">
            <div class="qty">
              <button type="button" x-on:click="step(ln.listing_id, -1, ln.qty)" x-bind:disabled="ln.qty <= 1" x-bind:aria-label="$store.i.t('cart.less')"><svg class="ico sm"><use href="#i-minus"/></svg></button>
              <input type="number" min="1" x-bind:max="ln.available" x-bind:value="ln.qty" x-on:change="setQty(ln.listing_id, $event.target.value, $event.target)" x-bind:aria-label="$store.i.t('orders.qty')">
              <button type="button" x-on:click="step(ln.listing_id, 1, ln.qty)" x-bind:disabled="ln.qty >= ln.available" x-bind:aria-label="$store.i.t('cart.more')"><svg class="ico sm"><use href="#i-plus"/></svg></button>
            </div>
            <strong class="price" x-text="$store.i.money(ln.qty * ln.unit_price_cents)"></strong>
          </div>
        </div>
      </template>

      <template x-for="p in problems" x-bind:key="p.listing_id + p.code">
        <p class="alert err small" x-text="problemText(p)"></p>
      </template>

      <div class="stack" x-show="lines.length">
        <h3 x-text="$store.i.t('cart.delivery')"></h3>
        <label class="field"><span x-text="$store.i.t('cart.address')"></span>
          <textarea rows="2" maxlength="300" x-model="address" x-bind:placeholder="$store.i.t('cart.address_ph')" autocomplete="street-address"></textarea></label>
        <label class="field"><span x-text="$store.i.t('cart.phone')"></span>
          <input type="tel" inputmode="tel" maxlength="24" x-model="phone" placeholder="+252 61 234 5678" autocomplete="tel"></label>

        <h3 x-text="$store.i.t('cart.how_pay')"></h3>
        <label class="opt" x-bind:class="{ on: pay === 'cod' }"><input type="radio" value="cod" x-model="pay">
          <span><b x-text="$store.i.t('pay.cod')"></b><br><span class="muted small" x-text="$store.i.t('cart.cod_d')"></span></span></label>
        <label class="opt" x-bind:class="{ on: pay === 'mobile_money' }"><input type="radio" value="mobile_money" x-model="pay">
          <span><b x-text="$store.i.t('pay.mobile_money')"></b><br><span class="muted small" x-text="$store.i.t('cart.mm_d')"></span></span></label>
        <template x-if="creditLine">
          <label class="opt" x-bind:class="{ on: pay === 'credit', off: !creditOk }"><input type="radio" value="credit" x-model="pay" x-bind:disabled="!creditOk">
            <span><b x-text="$store.i.t('pay.credit')"></b><br>
              <span class="muted small" x-text="$store.i.t('cart.credit_info', { amount: $store.i.money(creditLine.available_cents), n: creditLine.terms_days })"></span>
              <span class="warn-t small" style="display:block" x-show="!creditOk" x-text="creditLine.overdue_cents > 0 ? $store.i.t('cart.credit_overdue') : $store.i.t('cart.credit_short')"></span></span></label>
        </template>
        <p class="muted small" x-text="$store.i.t('cart.pay_note')"></p>
      </div>
    </div>
    <div class="df" x-show="lines.length">
      <template x-if="quote && (quote.app_fee_cents > 0 || quote.app_fee_exemption)">
        <div class="fee-lines">
          <div class="row between"><span x-text="$store.i.t('fee.goods')"></span><span x-text="$store.i.money(quote.subtotal_cents)"></span></div>
          <div class="row between"><span x-text="$store.i.t('fee.app_fee')"></span>
            <span x-text="quote.app_fee_exemption ? $store.i.t('fee.free') : $store.i.money(quote.app_fee_cents)"></span></div>
          <small class="muted" x-show="quote.app_fee_exemption" x-text="quote.app_fee_exemption ? $store.i.t('fee.why_' + quote.app_fee_exemption) : ''"></small>
        </div>
      </template>
      <div class="row between"><span x-text="$store.i.t('cart.total')"></span><strong class="price lg" x-text="$store.i.money(payTotal)"></strong></div>
      <small class="muted" x-show="!deliveryReady" x-text="$store.i.t('cart.need_delivery')"></small>
      <button type="button" class="btn buy lg block" x-on:click="checkout()" x-bind:disabled="placing || problems.length > 0 || lines.length === 0 || !deliveryReady || (pay === 'credit' && !creditOk)">
        <span x-text="placing ? $store.i.t('common.loading') : $store.i.t('cart.place')"></span>
      </button>
    </div>
  </aside>
</div>
