@extends('layouts.dash', [
  'role' => 'retailer', 'home' => '/retailer', 'chip' => 'pharmacy',
  'tabs' => [
    ['id' => 'home',   'icon' => 'home'],
    ['id' => 'orders', 'icon' => 'receipt'],
    ['id' => 'sell',   'icon' => 'box'],
    ['id' => 'buy',    'icon' => 'store'],
    ['id' => 'credit', 'icon' => 'wallet'],
  ],
])

@section('panels')
  <section x-show="tab === 'home'">@include('partials.home')</section>
  <section x-show="tab === 'orders'">@include('partials.orders')</section>
  <section x-show="tab === 'sell'">@include('partials.inventory')</section>
  <section x-show="tab === 'buy'">@include('partials.shop')</section>
  <section x-show="tab === 'credit'">@include('partials.credit')</section>
@endsection
