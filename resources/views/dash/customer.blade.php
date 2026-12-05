@extends('layouts.store', [
  'tabs' => [
    ['id' => 'shop',   'icon' => 'search'],
    ['id' => 'orders', 'icon' => 'receipt'],
  ],
])

@section('panels')
  <section x-show="tab === 'shop'">
    <nav class="chips" x-bind:aria-label="$store.i.t('store.filters')">
      <button type="button" class="chip" x-bind:class="{ on: form === 'all' }" x-on:click="form = 'all'" x-text="$store.i.t('store.all')"></button>
      <template x-for="f in forms" x-bind:key="f">
        <button type="button" class="chip" x-bind:class="{ on: form === f }" x-on:click="form = f" x-text="$store.i.t('form.' + f)"></button>
      </template>
      <button type="button" class="chip" x-bind:class="{ on: otcOnly }" x-bind:aria-pressed="otcOnly ? 'true' : 'false'" x-on:click="otcOnly = !otcOnly" x-text="$store.i.t('store.otc')"></button>
    </nav>

    <div class="hero" x-show="!q.trim()">
      <div>
        <h1 x-text="$store.i.t('store.hero')"></h1>
        <p class="lead" x-text="$store.i.t('store.hero_d')"></p>
        <div class="again" x-show="lastOrder" x-cloak>
          <span class="art s56"><svg class="ico lg" style="color:var(--blue)"><use href="#i-repeat"/></svg></span>
          <div class="grow">
            <b x-text="$store.i.t('store.buy_again')"></b>
            <div class="muted small" x-text="lastOrder ? ('#' + lastOrder.id + ' · ' + lastOrder.seller_name) : ''"></div>
          </div>
          <button type="button" class="btn buy sm" x-on:click="buyAgain()" x-text="$store.i.t('orders.reorder')"></button>
        </div>
      </div>
      <div class="shelf" aria-hidden="true">
        <svg class="pack" width="110" height="110" style="--pc:hsl(275 68% 46%);--pl:hsl(275 80% 88%)"><use href="#pk-syrup"/></svg>
        <svg class="pack" width="140" height="140" style="--pc:hsl(205 68% 46%);--pl:hsl(205 80% 88%)"><use href="#pk-tablet"/></svg>
        <svg class="pack" width="122" height="122" style="--pc:hsl(350 68% 46%);--pl:hsl(350 80% 88%)"><use href="#pk-capsule"/></svg>
        <svg class="pack" width="100" height="100" style="--pc:hsl(28 68% 46%);--pl:hsl(28 80% 88%)"><use href="#pk-sachet"/></svg>
      </div>
    </div>

    <div class="wrapx stack">
      <div class="row between wrap">
        <h2 x-text="q.trim() ? $store.i.t('store.results', { q: q.trim() }) : (area ? $store.i.t('store.near', { area: area }) : $store.i.t('store.popular'))"></h2>
        <span class="muted" x-show="!loading" x-text="$store.i.t('store.count', { n: shown.length })"></span>
      </div>
      <p class="center muted" x-show="loading" x-text="$store.i.t('common.loading')"></p>
      <div class="empty panel" x-show="!loading && shown.length === 0" x-cloak>
        <svg class="ico xl"><use href="#i-pill"/></svg>
        <p x-text="q.trim() ? $store.i.t('store.none_q', { q: q.trim() }) : $store.i.t('shop.empty')"></p>
      </div>
      <div class="pgrid">
        <template x-for="l in shown" x-bind:key="l.id">
          <article class="pcard">
            <div class="art">
              <span class="pill bad" x-show="l.requires_prescription" x-text="$store.i.t('store.rx')"></span>
              <svg class="pack" width="96" height="96" x-bind:style="$store.pk.style(l.medicine_id)"><use x-bind:href="$store.pk.kind(l.form)"/></svg>
            </div>
            <div class="b">
              <h3 x-text="l.name + (l.strength ? ' ' + l.strength : '')"></h3>
              <div class="muted small" x-text="[l.generic_name, l.form].filter(Boolean).join(' · ')"></div>
              <div class="row" style="gap:6px;align-items:baseline"><span class="price" style="font-size:20px" x-text="$store.i.money(l.unit_price_cents)"></span><span class="muted tiny" x-text="$store.i.t('shop.each')"></span></div>
              <div class="tiny"><span class="verified">✓ <span x-text="$store.i.t('land.trust')"></span></span> <span x-text="l.seller_name + (place(l) ? ' · ' + place(l) : '')"></span></div>
              <div class="muted tiny" x-show="!rxLocked(l)" x-text="$store.i.t('shop.stock', { n: l.available })"></div>
              <button type="button" class="btn" x-show="rxLocked(l) && !rxOn" disabled x-text="$store.i.t('store.rx_btn')"></button>
              <button type="button" class="btn pri" x-show="rxLocked(l) && rxOn" x-on:click="rxStart(l)">
                <svg class="ico"><use href="#i-receipt"/></svg><span x-text="$store.i.t('rx.send')"></span>
              </button>
              <button type="button" class="btn buy" x-show="!rxLocked(l)" x-on:click="add(l)">
                <svg class="ico"><use href="#i-cart"/></svg><span x-text="$store.i.t('shop.add')"></span>
              </button>
            </div>
          </article>
        </template>
      </div>
    </div>
  </section>

  <section x-show="tab === 'orders'" class="wrapx">
    @include('partials.rx-mine')
    @include('partials.orders')
  </section>
  @include('partials.rx-upload')
@endsection
