@extends('layouts/layoutMaster')

@section('title', __('Dashboard'))

@section('vendor-style')
@vite(['resources/assets/vendor/libs/apex-charts/apex-charts.scss'])
@endsection

@section('page-style')
@vite(['resources/assets/vendor/scss/pages/app-dashboard.scss'])
@endsection

@section('vendor-script')
@vite([
  'resources/assets/vendor/libs/moment/moment.js',
  'resources/assets/vendor/libs/apex-charts/apexcharts.js'
])
@endsection

@php
  $dashboardUser = auth()->user();
  $dashboardImg = fn (string $name) => asset('assets/img/dashboard/'.$name.'.png');
@endphp

@section('page-script')
<script>
  window.dashboardConfig = {
    urls: {
      notifications: @json(route('app-notifications'))
    },
    images: {
      trips: @json($dashboardImg('trips')),
      drivers: @json($dashboardImg('drivers')),
      vehicles: @json($dashboardImg('vehicles')),
      containers: @json($dashboardImg('containers')),
      tanks: @json($dashboardImg('tanks'))
    },
    t: {
      trips_chart: @json(__('Trips')),
      trip_word: @json(__('trips (unit)')),
      trips_word: @json(__('trips')),
      total: @json(__('Total:')),
      // a contractor user's resources are his contractor's, not the whole system's
      resources_scope: @json($dashboardUser->isContractorUser() ? __('Across your company') : __('Across the system')),
      today_trips_title: @json(__('Today\'s trips statistics')),
      drivers_title: @json(__('Drivers statistics')),
      vehicles_title: @json(__('Vehicles statistics')),
      containers_title: @json(__('Containers statistics')),
      tanks_title: @json(__('Tanks statistics')),
      driver_unit: @json(__('drivers (unit)')),
      vehicle_unit: @json(__('vehicles (unit)')),
      container_unit: @json(__('containers (unit)')),
      tank_unit: @json(__('tanks (unit)')),
      active: @json(__('Active')),
      active_f: @json(__('Active (feminine)')),
      on_vacation: @json(__('On Vacation')),
      on_maintenance: @json(__('On Maintenance')),
      account_deactivated: @json(__('Account deactivated')),
      deactivated_f: @json(__('Deactivated (feminine)')),
      available: @json(__('Available')),
      in_projects: @json(__('In projects (assets)')),
      completed_trips: @json(__('Completed trips')),
      valid: @json(__('Contracts in force')),
      near_exhaustion: @json(__('Contracts about to run out')),
      exhausted: @json(__('Ended contracts')),
      no_notifications: @json(__('No notifications yet.')),
      no_trips: @json(__('No trips yet.')),
      new_label: @json(__('New')),
      slide: @json(__('Slide'))
    }
  };
</script>
@vite(['resources/assets/js/app-dashboard.js'])
@endsection

@section('content')
<div class="row g-6 gcm-dashboard" id="db-root">

  {{-- ===== Row 1: welcome · today's total · the statistics slider ===== --}}
  <div class="col-12" id="db-welcome-col">
    <div class="card h-100 db-welcome overflow-hidden">
      <div class="card-body d-flex justify-content-between gap-4 position-relative">
        <div class="db-welcome-text">
          <div class="avatar avatar-md mb-3">
            <span class="avatar-initial rounded bg-label-primary"><i class="ti ti-users ti-26px"></i></span>
          </div>
          <h4 class="db-welcome-name mb-1">{{ __('Welcome back') }} {{ $dashboardUser->name }}</h4>
          <p class="db-welcome-role mb-2">{{ $dashboardUser->roleLabel() }} &mdash; {{ $dashboardUser->tenant->name }}</p>
          <a href="{{ route('pages-account-settings-account') }}" class="db-welcome-profile d-inline-flex align-items-center gap-1">
            <i class="ti ti-user-edit"></i><span>{{ __('Manage your profile') }}</span>
          </a>
        </div>
        {{-- FRD §1.14: the driver creates his trips from his dashboard. --}}
        @can('createAsDriver', \App\Models\Trip::class)
          <a href="{{ route('app-driver-trip-add') }}" class="btn btn-outline-primary db-add-trip flex-column flex-shrink-0 align-self-center">
            <img src="{{ $dashboardImg('add-trip') }}" alt="" class="db-add-trip-img">
            <span>{{ __('Add a new trip') }}</span>
          </a>
        @endcan
      </div>
      {{-- a still decoration, not data (ق4) --}}
      <svg class="db-wave" viewBox="0 0 400 60" preserveAspectRatio="none" aria-hidden="true">
        <defs>
          <linearGradient id="db-wave-fill" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="currentColor" stop-opacity="0.22" />
            <stop offset="1" stop-color="currentColor" stop-opacity="0.02" />
          </linearGradient>
        </defs>
        <path d="M0,30 C30,30 40,52 70,50 C100,48 105,18 130,18 C160,18 170,40 200,38 C230,36 240,26 265,28 C295,30 300,48 330,46 C360,44 370,10 400,8 L400,60 L0,60 Z" fill="url(#db-wave-fill)" />
        <path d="M0,30 C30,30 40,52 70,50 C100,48 105,18 130,18 C160,18 170,40 200,38 C230,36 240,26 265,28 C295,30 300,48 330,46 C360,44 370,10 400,8" fill="none" stroke="currentColor" stroke-width="1.6" vector-effect="non-scaling-stroke" />
      </svg>
    </div>
  </div>

  <div class="col-md-6 col-12 d-none" id="db-today-col">
    <div class="card h-100 db-today overflow-hidden">
      <div class="card-body pb-0 d-flex justify-content-between gap-3">
        <div>
          <div class="avatar avatar-md mb-3">
            <span class="avatar-initial rounded bg-label-success"><i class="ti ti-route ti-26px"></i></span>
          </div>
          <h5 class="db-today-title mb-1">{{ __('Today\'s total trips') }}</h5>
          <p class="db-stamp mb-0" dir="ltr" data-db-stamp></p>
        </div>
        <div class="text-center align-self-center">
          <div class="db-today-count" id="db-today-count">0</div>
          <div class="db-today-unit">{{ __('trips (unit)') }}</div>
        </div>
      </div>
      <div id="db-today-chart" class="db-sparkline"></div>
    </div>
  </div>

  <div class="col-12 d-none" id="db-slider-col">
    <div id="db-slider" class="carousel slide card h-100 bg-primary db-slider" data-bs-ride="carousel" data-bs-interval="6000">
      <div class="carousel-indicators db-slider-dots" id="db-slider-dots"></div>
      <div class="carousel-inner h-100" id="db-slides"></div>
    </div>
  </div>

  {{-- ===== Row 2: the trips over the last 30 days · the trips over all time ===== --}}
  <div class="col-xxl-6 col-12 d-none" id="db-trips-card">
    <div class="card h-100">
      <div class="card-header pb-0">
        <h5 class="db-card-title mb-1">{{ __('Trips and their statuses') }}</h5>
        <p class="db-card-subtitle mb-0">{{ __('Over the last 30 days') }}</p>
      </div>
      <div class="card-body pt-2"><div id="db-trips-chart"></div></div>
    </div>
  </div>
  <div class="col-xxl-6 col-12 d-none" id="db-overall-card">
    <div class="card h-100">
      <div class="card-header pb-0">
        <h5 class="db-card-title mb-1">{{ __('Trips and their statuses') }}</h5>
        <p class="db-card-subtitle mb-0">{{ __('Over the whole period') }}</p>
      </div>
      <div class="card-body">
        <div class="row g-4 align-items-center">
          <div class="col-md-8 col-12">
            <div class="db-overall-total" id="db-overall-total">0</div>
            <p class="db-overall-caption mb-5">{{ __('trips recorded in the system') }}</p>
            <div class="row g-4" id="db-overall-statuses"></div>
          </div>
          <div class="col-md-4 col-12"><div id="db-overall-gauge"></div></div>
        </div>
      </div>
    </div>
  </div>

  {{-- ===== Row 3: purchase orders · the main services' share ===== --}}
  <div class="col-xxl-6 col-12 d-none" id="db-pos">
    <div class="card h-100">
      <div class="card-body">
        <div class="d-flex justify-content-between gap-4">
          <div>
            <h5 class="db-card-title mb-1">{{ __('Contracts statistics') }}</h5>
            <p class="db-card-subtitle mb-6">{{ __('Over the whole period') }}</p>
            <div class="d-flex flex-wrap align-items-center gap-3 mb-2">
              <span class="db-po-total"><span id="db-po-count">0</span> <span class="db-po-total-word">{{ __('contracts (unit)') }}</span></span>
              <span class="badge db-cost-pill db-cost-pill-total" id="db-po-cost"></span>
            </div>
            <p class="db-card-subtitle mb-0" id="db-po-caption">{{ __('Total number of contracts and their cost by status') }}</p>
          </div>
          <img src="{{ $dashboardImg('contracts') }}" alt="" class="db-po-img d-none d-sm-block">
        </div>
        <div class="border rounded mt-6 p-4">
          <div class="row g-4" id="db-po-statuses"></div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-xxl-6 col-12 d-none" id="db-services-card">
    <div class="card h-100">
      <div class="card-header pb-0">
        <h5 class="db-card-title mb-1">{{ __('Main services distribution') }}</h5>
        <p class="db-card-subtitle mb-0">{{ __('Across the approved trips') }}</p>
      </div>
      <div class="card-body"><div id="db-services-chart"></div></div>
    </div>
  </div>

  {{-- ===== Row 4: the latest ten notifications of the user (as it was) ===== --}}
  <div class="col-12">
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">{{ __('Latest notifications') }}</h5>
        <a href="{{ route('app-notifications') }}" class="btn btn-sm btn-label-primary">{{ __('View all notifications') }}</a>
      </div>
      <div class="table-responsive">
        <table class="table mb-0">
          <thead class="border-top">
            <tr>
              <th>{{ __('Date & Time') }}</th>
              <th>{{ __('Notification type') }}</th>
              <th>{{ __('Notification details') }}</th>
            </tr>
          </thead>
          <tbody id="db-notifications"></tbody>
        </table>
      </div>
    </div>
  </div>
</div>
@endsection
