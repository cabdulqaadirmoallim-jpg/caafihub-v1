{{-- Buying: search listings the API allows this org to buy from, cart, checkout. Used by customer, pharmacy, clinic and (V2) wholesaler. --}}
<div class="stack" x-data="shop()" x-on:ch-reorder.window="reorder($event.detail)" x-on:ch-credit.window="loadCredit()">
  <div class="search-row">
    <label class="searchbar card grow">
      <svg class="ico"><use href="#i-search"/></svg>
      <input type="search" x-model="q" x-on:input.debounce.350ms="search()" x-bind:placeholder="$store.i.t('shop.search_ph')">
    </label>
    <label class="searchbar card area">
      <svg class="ico"><use href="#i-pin"/></svg>
      <input type="search" maxlength="60" x-model="area" x-on:input.debounce.350ms="search()" x-bind:placeholder="$store.i.t('shop.area_ph')" x-bind:aria-label="$store.i.t('shop.area_ph')">
    </label>
  </div>

  <p class="center muted" x-show="loading" x-text="$store.i.t('common.loading')"></p>
  <div class="empty card" x-show="!loading && results.length === 0" x-cloak>
    <svg class="ico xl"><use href="#i-pill"/></svg>
    <p x-text="$store.i.t('shop.empty')"></p>
  </div>

  <div class="grid cols-3">
    <template x-for="l in results" x-bind:key="l.id">
      <article class="card item" x-bind:class="{ locked: rxLocked(l) }">
        <header class="row between">
          <h3 x-text="l.name + (l.strength ? ' · ' + l.strength : '')"></h3>
          <span class="badge rx" x-show="l.requires_prescription">Rx</span>
        </header>
        <p class="muted small" x-text="[l.generic_name, l.form].filter(Boolean).join(' · ')"></p>
        <p class="seller small">
          <svg class="ico sm"><use href="#i-store"/></svg>
          <span x-text="l.seller_name"></span>
          <span class="badge" x-text="$store.i.t('type.' + l.seller_type)"></span>
        </p>
        <p class="muted small place" x-show="place(l)"><svg class="ico sm"><use href="#i-pin"/></svg> <span x-text="place(l)"></span></p>
        <div class="row between">
          <strong class="price" x-text="$store.i.money(l.unit_price_cents)"></strong>
          <span class="muted small" x-text="$store.i.t('shop.stock', { n: l.available })"></span>
        </div>
        <p class="muted small" x-show="l.min_order_qty > 1" x-text="$store.i.t('shop.moq', { n: l.min_order_qty })"></p>
        <p class="warn small" x-show="rxLocked(l)"><svg class="ico sm"><use href="#i-lock"/></svg> <span x-text="$store.i.t('shop.rx_locked')"></span></p>
        <button type="button" class="btn primary block" x-bind:disabled="rxLocked(l)" x-on:click="add(l)">
          <svg class="ico"><use href="#i-cart"/></svg><span x-text="$store.i.t('shop.add')"></span>
        </button>
      </article>
    </template>
  </div>

  {{-- floating cart button --}}
  <button type="button" class="fab" x-show="count > 0" x-cloak x-on:click="cartOpen = true" x-bind:aria-label="$store.i.t('cart.title')">
    <svg class="ico"><use href="#i-cart"/></svg>
    <span class="fab-count" x-text="count"></span>
    <span class="fab-total" x-text="$store.i.money(total)"></span>
  </button>

  {{-- cart drawer --}}
  <div class="overlay" x-show="cartOpen" x-cloak x-transition.opacity x-on:click.self="cartOpen = false" x-on:keydown.escape.window="cartOpen = false">
    <aside class="sheet" role="dialog" aria-modal="true">
      <header class="row between">
        <h2 x-text="$store.i.t('cart.title')"></h2>
        <button type="button" class="icon-btn" x-on:click="cartOpen = false" x-bind:aria-label="$store.i.t('common.close')"><svg class="ico"><use href="#i-x"/></svg></button>
      </header>
      <p class="muted small"><span x-text="$store.i.t('cart.from')"></span> <strong x-text="seller"></strong></p>

      <ul class="lines">
        <template x-for="ln in lines" x-bind:key="ln.listing_id">
          <li>
            <div class="grow">
              <strong x-text="ln.name + (ln.strength ? ' · ' + ln.strength : '')"></strong>
              <div class="muted small" x-text="$store.i.money(ln.unit_price_cents) + ' × ' + ln.qty"></div>
            </div>
            <div class="stepper">
              <button type="button" x-on:click="step(ln.listing_id, -1, ln.qty)" x-bind:disabled="ln.qty <= 1" aria-label="-"><svg class="ico sm"><use href="#i-minus"/></svg></button>
              <input type="number" min="1" x-bind:max="ln.available" x-bind:value="ln.qty" x-on:change="setQty(ln.listing_id, $event.target.value)">
              <button type="button" x-on:click="step(ln.listing_id, 1, ln.qty)" x-bind:disabled="ln.qty >= ln.available" aria-label="+"><svg class="ico sm"><use href="#i-plus"/></svg></button>
            </div>
            <strong class="line-total" x-text="$store.i.money(ln.qty * ln.unit_price_cents)"></strong>
            <button type="button" class="icon-btn" x-on:click="remove(ln.listing_id)" x-bind:aria-label="$store.i.t('common.remove')"><svg class="ico sm"><use href="#i-x"/></svg></button>
          </li>
        </template>
      </ul>

      <template x-for="p in problems" x-bind:key="p.listing_id + p.code">
        <p class="alert err small" x-text="problemText(p)"></p>
      </template>

      <fieldset class="pay">
        <legend x-text="$store.i.t('cart.delivery')"></legend>
        <label class="field">
          <span x-text="$store.i.t('cart.address')"></span>
          <textarea class="input" rows="2" maxlength="300" x-model="address" x-bind:placeholder="$store.i.t('cart.address_ph')" autocomplete="street-address"></textarea>
        </label>
        <label class="field">
          <span x-text="$store.i.t('cart.phone')"></span>
          <input class="input" type="tel" inputmode="tel" maxlength="24" x-model="phone" placeholder="+252 61 234 5678" autocomplete="tel">
        </label>
        <small class="muted" x-show="!deliveryReady" x-text="$store.i.t('cart.need_delivery')"></small>
      </fieldset>

      <fieldset class="pay">
        <legend x-text="$store.i.t('cart.pay')"></legend>
        <label class="radio"><input type="radio" value="cod" x-model="pay"><span x-text="$store.i.t('pay.cod')"></span></label>
        <label class="radio"><input type="radio" value="mobile_money" x-model="pay"><span x-text="$store.i.t('pay.mobile_money')"></span></label>
        <template x-if="creditLine">
          <label class="radio">
            <input type="radio" value="credit" x-model="pay" x-bind:disabled="!creditOk">
            <span>
              <span x-text="$store.i.t('pay.credit')"></span>
              <small class="muted block" x-text="$store.i.t('cart.credit_info', { amount: $store.i.money(creditLine.available_cents), n: creditLine.terms_days })"></small>
              <small class="warn block" x-show="!creditOk" x-text="creditLine.overdue_cents > 0 ? $store.i.t('cart.credit_overdue') : $store.i.t('cart.credit_short')"></small>
            </span>
          </label>
        </template>
        <small class="muted" x-text="$store.i.t('cart.pay_note')"></small>
      </fieldset>

      <footer class="row between total-row">
        <span x-text="$store.i.t('cart.total')"></span>
        <strong class="price lg" x-text="$store.i.money(total)"></strong>
      </footer>
      <button type="button" class="btn primary lg block" x-on:click="checkout()" x-bind:disabled="placing || problems.length > 0 || lines.length === 0 || !deliveryReady || (pay === 'credit' && !creditOk)">
        <span x-text="placing ? $store.i.t('common.loading') : $store.i.t('cart.place')"></span>
      </button>
    </aside>
  </div>
</div>
