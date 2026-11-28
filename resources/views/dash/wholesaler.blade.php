{{-- Seller-side UI for wholesalers and distributors. The "Buy" tab appears only if the trade map lets this type buy (V2). --}}
@extends('layouts.dash', [
  'role' => 'wholesaler', 'home' => '/wholesaler', 'chip' => 'wholesaler',
  'tabs' => [
    ['id' => 'sell',   'icon' => 'box'],
    ['id' => 'orders', 'icon' => 'receipt'],
    ['id' => 'buy',    'icon' => 'search', 'if' => '$store.app.caps.can_buy'],
  ],
])

@section('panels')
  <section x-show="tab === 'sell'">@include('partials.inventory')</section>
  <section x-show="tab === 'orders'">@include('partials.orders')</section>
  <section x-show="tab === 'buy'">
    <template x-if="$store.app.caps.can_buy">@include('partials.shop')</template>
  </section>
@endsection
