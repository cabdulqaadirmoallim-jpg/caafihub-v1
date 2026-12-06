@extends('layouts.base')
@section('title', 'CaafiHub · 2FA')
@push('scripts')
  <script src="/assets/vendor/qrcode-generator-1.4.4.js" defer></script>
@endpush
@section('body')
<main class="auth" x-data="securityPage()">
  <div class="auth-side">
    <a class="logo" href="/" style="color:#fff"><i><svg class="ico"><use href="#i-clinic"/></svg></i>CaafiHub</a>
    <h1 x-text="$store.i.t('land.title')"></h1>
    <p style="color:rgba(255,255,255,.9)" x-text="$store.i.t('auth.side_d')"></p>
    <ul>
      <li><svg class="ico"><use href="#i-shield"/></svg><span x-text="$store.i.t('reg.side_1')"></span></li>
      <li><svg class="ico"><use href="#i-clock"/></svg><span x-text="$store.i.t('reg.side_2')"></span></li>
      <li><svg class="ico"><use href="#i-lock"/></svg><span x-text="$store.i.t('reg.side_3')"></span></li>
    </ul>
  </div>
  <div class="auth-main">
    <div class="row between">
      <h2 x-text="$store.i.t('mfa.title')"></h2>
      @include('partials.lang')
    </div>

    <p class="muted" x-show="state === 'loading'" x-text="$store.i.t('common.loading')"></p>
    <p class="alert err" role="alert" x-show="error" x-cloak x-text="error"></p>

    {{-- 2FA switched off on the server --}}
    <template x-if="state === 'off'">
      <div class="stack">
        <p class="alert info" x-text="$store.i.t('mfa.off')"></p>
        <a class="btn pri lg block" x-bind:href="home" x-text="$store.i.t('mfa.continue')"></a>
      </div>
    </template>

    {{-- no authenticator app yet: set one up --}}
    <template x-if="state === 'enroll' && !setup">
      <div class="stack">
        <p x-text="$store.i.t('mfa.why')"></p>
        <ol class="steps-list">
          <li x-text="$store.i.t('mfa.step1')"></li>
          <li x-text="$store.i.t('mfa.step2')"></li>
          <li x-text="$store.i.t('mfa.step3')"></li>
        </ol>
        <button class="btn pri lg block" type="button" x-on:click="startSetup()" x-bind:disabled="loading">
          <span x-text="loading ? $store.i.t('common.loading') : $store.i.t('mfa.start')"></span>
        </button>
      </div>
    </template>
    <template x-if="setup">
      <form class="stack" x-on:submit.prevent="finishSetup()" novalidate>
        <p x-text="$store.i.t('mfa.scan')"></p>
        <template x-if="qr()">
          <img class="qr" x-bind:src="qr()" width="210" height="210" x-bind:alt="$store.i.t('mfa.qr_alt')">
        </template>
        <a class="btn lg block" x-bind:href="setup.uri" x-text="$store.i.t('mfa.open_app')"></a>
        <div class="field">
          <span x-text="$store.i.t('mfa.or_key')"></span>
          <code class="secret" x-text="secret()"></code>
        </div>
        <label class="field">
          <span x-text="$store.i.t('mfa.code')"></span>
          <input class="input code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="7" x-model="code" required>
        </label>
        <button class="btn pri lg block" type="submit" x-bind:disabled="loading">
          <span x-text="loading ? $store.i.t('common.loading') : $store.i.t('mfa.confirm')"></span>
        </button>
      </form>
    </template>

    {{-- app already set up: enter today's code --}}
    <template x-if="state === 'challenge'">
      <form class="stack" x-on:submit.prevent="enterCode()" novalidate>
        <p x-text="$store.i.t('mfa.enter')"></p>
        <label class="field">
          <span x-text="$store.i.t('mfa.code')"></span>
          <input class="input code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="7" x-model="code" required>
        </label>
        <button class="btn pri lg block" type="submit" x-bind:disabled="loading">
          <span x-text="loading ? $store.i.t('common.loading') : $store.i.t('mfa.verify')"></span>
        </button>
        <p class="muted small" x-text="$store.i.t('mfa.lost')"></p>
      </form>
    </template>

    {{-- passed: show the app and let the user remove it --}}
    <template x-if="state === 'ok'">
      <div class="stack">
        <p class="alert ok" x-text="$store.i.t('mfa.on')"></p>
        <template x-for="f in factors" x-bind:key="f.id">
          <div class="row between factor">
            <span><svg class="ico"><use href="#i-lock"/></svg> <span x-text="f.friendly_name || $store.i.t('mfa.app')"></span></span>
            <button type="button" class="btn sm danger" x-on:click="remove(f)" x-bind:disabled="removing" x-text="$store.i.t('mfa.remove')"></button>
          </div>
        </template>
        <a class="btn pri lg block" x-bind:href="home" x-text="$store.i.t('mfa.continue')"></a>
      </div>
    </template>

    <p class="center muted"><button type="button" class="link" x-on:click="logout()" x-text="$store.i.t('common.logout')"></button></p>
  </div>
</main>
@endsection
