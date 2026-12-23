@extends('layouts/layoutMaster')

@section('title', __('My trips'))

@section('vendor-style')
@vite([
  'resources/assets/vendor/libs/datatables-bs5/datatables.bootstrap5.scss',
  'resources/assets/vendor/libs/datatables-responsive-bs5/responsive.bootstrap5.scss',
  'resources/assets/vendor/libs/datatables-buttons-bs5/buttons.bootstrap5.scss'
])
@endsection

@section('vendor-script')
@vite([
  'resources/assets/vendor/libs/moment/moment.js',
  'resources/assets/vendor/libs/datatables-bs5/datatables-bootstrap5.js'
])
@endsection

@section('page-script')
@include('tenant.trips.driver._trips-table-config')
@vite(['resources/assets/js/datatables-server-side.js', 'resources/assets/js/app-driver-trip-list.js'])
@endsection

@section('content')

@include('_partials.breadcrumb', ['pageTitle' => __('My trips'), 'breadcrumbs' => [
  ['title' => __('Trips'), 'url' => route('app-driver-trip-list')],
  ['title' => __('List')],
]])

<div class="card">
  <div class="card-header border-bottom">
    <div class="row g-4">
      <div class="col-md-4 dt_status"></div>
    </div>
  </div>
  @include('tenant.trips.driver._trips-table')
</div>

@endsection
