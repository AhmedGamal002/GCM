{{-- The driver's home: the welcome card (with "add a trip") and today's trips. His numbers are on the Statistics page. --}}
@extends('layouts/layoutMaster')

@section('title', __('Dashboard'))

@section('vendor-style')
@vite([
  'resources/assets/vendor/libs/datatables-bs5/datatables.bootstrap5.scss',
  'resources/assets/vendor/libs/datatables-responsive-bs5/responsive.bootstrap5.scss',
  'resources/assets/vendor/libs/datatables-buttons-bs5/buttons.bootstrap5.scss'
])
@endsection

@section('page-style')
@vite(['resources/assets/vendor/scss/pages/app-dashboard.scss'])
@endsection

@section('vendor-script')
@vite([
  'resources/assets/vendor/libs/moment/moment.js',
  'resources/assets/vendor/libs/datatables-bs5/datatables-bootstrap5.js'
])
@endsection

@section('page-script')
@include('tenant.trips.driver._trips-table-config', ['today' => true])
@vite(['resources/assets/js/datatables-server-side.js', 'resources/assets/js/app-driver-trip-list.js'])
@endsection

@section('content')
<div class="row g-6 gcm-dashboard">
  <div class="col-12">
    @include('tenant.dashboard._welcome')
  </div>
  <div class="col-12">
    <div class="card">
      <div class="card-header border-bottom">
        <h5 class="db-card-title mb-0">{{ __('Today\'s trips') }}</h5>
      </div>
      @include('tenant.trips.driver._trips-table')
    </div>
  </div>
</div>
@endsection
