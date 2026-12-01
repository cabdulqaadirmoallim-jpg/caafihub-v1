@extends('layouts.base')
@section('role', $role)
@section('title', 'CaafiHub')

{{-- Customer storefront shell (Amazon-style). expects: $role, $home, $chip, $tabs and a @section('panels') --}}
@section('body')
<div class="store"
     x-data="dash('{{ $home }}', '{{ implode(',', array_column($tabs, 'id')) }}')"
     x-on:ch-goto.window="go($event.detail)">

  <header class="s-head" x-data="storeHead()">
    <a class="brand light" href="{{ $home }}"><span class="logo"><svg class="ico"><use href="#i-clinic"/></svg></span> CaafiHub</a>

    <form class="s-search" x-on:submit.prevent="submit()" role="search">
      <input type="search" x-model="q" x-bind:placeholder="$store.i.t('shop.search_ph')" x-bind:aria-label="$store.i.t('shop.search_ph')">
      <button type="submit" x-bind:aria-label="$store.i.t('shop.search')"><svg class="ico"><use href="#i-search"/></svg></button>
    </form>

    <div class="s-actions">
      @include('partials.lang')
      <button type="button" class="s-link" x-on:click="go('orders')">
        <svg class="ico"><use href="#i-receipt"/></svg>
        <span class="lbl"><small x-text="$store.i.t('shop.your')"></small><span x-text="$store.i.t('tab.orders')"></span></span>
      </button>
      <button type="button" class="s-link s-cart" x-on:click="openCart()" x-bind:aria-label="$store.i.t('cart.title')">
        <svg class="ico"><use href="#i-cart"/></svg>
        <span class="s-cart-count" x-text="count"></span>
        <span class="lbl"><span x-text="$store.i.t('cart.title')"></span></span>
      </button>
      <button type="button" class="s-link" x-on:click="logout()" x-bind:aria-label="$store.i.t('common.logout')">
        <svg class="ico"><use href="#i-logout"/></svg>
        <span class="lbl"><small x-text="$store.app.org ? $store.app.org.name : ''"></small><span x-text="$store.i.t('common.logout')"></span></span>
      </button>
    </div>
  </header>

  <nav class="s-sub" aria-label="Sections">
    @foreach ($tabs as $tb)
      <button type="button" class="s-tab" x-bind:class="{ active: tab === '{{ $tb['id'] }}' }" x-on:click="go('{{ $tb['id'] }}')">
        <svg class="ico"><use href="#i-{{ $tb['icon'] }}"/></svg><span x-text="$store.i.t('tab.{{ $tb['id'] }}')"></span>
      </button>
    @endforeach
    <span class="s-note"><svg class="ico sm"><use href="#i-badge"/></svg><span x-text="$store.i.t('shop.t_verified')"></span></span>
  </nav>

  <p class="alert err pad" x-show="loadError" x-cloak x-text="loadError"></p>
  <p class="center muted pad" x-show="!ready && !loadError" x-text="$store.i.t('common.loading')"></p>

  <template x-if="ready && !$store.app.verified">
    <div>@include('partials.pending')</div>
  </template>

  <template x-if="ready && $store.app.verified">
    <main class="content">
      @yield('panels')
    </main>
  </template>
</div>
@endsection
