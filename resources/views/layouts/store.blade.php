@extends('layouts.base')
@section('role', 'customer')
@section('title', 'CaafiHub')

{{-- Customer storefront: blue search bar on top, product grid, cart drawer. One shop() scope for the whole page so the
     cart button, "Buy again" and the orders tab share the same cart. expects $tabs (shop, orders) and @section('panels') --}}
@section('body')
<div x-data="dash('/customer', '{{ implode(',', array_column($tabs, 'id')) }}')" x-on:ch-goto.window="go($event.detail)">
  <p class="alert err" style="margin:16px" x-show="loadError" x-cloak x-text="loadError"></p>
  <p class="center muted" style="padding:48px" x-show="!ready && !loadError" x-text="$store.i.t('common.loading')"></p>

  <template x-if="ready">
    <div x-data="shop()" x-on:ch-reorder.window="reorder($event.detail)" x-on:ch-search.window="q = $event.detail; go('shop'); search()">
      <header class="top">
        <a class="logo" href="/customer"><i><svg class="ico"><use href="#i-clinic"/></svg></i>CaafiHub</a>
        <button type="button" class="loc" x-on:click="openArea()">
          <span x-text="$store.i.t('store.deliver_near')"></span>
          <b x-text="area || $store.i.t('store.any_area')"></b>
        </button>
        <form class="search" role="search" x-on:submit.prevent="go('shop'); search()">
          <input type="search" x-model="q" x-on:input.debounce.350ms="go('shop'); search()" x-bind:placeholder="$store.i.t('store.search_ph')" x-bind:aria-label="$store.i.t('store.search')">
          <button type="submit" x-text="$store.i.t('store.search')"></button>
        </form>
        <div class="tools">
          <button type="button" class="tbtn" x-bind:aria-label="$store.i.t('tab.orders')" x-bind:class="{ on: tab === 'orders' }" x-on:click="go(tab === 'orders' ? 'shop' : 'orders')">
            <svg class="ico"><use href="#i-receipt"/></svg><span class="lbl-sm" x-text="$store.i.t('tab.orders')"></span>
          </button>
          <button type="button" class="tbtn" x-on:click="$store.i.toggle()" x-bind:aria-label="$store.i.t('common.language')">
            <svg class="ico"><use href="#i-globe"/></svg><span class="lbl-sm" x-text="$store.i.lang === 'so' ? 'English' : 'Soomaali'"></span>
          </button>
          <a class="tbtn" href="/security" x-show="$store.app.mfa && $store.app.mfa.enabled" x-cloak x-bind:aria-label="$store.i.t('mfa.nav')">
            <svg class="ico"><use href="#i-lock"/></svg><span class="lbl-sm" x-text="$store.i.t('mfa.nav')"></span>
          </a>
          <button type="button" class="tbtn" x-on:click="logout()" x-bind:aria-label="$store.i.t('common.logout')"><svg class="ico"><use href="#i-logout"/></svg></button>
          <button type="button" class="tbtn" x-on:click="cartOpen = true" x-bind:aria-label="$store.i.t('cart.title') + ' (' + count + ')'">
            <svg class="ico lg"><use href="#i-cart"/></svg><span class="count" x-text="count"></span><span class="lbl-sm" x-text="$store.i.t('cart.title')"></span>
          </button>
        </div>
      </header>

      <template x-if="!$store.app.verified"><div class="wrapx">@include('partials.pending')</div></template>
      <template x-if="$store.app.verified"><div>@yield('panels')</div></template>

      @include('partials.cart')

      {{-- delivery area --}}
      <div class="scrim" x-show="areaOpen" x-cloak x-on:click.self="areaOpen = false" x-on:keydown.escape.window="if (!$store.app.ask) { areaOpen = false }">
        <form class="drawer" role="dialog" aria-modal="true" aria-labelledby="area-title" x-on:submit.prevent="saveArea()">
          <div class="dh"><h3 id="area-title" x-text="$store.i.t('store.area_title')"></h3><span class="sp"></span>
            <button type="button" class="icon-btn" x-on:click="areaOpen = false" x-bind:aria-label="$store.i.t('common.close')"><svg class="ico"><use href="#i-x"/></svg></button></div>
          <div class="db">
            <label class="field"><span x-text="$store.i.t('f.district')"></span>
              <input type="text" maxlength="60" x-model="areaDraft" x-bind:placeholder="$store.i.t('f.district_ph')" autocomplete="address-level3"></label>
            <p class="muted small" x-text="$store.i.t('store.area_help')"></p>
          </div>
          <div class="df"><button type="submit" class="btn pri block" x-text="$store.i.t('common.save')"></button></div>
        </form>
      </div>
    </div>
  </template>
  @include('partials.assistant')
</div>
@endsection
