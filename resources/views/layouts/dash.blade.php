@extends('layouts.base')
@section('role', $role)
@section('title', 'CaafiHub')

{{-- expects: $role, $home, $chip (i18n key suffix), $tabs = [['id','icon','if'?], ...] and a @section('panels') --}}
@section('body')
<div class="shell"
     x-data="dash('{{ $home }}', '{{ implode(',', array_column($tabs, 'id')) }}')"
     x-on:ch-goto.window="go($event.detail)">

  <header class="topbar">
    <a class="brand" href="{{ $home }}"><span class="logo"><svg class="ico"><use href="#i-clinic"/></svg></span> CaafiHub</a>
    @if ($chip === 'seller'){{-- suppliers: show the real type (wholesaler / distributor / manufacturer) --}}
      <span class="chip role-chip" x-text="$store.app.org ? $store.i.t('type.' + $store.app.org.org_type) : $store.i.t('chip.seller')"></span>
    @else
      <span class="chip role-chip" x-text="$store.i.t('chip.{{ $chip }}')"></span>
    @endif
    <div class="spacer"></div>
    <span class="org-name" x-show="$store.app.org" x-text="$store.app.org ? $store.app.org.name : ''"></span>
    @include('partials.lang')
    <button type="button" class="btn ghost sm" x-on:click="logout()">
      <svg class="ico"><use href="#i-logout"/></svg><span class="hide-sm" x-text="$store.i.t('common.logout')"></span>
    </button>
  </header>

  <p class="alert err pad" x-show="loadError" x-cloak x-text="loadError"></p>
  <p class="center muted pad" x-show="!ready && !loadError" x-text="$store.i.t('common.loading')"></p>

  {{-- businesses without a location: buyers search by area, so ask once --}}
  <template x-if="ready && $store.app.org && $store.app.org.org_type !== 'customer' && !$store.app.org.district">
    <div class="pad">@include('partials.location')</div>
  </template>

  {{-- business not verified yet (or suspended): nothing to do until an admin acts --}}
  <template x-if="ready && !$store.app.verified">
    <div>@include('partials.pending')</div>
  </template>

  <template x-if="ready && $store.app.verified">
    <div>
      <nav class="tabs" aria-label="Sections">
        @foreach ($tabs as $tb)
          <button type="button" class="tab" x-bind:class="{ active: tab === '{{ $tb['id'] }}' }"
                  x-show="{{ $tb['if'] ?? 'true' }}" x-on:click="go('{{ $tb['id'] }}')">
            <svg class="ico"><use href="#i-{{ $tb['icon'] }}"/></svg>
            <span x-text="$store.i.t('tab.{{ $tb['id'] }}')"></span>
          </button>
        @endforeach
      </nav>
      <main class="content">
        @yield('panels')
      </main>
    </div>
  </template>
</div>
@endsection
