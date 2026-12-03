@extends('layouts.base')
@section('title', 'CaafiHub')

@section('body')
<div x-data="{ me: false }" x-init="if (CH.Auth.token()) { CH.api('GET','/me').then(m => location.replace(CH.homeFor(m))).catch(() => {}) }" class="landing">
  <header class="topbar">
    <a class="brand" href="/"><span class="logo"><svg class="ico"><use href="#i-clinic"/></svg></span> CaafiHub</a>
    <div class="spacer"></div>
    @include('partials.lang')
    <a class="btn ghost sm" href="/login" x-text="$store.i.t('login.title')"></a>
    <a class="btn primary sm" href="/register" x-text="$store.i.t('login.create')"></a>
  </header>

  <section class="hero">
    <h1 x-text="$store.i.t('land.title')"></h1>
    <p class="lead" x-text="$store.i.t('land.lead')"></p>
    <div class="row center-x">
      <a class="btn primary lg" href="/register"><span x-text="$store.i.t('login.create')"></span><svg class="ico"><use href="#i-arrow"/></svg></a>
      <a class="btn lg" href="/login" x-text="$store.i.t('login.title')"></a>
    </div>
  </section>

  {{-- the whole chain on one platform --}}
  <section class="chain pad" aria-labelledby="chain-title">
    <h2 id="chain-title" class="small muted" x-text="$store.i.t('land.chain')"></h2>
    <ol>
      <li><svg class="ico"><use href="#i-factory"/></svg><span x-text="$store.i.t('land.manufacturer')"></span></li>
      <li><svg class="ico"><use href="#i-truck"/></svg><span x-text="$store.i.t('land.distributor')"></span></li>
      <li><svg class="ico"><use href="#i-box"/></svg><span x-text="$store.i.t('land.wholesaler')"></span></li>
      <li><svg class="ico"><use href="#i-pill"/></svg><span x-text="$store.i.t('land.pharmacy') + ' · ' + $store.i.t('land.clinic')"></span></li>
      <li><svg class="ico"><use href="#i-user"/></svg><span x-text="$store.i.t('land.customer')"></span></li>
    </ol>
  </section>

  <section class="grid cols-3 pad">
    <a class="card role-card" href="/register?type=customer" data-role="customer">
      <svg class="ico xl"><use href="#i-user"/></svg>
      <h3 x-text="$store.i.t('land.customer')"></h3><p class="muted" x-text="$store.i.t('land.customer_d')"></p>
    </a>
    <a class="card role-card" href="/register?type=pharmacy" data-role="retailer">
      <svg class="ico xl"><use href="#i-pill"/></svg>
      <h3 x-text="$store.i.t('land.pharmacy')"></h3><p class="muted" x-text="$store.i.t('land.pharmacy_d')"></p>
    </a>
    <a class="card role-card" href="/register?type=clinic" data-role="clinic">
      <svg class="ico xl"><use href="#i-clinic"/></svg>
      <h3 x-text="$store.i.t('land.clinic')"></h3><p class="muted" x-text="$store.i.t('land.clinic_d')"></p>
    </a>
    <a class="card role-card" href="/register?type=wholesaler" data-role="wholesaler">
      <svg class="ico xl"><use href="#i-box"/></svg>
      <h3 x-text="$store.i.t('land.wholesaler')"></h3><p class="muted" x-text="$store.i.t('land.wholesaler_d')"></p>
    </a>
    <a class="card role-card" href="/register?type=distributor" data-role="wholesaler">
      <svg class="ico xl"><use href="#i-truck"/></svg>
      <h3 x-text="$store.i.t('land.distributor')"></h3><p class="muted" x-text="$store.i.t('land.distributor_d')"></p>
    </a>
    <a class="card role-card" href="/register?type=manufacturer" data-role="manufacturer">
      <svg class="ico xl"><use href="#i-factory"/></svg>
      <h3 x-text="$store.i.t('land.manufacturer')"></h3><p class="muted" x-text="$store.i.t('land.manufacturer_d')"></p>
    </a>
    <div class="card role-card trust" data-role="admin">
      <svg class="ico xl"><use href="#i-shield"/></svg>
      <h3 x-text="$store.i.t('land.trust')"></h3><p class="muted" x-text="$store.i.t('land.trust_d')"></p>
    </div>
  </section>
</div>
@endsection
