@extends('layouts.dash', [
  'role' => 'retailer', 'home' => '/retailer', 'chip' => 'pharmacy',
  'tabs' => [
    ['id' => 'buy',    'icon' => 'search'],
    ['id' => 'sell',   'icon' => 'box'],
    ['id' => 'orders', 'icon' => 'receipt'],
  ],
])

@section('panels')
  <section x-show="tab === 'buy'">@include('partials.shop')</section>
  <section x-show="tab === 'sell'">@include('partials.inventory')</section>
  <section x-show="tab === 'orders'">@include('partials.orders')</section>
@endsection
