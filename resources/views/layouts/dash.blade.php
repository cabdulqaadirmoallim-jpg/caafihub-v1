@extends('layouts.base')
@section('role', $role)
@section('title', 'CaafiHub')

{{-- Business and admin workspace: sidebar + main.
     expects: $role, $home, $chip (i18n key suffix), $tabs = [['id','icon','if'?], ...], optional $dark, and @section('panels') --}}
@section('body')
<div x-data="dash('{{ $home }}', '{{ implode(',', array_column($tabs, 'id')) }}')" x-on:ch-goto.window="go($event.detail)">
  <p class="alert err" style="margin:16px" x-show="loadError" x-cloak x-text="loadError"></p>
  <p class="center muted" style="padding:48px" x-show="!ready && !loadError" x-text="$store.i.t('common.loading')"></p>

  <template x-if="ready">
    <div class="shell">
      <nav class="side {{ $dark ?? '' }}" x-bind:aria-label="$store.i.t('nav.sections')">
        <a class="logo" href="{{ $home }}"><i><svg class="ico"><use href="#i-clinic"/></svg></i><span class="name">CaafiHub</span></a>
        <div class="org">
          <b x-text="$store.app.org ? $store.app.org.name : $store.i.t('chip.{{ $chip }}')"></b>
          <span x-text="$store.app.orgLabel"></span>
        </div>
        <template x-if="$store.app.verified">
          <div style="display:contents">
            @foreach ($tabs as $tb)
              <button type="button" class="nav" x-bind:class="{ on: tab === '{{ $tb['id'] }}' }" x-bind:aria-current="tab === '{{ $tb['id'] }}' ? 'page' : null"
                      x-show="{{ $tb['if'] ?? 'true' }}" x-on:click="go('{{ $tb['id'] }}')">
                <svg class="ico"><use href="#i-{{ $tb['icon'] }}"/></svg>
                <span x-text="$store.i.t('tab.{{ $tb['id'] }}')"></span>
                <em x-show="$store.app.badges['{{ $tb['id'] }}'] > 0" x-text="$store.app.badges['{{ $tb['id'] }}']"></em>
              </button>
            @endforeach
          </div>
        </template>
        <div class="foot">
          <a class="nav" href="/security" x-show="$store.app.mfa && $store.app.mfa.enabled" x-cloak>
            <svg class="ico"><use href="#i-lock"/></svg><span x-text="$store.i.t('mfa.nav')"></span>
          </a>
          <button type="button" class="nav" x-on:click="$store.i.toggle()" x-bind:aria-label="$store.i.t('common.language')">
            <svg class="ico"><use href="#i-globe"/></svg><span x-text="$store.i.lang === 'so' ? 'English' : 'Soomaali'"></span>
          </button>
          <button type="button" class="nav" x-on:click="logout()" x-bind:aria-label="$store.i.t('common.logout')">
            <svg class="ico"><use href="#i-logout"/></svg><span class="lbl" x-text="$store.i.t('common.logout')"></span>
          </button>
        </div>
      </nav>

      <main class="main" id="main">
        {{-- businesses without a location: buyers search by area, so ask once --}}
        <template x-if="$store.app.org && $store.app.org.org_type !== 'customer' && !$store.app.org.district">
          <div>@include('partials.location')</div>
        </template>
        {{-- business not verified yet (or suspended): nothing to do until an admin acts --}}
        <template x-if="!$store.app.verified">
          <div>@include('partials.pending')</div>
        </template>
        <template x-if="$store.app.verified">
          <div class="stack loose">@yield('panels')</div>
        </template>
      </main>
    </div>
  </template>
  @include('partials.assistant')
</div>
@endsection
