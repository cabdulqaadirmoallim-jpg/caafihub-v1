@extends('layouts.dash', [
  'role' => 'admin', 'home' => '/admin', 'chip' => 'admin', 'dark' => 'dark',
  'tabs' => [
    ['id' => 'overview',  'icon' => 'chart',   'if' => "\$store.app.canTab('overview')"],
    ['id' => 'review',    'icon' => 'shield',  'if' => "\$store.app.canTab('review')"],
    ['id' => 'orgs',      'icon' => 'store',   'if' => "\$store.app.canTab('orgs')"],
    ['id' => 'orders',    'icon' => 'receipt', 'if' => "\$store.app.canTab('orders')"],
    ['id' => 'fees',      'icon' => 'wallet',  'if' => "\$store.app.canTab('fees')"],
    ['id' => 'risk',      'icon' => 'alert',   'if' => "\$store.app.canTab('risk')"],
    ['id' => 'trade',     'icon' => 'sliders', 'if' => "\$store.app.canTab('trade')"],
    ['id' => 'medicines', 'icon' => 'pill',    'if' => "\$store.app.canTab('medicines')"],
    ['id' => 'log',       'icon' => 'list',    'if' => "\$store.app.canTab('log')"],
  ],
])

@section('panels')
  @include('partials.admin')
  @include('partials.admin-fees')
@endsection
