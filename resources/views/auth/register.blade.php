@extends('layouts.base')
@section('title', 'CaafiHub · Register')
@section('body')
<main class="auth" x-data="registerWizard()">
  <div class="auth-side">
    <a class="logo" href="/" style="color:#fff"><i><svg class="ico"><use href="#i-clinic"/></svg></i>CaafiHub</a>
    <h1 x-text="$store.i.t('reg.side_title')"></h1>
    <ul>
      <li><svg class="ico"><use href="#i-shield"/></svg><span x-text="$store.i.t('reg.side_1')"></span></li>
      <li><svg class="ico"><use href="#i-clock"/></svg><span x-text="$store.i.t('reg.side_2')"></span></li>
      <li><svg class="ico"><use href="#i-lock"/></svg><span x-text="$store.i.t('reg.side_3')"></span></li>
    </ul>
  </div>
  <div class="auth-main">
    <div class="row between">
      <h2 x-text="$store.i.t('reg.title')"></h2>
      @include('partials.lang')
    </div>

    {{-- progress --}}
    <div class="steps" x-show="form.org_type" x-cloak aria-hidden="true">
      <template x-for="n in lastStep" x-bind:key="n"><i x-bind:class="{ on: n <= step }"></i></template>
    </div>

    <form class="stack" x-on:submit.prevent="step < lastStep ? next() : submit()" novalidate>
    {{-- step 1: account type --}}
    <section x-show="step === 1" class="stack">
      <p class="muted" x-text="$store.i.t('reg.pick')"></p>
      <div class="typegrid">
        <template x-for="o in options" x-bind:key="o.id">
          <button type="button" class="typecard" x-bind:class="{ on: isPicked(o) }" x-on:click="pick(o.org_type, o.kind)">
            <svg class="ico"><use x-bind:href="'#i-' + o.icon"/></svg>
            <strong x-text="$store.i.t('land.' + o.id)"></strong>
            <span class="muted small" x-text="$store.i.t('reg.d_' + o.id)"></span>
          </button>
        </template>
      </div>
    </section>

    {{-- step 2 (business only): organization --}}
    <section x-show="step === 2 && isBusiness" x-cloak class="stack">
      <p class="alert info small"><span x-text="$store.i.t('reg.verify_note')"></span></p>
      <label class="field"><span x-text="$store.i.t('f.org_name')"></span><input type="text" x-model="form.org_name" autocomplete="organization"></label>
      <label class="field"><span x-text="$store.i.t('f.license')"></span><input type="text" x-model="form.license_no"><small x-text="$store.i.t('f.license_help')"></small></label>
      <div class="grid cols-2">
        <label class="field"><span x-text="$store.i.t('f.city')"></span><input type="text" maxlength="60" x-model="form.city" autocomplete="address-level2" x-bind:placeholder="$store.i.t('f.city_ph')"></label>
        <label class="field"><span x-text="$store.i.t('f.district')"></span><input type="text" maxlength="60" x-model="form.district" autocomplete="address-level3" x-bind:placeholder="$store.i.t('f.district_ph')"></label>
      </div>
      <small class="muted" x-text="$store.i.t('f.location_help')"></small>
    </section>

    {{-- last step: your account --}}
    <section x-show="step === accountStep && form.org_type" x-cloak class="stack">
      <label class="field"><span x-text="isBusiness ? $store.i.t('f.contact_name') : $store.i.t('f.full_name')"></span><input type="text" x-model="form.name" autocomplete="name"></label>
      <label class="field"><span x-text="$store.i.t('f.email')"></span><input type="email" x-model="form.email" autocomplete="email"></label>
      <label class="field">
        <span x-text="$store.i.t('f.password')"></span>
        <div class="pw">
          <input class="input" x-bind:type="show ? 'text' : 'password'" x-model="form.password" autocomplete="new-password">
          <button type="button" class="icon-btn" x-on:click="show = !show" x-bind:aria-label="$store.i.t('f.show_pw')"><svg class="ico"><use x-bind:href="show ? '#i-eyeoff' : '#i-eye'"/></svg></button>
        </div>
        <div class="strength" aria-hidden="true"><i x-bind:style="'width:' + (strength.score * 25) + '%;background:' + (strength.score >= 3 ? 'var(--ok)' : (strength.score >= 2 ? 'var(--warn)' : 'var(--bad)'))"></i></div>
        <small x-text="$store.i.t('f.pw_help')"></small>
      </label>
      <label class="field"><span x-text="$store.i.t('f.password2')"></span><input x-bind:type="show ? 'text' : 'password'" x-model="form.password2" autocomplete="new-password"></label>
    </section>

    <p class="alert err" x-show="error" x-cloak x-text="error"></p>

    <div class="row between" x-show="form.org_type" x-cloak>
      <button type="button" class="btn ghost" x-on:click="back()" x-show="step > 1" x-text="$store.i.t('common.back')"></button>
      <span x-show="step === 1"></span>
      <button type="submit" class="btn pri" x-show="step < lastStep && step > 1" x-text="$store.i.t('common.next')"></button>
      <button type="submit" class="btn buy" x-show="step === lastStep && step > 1" x-bind:disabled="loading">
        <span x-text="loading ? $store.i.t('common.loading') : $store.i.t('reg.submit')"></span>
      </button>
    </div>
    </form>

    <p class="center muted">
      <span x-text="$store.i.t('reg.have')"></span>
      <a href="/login" x-text="$store.i.t('login.title')"></a>
    </p>
  </div>
</main>
@endsection
