{{-- Business buying ("Buy stock"): the same medicine from every supplier this business may buy from, side by side.
     Used by pharmacy, clinic and (when the trade map allows) wholesaler/distributor. Customers use the storefront instead. --}}
<div class="stack" x-data="shop()" x-on:ch-reorder.window="reorder($event.detail)" x-on:ch-search.window="q = $event.detail; go('buy'); search()" x-on:ch-credit.window="loadCredit()">
  <div class="head">
    <div>
      <h2 x-text="$store.i.t('buy.title')"></h2>
      <p class="muted" x-text="$store.i.t('buy.help')"></p>
    </div>
    <button type="button" class="btn buy" x-on:click="cartOpen = true">
      <svg class="ico"><use href="#i-cart"/></svg><span x-text="$store.i.t('cart.title') + ' · ' + count"></span>
    </button>
  </div>

  <div class="row wrap">
    <form class="search bordered grow" role="search" x-on:submit.prevent="search()" style="flex:2 1 280px">
      <input type="search" x-model="q" x-on:input.debounce.350ms="search()" x-bind:placeholder="$store.i.t('shop.search_ph')" x-bind:aria-label="$store.i.t('store.search')">
      <button type="submit" x-text="$store.i.t('buy.compare')"></button>
    </form>
    <label class="search bordered" style="flex:1 1 200px">
      <input type="search" maxlength="60" x-model="area" x-on:input.debounce.350ms="search()" x-bind:placeholder="$store.i.t('shop.area_ph')" x-bind:aria-label="$store.i.t('shop.area_ph')">
    </label>
  </div>

  <p class="center muted" x-show="loading" x-text="$store.i.t('common.loading')"></p>
  <div class="empty panel" x-show="!loading && compare.length === 0" x-cloak>
    <svg class="ico xl"><use href="#i-store"/></svg>
    <p x-text="$store.i.t('shop.empty')"></p>
  </div>

  <template x-for="g in compare" x-bind:key="g.medicine_id">
    <section class="panel">
      <div class="cmp-head">
        <span class="art s64"><svg class="pack" width="52" height="52" x-bind:style="$store.pk.style(g.medicine_id)"><use x-bind:href="$store.pk.kind(g.form)"/></svg></span>
        <div class="grow">
          <h3 x-text="g.name + (g.strength ? ' ' + g.strength : '')"></h3>
          <div class="muted small">
            <span x-text="[g.generic_name, g.form].filter(Boolean).join(' · ')"></span>
            <span class="pill bad" x-show="g.requires_prescription" x-text="$store.i.t('store.rx')"></span>
          </div>
        </div>
        <span class="muted small" x-text="$store.i.t('buy.suppliers', { n: g.offers.length })"></span>
      </div>
      <div class="tbl-wrap">
        <table class="tbl stack-sm">
          <thead><tr>
            <th x-text="$store.i.t('buy.supplier')"></th><th class="num" x-text="$store.i.t('inv.price')"></th>
            <th class="num" x-text="$store.i.t('inv.moq')"></th><th class="num" x-text="$store.i.t('buy.available')"></th>
            <th x-text="$store.i.t('cart.pay')"></th><th></th>
          </tr></thead>
          <tbody>
            <template x-for="(l, i) in g.offers" x-bind:key="l.id">
              <tr>
                <td><strong x-text="l.seller_name"></strong>
                  <div class="tiny muted"><span class="verified">✓</span> <span x-text="$store.i.t('type.' + l.seller_type)"></span><span x-show="place(l)" x-text="' · ' + place(l)"></span></div></td>
                <td class="num"><span class="price" x-text="$store.i.money(l.unit_price_cents)"></span>
                  <span class="pill ok" x-show="i === 0 && g.offers.length > 1" x-text="$store.i.t('buy.lowest')"></span></td>
                <td class="num" x-text="l.min_order_qty"></td>
                <td class="num" x-text="l.available"></td>
                <td><span class="pill info" x-show="creditFrom(l.seller_org_id)" x-text="$store.i.t('buy.pay_later', { n: creditFrom(l.seller_org_id) ? creditFrom(l.seller_org_id).terms_days : 0 })"></span>
                  <span class="small" x-show="!creditFrom(l.seller_org_id)" x-text="$store.i.t('buy.cash_mm')"></span></td>
                <td class="num"><button type="button" class="btn buy sm" x-bind:disabled="rxLocked(l)" x-on:click="add(l)" x-text="l.min_order_qty > 1 ? $store.i.t('buy.add_n', { n: l.min_order_qty }) : $store.i.t('shop.add')"></button></td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>
    </section>
  </template>

  @include('partials.cart')
</div>
