@extends('layouts.base')
@section('title', 'CaafiHub')

@section('body')
<div x-data="{ me: false }" x-init="if (CH.Auth.token()) { CH.api('GET','/me').then(m => location.replace(CH.homeFor(m))).catch(() => {}) }" class="landing">
  <header class="land-top">
    <a class="brand light" href="/"><span class="logo"><svg class="ico"><use href="#i-clinic"/></svg></span> CaafiHub</a>
    <div class="spacer"></div>
    @include('partials.lang')
    <a class="btn ghost sm" style="color:#fff" href="/login" x-text="$store.i.t('login.title')"></a>
    <a class="btn cart sm" href="/register" x-text="$store.i.t('login.create')"></a>
  </header>

  <section class="land-hero">
    <div>
      <h1 x-text="$store.i.t('land.title')"></h1>
      <p class="lead" x-text="$store.i.t('land.lead')"></p>
      <div class="row wrap">
        <a class="btn cart lg" href="/register"><span x-text="$store.i.t('login.create')"></span><svg class="ico"><use href="#i-arrow"/></svg></a>
        <a class="btn lg" href="/login" x-text="$store.i.t('login.title')"></a>
      </div>
    </div>
  </section>

  <section class="land-roles">
    <div class="grid">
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
      <div class="card role-card trust" data-role="admin">
        <svg class="ico xl"><use href="#i-shield"/></svg>
        <h3 x-text="$store.i.t('land.trust')"></h3><p class="muted" x-text="$store.i.t('land.trust_d')"></p>
      </div>
    </div>
  </section>

  <section class="land-steps">
    <h2 x-text="$store.i.t('land.how')"></h2>
    <ol>
      <li><b x-text="$store.i.t('land.s1')"></b><span class="muted" x-text="$store.i.t('land.s1_d')"></span></li>
      <li><b x-text="$store.i.t('land.s2')"></b><span class="muted" x-text="$store.i.t('land.s2_d')"></span></li>
      <li><b x-text="$store.i.t('land.s3')"></b><span class="muted" x-text="$store.i.t('land.s3_d')"></span></li>
    </ol>
  </section>
</div>
@endsection
