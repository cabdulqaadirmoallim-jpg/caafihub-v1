@extends('layouts.base')
@section('title', 'CaafiHub · Forgot password')
@section('body')
<main class="auth" x-data="forgotForm()">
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
      <h2 x-text="$store.i.t('forgot.title')"></h2>
      @include('partials.lang')
    </div>
    <template x-if="!sent">
      <form class="stack" x-on:submit.prevent="submit()" novalidate>
        <p class="muted" x-text="$store.i.t('forgot.sub')"></p>
        <label class="field">
          <span x-text="$store.i.t('f.email')"></span>
          <input type="email" autocomplete="username" x-model="email" required>
        </label>
        <p class="alert err" role="alert" x-show="error" x-cloak x-text="error"></p>
        <button class="btn pri lg block" type="submit" x-bind:disabled="loading">
          <span x-text="loading ? $store.i.t('common.loading') : $store.i.t('forgot.submit')"></span>
        </button>
      </form>
    </template>
    <template x-if="sent">
      <div class="stack" role="status">
        <p class="alert ok" x-text="$store.i.t('forgot.sent')"></p>
        <p class="muted" x-text="$store.i.t('forgot.sent_d')"></p>
        <button class="btn lg block" type="button" x-on:click="sent = false" x-text="$store.i.t('forgot.again')"></button>
      </div>
    </template>
    <p class="center muted"><a href="/login" x-text="$store.i.t('forgot.back')"></a></p>
  </div>
</main>
@endsection
