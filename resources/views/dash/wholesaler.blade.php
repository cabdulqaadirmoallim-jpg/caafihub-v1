{{-- Supplier workspace for wholesalers, distributors and manufacturers. "Buy stock" appears when the trade map lets this
     type buy (wholesalers buy from distributors and manufacturers; distributors buy from manufacturers). --}}
@extends('layouts.dash', [
  'role' => 'wholesaler', 'home' => '/wholesaler', 'chip' => 'seller', 'dark' => 'dark',
  'tabs' => [
    ['id' => 'orders', 'icon' => 'receipt'],
    ['id' => 'home',   'icon' => 'home'],
    ['id' => 'sell',   'icon' => 'box'],
    ['id' => 'credit', 'icon' => 'wallet'],
    ['id' => 'buy',    'icon' => 'store', 'if' => '$store.app.caps.can_buy'],
  ],
])

@section('panels')
  <section x-show="tab === 'orders'">@include('partials.orders')</section>
  <section x-show="tab === 'home'">@include('partials.home')</section>
  <section x-show="tab === 'sell'">@include('partials.inventory')</section>
  <section x-show="tab === 'credit'">@include('partials.credit')</section>
  <section x-show="tab === 'buy'">
    <template x-if="$store.app.caps.can_buy">@include('partials.shop')</template>
  </section>
@endsection
