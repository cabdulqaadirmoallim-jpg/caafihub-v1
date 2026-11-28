@extends('layouts.base')
@section('title', 'CaafiHub · Login')

@section('body')
<main class="auth" x-data="loginForm()">
  <div class="auth-side">
    <a class="brand light" href="/"><span class="logo"><svg class="ico"><use href="#i-clinic"/></svg></span> CaafiHub</a>
    <h2 x-text="$store.i.t('land.title')"></h2>
    <p x-text="$store.i.t('land.lead')"></p>
  </div>

  <div class="auth-card">
    <div class="row between">
      <h1 x-text="$store.i.t('login.title')"></h1>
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
        <div class="input-group">
          <input x-bind:type="show ? 'text' : 'password'" autocomplete="current-password" x-model="password" required>
          <button type="button" class="icon-btn" x-on:click="show = !show" x-bind:aria-label="$store.i.t('f.show_pw')">
            <svg class="ico"><use x-bind:href="show ? '#i-eyeoff' : '#i-eye'"/></svg>
          </button>
        </div>
      </label>
      <p class="alert err" x-show="error" x-cloak x-text="error"></p>
      <button class="btn primary lg block" type="submit" x-bind:disabled="loading">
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
