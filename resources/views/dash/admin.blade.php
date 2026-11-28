@extends('layouts.dash', [
  'role' => 'admin', 'home' => '/admin', 'chip' => 'admin',
  'tabs' => [
    ['id' => 'overview',  'icon' => 'home'],
    ['id' => 'orgs',      'icon' => 'shield'],
    ['id' => 'trade',     'icon' => 'sliders'],
    ['id' => 'medicines', 'icon' => 'pill'],
  ],
])

@section('panels')
  @include('partials.admin')
@endsection
