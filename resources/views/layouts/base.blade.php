<!DOCTYPE html>
<html lang="so">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="ch-currency" content="{{ config('caafihub.currency') }}">
  <meta name="ch-min-shelf" content="{{ config('caafihub.min_shelf_days') }}">
  <meta name="theme-color" content="#1e66d0">
  <link rel="preload" href="/assets/vendor/fonts/onest-latin-700-normal.woff2" as="font" type="font/woff2" crossorigin>
  <title>@yield('title', 'CaafiHub')</title>
  <link rel="stylesheet" href="/assets/css/app.css">
  {{-- Order matters: dictionary -> core -> components must be registered before Alpine starts --}}
  <script src="/assets/js/i18n.js" defer></script>
  <script src="/assets/js/core.js" defer></script>
  <script src="/assets/js/components.js" defer></script>
  @stack('scripts')
  <script src="/assets/vendor/alpine-3.14.8.min.js" defer></script>
  <style>[x-cloak]{display:none !important}</style>
</head>
<body data-role="@yield('role', 'public')">
  @include('partials.icons')
  @yield('body')

  @include('partials.confirm')
  <div class="toasts" aria-live="polite" x-data>
    <template x-for="t in $store.app.toasts" x-bind:key="t.id">
      <div class="toast" x-bind:class="t.type" x-text="t.msg"></div>
    </template>
  </div>
</body>
</html>
