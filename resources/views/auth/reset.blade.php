@extends('layouts.base')
@section('title', 'CaafiHub · New password')
@section('body')
<main class="auth" x-data="resetForm()">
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
      <h2 x-text="$store.i.t('reset.title')"></h2>
      @include('partials.lang')
    </div>
    <template x-if="bad">
      <div class="stack" role="alert">
        <p class="alert err" x-text="$store.i.t('reset.bad')"></p>
        <a class="btn pri lg block" href="/forgot-password" x-text="$store.i.t('reset.new_link')"></a>
      </div>
    </template>
    <template x-if="done">
      <div class="stack" role="status">
        <p class="alert ok" x-text="$store.i.t('reset.done')"></p>
        <a class="btn pri lg block" href="/login" x-text="$store.i.t('login.submit')"></a>
      </div>
    </template>
    <template x-if="!bad && !done">
      <form class="stack" x-on:submit.prevent="submit()" novalidate>
        <p class="muted" x-text="$store.i.t('reset.sub')"></p>
        <label class="field">
          <span x-text="$store.i.t('reset.new_pw')"></span>
          <div class="pw">
            <input x-bind:type="show ? 'text' : 'password'" autocomplete="new-password" x-model="password" required minlength="8" class="input">
            <button type="button" class="icon-btn" x-on:click="show = !show" x-bind:aria-label="$store.i.t('f.show_pw')">
              <svg class="ico"><use x-bind:href="show ? '#i-eyeoff' : '#i-eye'"/></svg>
            </button>
          </div>
          <small x-text="$store.i.t('reset.hint')"></small>
        </label>
        <label class="field">
          <span x-text="$store.i.t('reset.again')"></span>
          <input x-bind:type="show ? 'text' : 'password'" autocomplete="new-password" x-model="password2" required class="input">
        </label>
        <p class="alert err" role="alert" x-show="error" x-cloak x-text="error"></p>
        <button class="btn pri lg block" type="submit" x-bind:disabled="loading">
          <span x-text="loading ? $store.i.t('common.loading') : $store.i.t('reset.submit')"></span>
        </button>
      </form>
    </template>
  </div>
</main>
@endsection
