{{-- A clinic is a retailer-type organization (same trade rules); this UI is buy-focused. --}}
@extends('layouts.dash', [
  'role' => 'clinic', 'home' => '/clinic', 'chip' => 'clinic',
  'tabs' => [
    ['id' => 'buy',    'icon' => 'search'],
    ['id' => 'orders', 'icon' => 'receipt'],
    ['id' => 'credit', 'icon' => 'wallet'],
  ],
])

@section('panels')
  <section x-show="tab === 'buy'">@include('partials.shop')</section>
  <section x-show="tab === 'orders'">@include('partials.orders')</section>
  <section x-show="tab === 'credit'">@include('partials.credit')</section>
@endsection
