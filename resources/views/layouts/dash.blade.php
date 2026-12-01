@extends('layouts.base')
@section('role', $role)
@section('title', 'CaafiHub')

{{-- Business workspace shell. expects: $role, $home, $chip (i18n key suffix), $tabs = [['id','icon','if'?], ...] and a @section('panels') --}}
@section('body')
<div class="app"
     x-data="dash('{{ $home }}', '{{ implode(',', array_column($tabs, 'id')) }}')"
     x-on:ch-goto.window="go($event.detail)">

  <aside class="side">
    <a class="brand" href="{{ $home }}"><span class="logo"><svg class="ico"><use href="#i-clinic"/></svg></span> CaafiHub</a>
    <div class="side-role"><i></i><span x-text="$store.i.t('chip.{{ $chip }}')"></span></div>

    <template x-if="ready && $store.app.verified">
      <nav class="nav" aria-label="Sections">
        @foreach ($tabs as $tb)
          <button type="button" class="nav-item" x-bind:class="{ active: tab === '{{ $tb['id'] }}' }"
                  x-show="{{ $tb['if'] ?? 'true' }}" x-on:click="go('{{ $tb['id'] }}')">
            <svg class="ico"><use href="#i-{{ $tb['icon'] }}"/></svg>
            <span x-text="$store.i.t('tab.{{ $tb['id'] }}')"></span>
          </button>
        @endforeach
      </nav>
    </template>

    <div class="side-foot">
      <div class="org-card" x-show="$store.app.org" x-cloak>
        <span class="avatar" x-text="$store.app.org ? $store.app.org.name.slice(0, 1).toUpperCase() : ''"></span>
        <div class="grow">
          <b x-text="$store.app.org ? $store.app.org.name : ''"></b>
          <small x-text="$store.app.org ? $store.i.t('status.org_' + $store.app.org.status) : ''"></small>
        </div>
      </div>
      @include('partials.lang')
      <button type="button" class="btn ghost sm" x-on:click="logout()">
        <svg class="ico"><use href="#i-logout"/></svg><span class="hide-sm" x-text="$store.i.t('common.logout')"></span>
      </button>
    </div>
  </aside>

  <div class="main">
    <header class="page-head">
      <div class="grow">
        @foreach ($tabs as $tb)
          <h1 x-show="ready && $store.app.verified && tab === '{{ $tb['id'] }}'" x-cloak x-text="$store.i.t('tab.{{ $tb['id'] }}')"></h1>
        @endforeach
        <h1 x-show="ready && !$store.app.verified" x-cloak x-text="$store.i.t('chip.{{ $chip }}')"></h1>
        <p x-show="$store.app.org" x-cloak x-text="$store.app.org ? $store.app.org.name : ''"></p>
      </div>
    </header>

    <p class="alert err pad" x-show="loadError" x-cloak x-text="loadError"></p>
    <p class="center muted pad" x-show="!ready && !loadError" x-text="$store.i.t('common.loading')"></p>

    {{-- business not verified yet (or suspended): nothing to do until an admin acts --}}
    <template x-if="ready && !$store.app.verified">
      <div>@include('partials.pending')</div>
    </template>

    <template x-if="ready && $store.app.verified">
      <main class="content">
        @yield('panels')
      </main>
    </template>
  </div>
</div>
@endsection
