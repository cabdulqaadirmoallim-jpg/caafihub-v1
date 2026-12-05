@extends('layouts.base')
@section('title', 'CaafiHub')

@section('body')
<div x-data="{ me: false }" x-init="if (CH.Auth.token()) { CH.api('GET','/me').then(m => location.replace(CH.homeFor(m))).catch(() => {}) }">
  <header class="pub-top">
    <a class="logo" href="/" style="color:#fff"><i><svg class="ico"><use href="#i-clinic"/></svg></i>CaafiHub</a>
    <span class="sp"></span>
    <button type="button" class="btn ghost sm" style="color:#fff;border-color:rgba(255,255,255,.45)" x-on:click="$store.i.toggle()" x-text="$store.i.lang === 'so' ? 'English' : 'Soomaali'"></button>
    <a class="btn ghost sm hide-sm" href="/login" x-text="$store.i.t('login.title')"></a>
    <a class="btn buy sm" href="/register" x-text="$store.i.t('login.create')"></a>
  </header>

  <section class="land-hero">
    <div>
      <h1 x-text="$store.i.t('land.title')"></h1>
      <p x-text="$store.i.t('land.lead')"></p>
      <div class="row wrap">
        <a class="btn buy lg" href="/register?type=customer" x-text="$store.i.t('land.cta_buy')"></a>
        <a class="btn ghost lg" href="/register" x-text="$store.i.t('land.cta_business')"></a>
      </div>
    </div>
    <div class="counter" aria-hidden="true">
      <svg class="pack" width="104" height="104" style="--pc:hsl(275 68% 46%);--pl:hsl(275 80% 88%)"><use href="#pk-syrup"/></svg>
      <svg class="pack" width="150" height="150" style="--pc:hsl(205 68% 46%);--pl:hsl(205 80% 88%)"><use href="#pk-tablet"/></svg>
      <svg class="pack" width="128" height="128" style="--pc:hsl(350 68% 46%);--pl:hsl(350 80% 88%)"><use href="#pk-capsule"/></svg>
      <svg class="pack hide-sm" width="96" height="96" style="--pc:hsl(28 68% 46%);--pl:hsl(28 80% 88%)"><use href="#pk-sachet"/></svg>
    </div>
  </section>

  <section class="band">
    <h2 x-text="$store.i.t('land.who')"></h2>
    <div class="who">
      <a href="/register?type=customer"><svg class="ico"><use href="#i-user"/></svg><b x-text="$store.i.t('land.customer')"></b><span class="muted small" x-text="$store.i.t('land.customer_d')"></span></a>
      <a href="/register?type=pharmacy"><svg class="ico"><use href="#i-pill"/></svg><b x-text="$store.i.t('land.pharmacy')"></b><span class="muted small" x-text="$store.i.t('land.pharmacy_d')"></span></a>
      <a href="/register?type=clinic"><svg class="ico"><use href="#i-clinic"/></svg><b x-text="$store.i.t('land.clinic')"></b><span class="muted small" x-text="$store.i.t('land.clinic_d')"></span></a>
      <a href="/register?type=wholesaler"><svg class="ico"><use href="#i-box"/></svg><b x-text="$store.i.t('land.wholesaler')"></b><span class="muted small" x-text="$store.i.t('land.wholesaler_d')"></span></a>
      <a href="/register?type=distributor"><svg class="ico"><use href="#i-truck"/></svg><b x-text="$store.i.t('land.distributor')"></b><span class="muted small" x-text="$store.i.t('land.distributor_d')"></span></a>
      <a href="/register?type=manufacturer"><svg class="ico"><use href="#i-factory"/></svg><b x-text="$store.i.t('land.manufacturer')"></b><span class="muted small" x-text="$store.i.t('land.manufacturer_d')"></span></a>
    </div>
  </section>

  <section class="band soft">
    <h2 x-text="$store.i.t('land.chain')"></h2>
    <div class="chain">
      <span class="pill info" x-text="$store.i.t('land.manufacturer')"></span><svg class="ico"><use href="#i-arrow"/></svg>
      <span class="pill info" x-text="$store.i.t('land.distributor')"></span><svg class="ico"><use href="#i-arrow"/></svg>
      <span class="pill info" x-text="$store.i.t('land.wholesaler')"></span><svg class="ico"><use href="#i-arrow"/></svg>
      <span class="pill info" x-text="$store.i.t('land.pharmacy') + ' · ' + $store.i.t('land.clinic')"></span><svg class="ico"><use href="#i-arrow"/></svg>
      <span class="pill info" x-text="$store.i.t('land.customer')"></span>
    </div>
    <p class="muted" style="margin-top:16px;max-width:70ch"><svg class="ico" style="color:var(--ok);vertical-align:-3px"><use href="#i-shield"/></svg> <span x-text="$store.i.t('land.trust_d')"></span></p>
  </section>
</div>
@endsection
