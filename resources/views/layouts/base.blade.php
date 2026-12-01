<!DOCTYPE html>
<html lang="so">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="ch-currency" content="{{ config('caafihub.currency') }}">
  <meta name="ch-min-shelf" content="{{ config('caafihub.min_shelf_days') }}">
  <meta name="theme-color" content="#0f2a2e">
  <title>@yield('title', 'CaafiHub')</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource-variable/plus-jakarta-sans@5.1.0/index.css">
  <link rel="stylesheet" href="/assets/css/app.css">
  {{-- Order matters: dictionary -> core -> components must be registered before Alpine starts --}}
  <script src="/assets/js/i18n.js" defer></script>
  <script src="/assets/js/core.js" defer></script>
  <script src="/assets/js/components.js" defer></script>
  <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js" defer></script>
  <style>[x-cloak]{display:none !important}</style>
</head>
<body data-role="@yield('role', 'public')">
  @include('partials.icons')
  @yield('body')

  <div class="toasts" aria-live="polite">
    <template x-for="t in $store.app.toasts" x-bind:key="t.id">
      <div class="toast" x-bind:class="t.type" x-text="t.msg"></div>
    </template>
  </div>
</body>
</html>
