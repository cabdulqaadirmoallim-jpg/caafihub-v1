{{-- Supplier UI for wholesalers, distributors and manufacturers. "Buy" appears when the trade map lets this type buy
     (wholesalers buy from distributors and manufacturers; distributors buy from manufacturers). --}}
@extends('layouts.dash', [
  'role' => 'wholesaler', 'home' => '/wholesaler', 'chip' => 'seller',
  'tabs' => [
    ['id' => 'sell',   'icon' => 'box'],
    ['id' => 'orders', 'icon' => 'receipt'],
    ['id' => 'buy',    'icon' => 'search', 'if' => '$store.app.caps.can_buy'],
    ['id' => 'credit', 'icon' => 'wallet'],
  ],
])

@section('panels')
  <section x-show="tab === 'sell'">@include('partials.inventory')</section>
  <section x-show="tab === 'orders'">@include('partials.orders')</section>
  <section x-show="tab === 'buy'">
    <template x-if="$store.app.caps.can_buy">@include('partials.shop')</template>
  </section>
  <section x-show="tab === 'credit'">@include('partials.credit')</section>
@endsection
