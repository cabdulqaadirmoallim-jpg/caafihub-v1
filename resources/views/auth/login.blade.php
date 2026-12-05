@extends('layouts.base')
@section('title', 'CaafiHub · Login')
@section('body')
<main class="auth" x-data="loginForm()">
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
      <h2 x-text="$store.i.t('login.title')"></h2>
      @include('partials.lang')
    </div>
    <p class="muted" x-text="$store.i.t('login.sub')"></p>
    <form class="stack" x-on:submit.prevent="submit()" novalidate>
      <label class="field">
        <span x-text="$store.i.t('f.email')"></span>
        <input type="email" autocomplete="username" x-model="email" required>
      </label>
      <label class="field">
        <span x-text="$store.i.t('f.password')"></span>
        <div class="pw">
          <input x-bind:type="show ? 'text' : 'password'" autocomplete="current-password" x-model="password" required class="input">
          <button type="button" class="icon-btn" x-on:click="show = !show" x-bind:aria-label="$store.i.t('f.show_pw')">
            <svg class="ico"><use x-bind:href="show ? '#i-eyeoff' : '#i-eye'"/></svg>
          </button>
        </div>
      </label>
      <p class="forgot"><a href="/forgot-password" x-text="$store.i.t('login.forgot')"></a></p>
      <p class="alert err" x-show="error" x-cloak x-text="error"></p>
      <button class="btn pri lg block" type="submit" x-bind:disabled="loading">
        <span x-text="loading ? $store.i.t('common.loading') : $store.i.t('login.submit')"></span>
      </button>
    </form>
    <p class="center muted">
      <span x-text="$store.i.t('login.no_account')"></span>
      <a href="/register" x-text="$store.i.t('login.create')"></a>
    </p>
  </div>
</main>
@endsection
