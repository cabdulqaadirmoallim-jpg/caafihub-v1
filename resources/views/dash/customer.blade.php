@extends('layouts.store', [
  'role' => 'customer', 'home' => '/customer', 'chip' => 'customer',
  'tabs' => [
    ['id' => 'shop',   'icon' => 'search'],
    ['id' => 'orders', 'icon' => 'receipt'],
  ],
])

@section('panels')
  <section x-show="tab === 'shop'">@include('partials.shop')</section>
  <section x-show="tab === 'orders'">@include('partials.orders')</section>
@endsection
