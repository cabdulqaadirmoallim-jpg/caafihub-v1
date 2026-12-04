@extends('layouts.dash', [
  'role' => 'admin', 'home' => '/admin', 'chip' => 'admin', 'dark' => 'dark',
  'tabs' => [
    ['id' => 'overview',  'icon' => 'chart'],
    ['id' => 'review',    'icon' => 'shield'],
    ['id' => 'orgs',      'icon' => 'store'],
    ['id' => 'trade',     'icon' => 'sliders'],
    ['id' => 'medicines', 'icon' => 'pill'],
    ['id' => 'log',       'icon' => 'list'],
  ],
])

@section('panels')
  @include('partials.admin')
@endsection
