{{-- Buying: search listings the API allows this org to buy from, cart, checkout. Used by customer (storefront), pharmacy, clinic and (V2) wholesaler. --}}
<div class="stack" x-data="shop()" x-on:ch-search.window="q = $event.detail; search()" x-on:ch-cart-open.window="cartOpen = true">

  {{-- storefront banner (customer only) --}}
  <section class="promo" x-show="buyerType === 'customer' && !q.trim()" x-cloak>
    <h2 x-text="$store.i.t('shop.hero_title')"></h2>
    <p x-text="$store.i.t('shop.hero_sub')"></p>
    <div class="promo-tags">
      <span><svg class="ico"><use href="#i-badge"/></svg><span x-text="$store.i.t('shop.t_verified')"></span></span>
      <span><svg class="ico"><use href="#i-shield"/></svg><span x-text="$store.i.t('shop.t_rx')"></span></span>
      <span><svg class="ico"><use href="#i-truck"/></svg><span x-text="$store.i.t('shop.t_cod')"></span></span>
    </div>
  </section>

  <label class="searchbar-inpage card row">
    <svg class="ico"><use href="#i-search"/></svg>
    <input type="search" x-model="q" x-on:input.debounce.350ms="search()" x-bind:placeholder="$store.i.t('shop.search_ph')">
  </label>

  <div class="quick">
    <span x-text="$store.i.t('shop.quick')"></span>
    <template x-for="w in quickTerms" x-bind:key="w">
      <button type="button" class="pill" x-bind:class="{ on: q.trim().toLowerCase() === w.toLowerCase() }" x-on:click="q = (q.trim().toLowerCase() === w.toLowerCase() ? '' : w); search()" x-text="w"></button>
    </template>
  </div>

  <div class="res-head" x-show="!loading" x-cloak>
    <h2 x-text="$store.i.t('shop.results', { n: results.length })"></h2>
    <span class="muted small" x-show="q.trim()" x-text="$store.i.t('shop.results_for', { q: q.trim() })"></span>
  </div>
  <p class="center muted" x-show="loading" x-text="$store.i.t('common.loading')"></p>
  <div class="empty card" x-show="!loading && results.length === 0" x-cloak>
    <svg class="ico xl"><use href="#i-pill"/></svg>
    <p x-text="$store.i.t('shop.empty')"></p>
  </div>

  <div class="products">
    <template x-for="l in results" x-bind:key="l.id">
      <article class="pcard" x-bind:class="{ locked: rxLocked(l) }">
        <div class="pcard-visual" x-bind:class="'tint-' + (l.medicine_id % 4)">
          <svg class="ico"><use x-bind:href="'#i-' + formIcon(l)"/></svg>
          <span class="str" x-show="l.strength" x-text="l.strength"></span>
          <span class="rxtag" x-show="l.requires_prescription">Rx</span>
        </div>
        <div class="pcard-body">
          <h3 class="pname" x-text="l.name"></h3>
          <p class="pgen" x-text="[l.generic_name, l.form].filter(Boolean).join(' · ')"></p>
          <div class="pprice" x-bind:aria-label="$store.i.money(l.unit_price_cents)">
            <span class="sym" x-text="price(l.unit_price_cents).sym"></span><span class="whole" x-text="price(l.unit_price_cents).whole"></span><span class="frac" x-text="price(l.unit_price_cents).frac"></span>
          </div>
          <p class="stock" x-bind:class="{ low: l.available <= 10 }">
            <svg class="ico sm"><use x-bind:href="l.available <= 10 ? '#i-alert' : '#i-check'"/></svg>
            <span x-text="l.available <= 10 ? $store.i.t('shop.low', { n: l.available }) : $store.i.t('shop.in_stock')"></span>
          </p>
          <p class="sold"><svg class="ico sm"><use href="#i-badge"/></svg><span><span x-text="$store.i.t('shop.sold_by')"></span> <strong x-text="l.seller_name"></strong></span></p>
          <p class="muted small" x-show="l.min_order_qty > 1" x-text="$store.i.t('shop.moq', { n: l.min_order_qty })"></p>
          <p class="lockline" x-show="rxLocked(l)"><svg class="ico sm"><use href="#i-lock"/></svg> <span x-text="$store.i.t('shop.rx_locked')"></span></p>
          <button type="button" class="btn cart block" x-bind:disabled="rxLocked(l)" x-on:click="add(l)">
            <svg class="ico"><use href="#i-cart"/></svg><span x-text="$store.i.t('shop.add')"></span>
          </button>
        </div>
      </article>
    </template>
  </div>

  {{-- floating cart button (business roles; the customer storefront uses the header cart) --}}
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

      <div class="empty" x-show="lines.length === 0" x-cloak>
        <svg class="ico xl"><use href="#i-cart"/></svg>
        <p x-text="$store.i.t('cart.empty')"></p>
        <button type="button" class="btn cart" x-on:click="cartOpen = false" x-text="$store.i.t('cart.keep')"></button>
      </div>

      <template x-if="lines.length > 0">
        <div class="stack">
          <p class="notice"><svg class="ico"><use href="#i-badge"/></svg><span><span x-text="$store.i.t('cart.from')"></span> <strong x-text="seller"></strong></span></p>

          <ul class="lines">
            <template x-for="ln in lines" x-bind:key="ln.listing_id">
              <li>
                <span class="line-ico" x-bind:class="'tint-' + (ln.listing_id % 4)"><svg class="ico"><use href="#i-pill"/></svg></span>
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
            <legend x-text="$store.i.t('cart.pay')"></legend>
            <label class="pay-opt"><input type="radio" value="cod" x-model="pay"><svg class="ico"><use href="#i-truck"/></svg><span x-text="$store.i.t('pay.cod')"></span></label>
            <label class="pay-opt"><input type="radio" value="mobile_money" x-model="pay"><svg class="ico"><use href="#i-bag"/></svg><span x-text="$store.i.t('pay.mobile_money')"></span></label>
            <small class="muted" x-text="$store.i.t('cart.pay_note')"></small>
          </fieldset>

          <div class="sheet-foot">
            <div class="row between"><span x-text="$store.i.t('cart.total')"></span><span class="pprice lg"><span class="sym" x-text="price(total).sym"></span><span class="whole" x-text="price(total).whole"></span><span class="frac" x-text="price(total).frac"></span></span></div>
            <button type="button" class="btn cart lg block" x-on:click="checkout()" x-bind:disabled="placing || problems.length > 0 || lines.length === 0">
              <span x-text="placing ? $store.i.t('common.loading') : $store.i.t('cart.place')"></span>
            </button>
          </div>
        </div>
      </template>
    </aside>
  </div>
</div>
