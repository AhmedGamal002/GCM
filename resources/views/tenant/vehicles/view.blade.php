@extends('layouts/layoutMaster')

@section('title', __('Vehicle Details'))

@section('page-style')
@vite([
  'resources/assets/vendor/scss/pages/page-user-view.scss',
  'resources/assets/vendor/libs/datatables-bs5/datatables.bootstrap5.scss',
  'resources/assets/vendor/libs/datatables-responsive-bs5/responsive.bootstrap5.scss',
  'resources/assets/vendor/libs/datatables-buttons-bs5/buttons.bootstrap5.scss',
  'resources/assets/vendor/libs/select2/select2.scss'
])
@endsection

@section('vendor-script')
@vite([
  'resources/assets/vendor/libs/moment/moment.js',
  'resources/assets/vendor/libs/datatables-bs5/datatables-bootstrap5.js',
  'resources/assets/vendor/libs/select2/select2.js'
])
@endsection

@section('page-script')
<script>
  // Status changes are for whoever may manage this kind of record (the auditor only views).
  window.gcmCanManage = @json(auth()->user()->can('create', \App\Models\Vehicle::class));
  
  window.vehicleViewTranslations = {
    container: @json(__('Container')),
    tank: @json(__('Tank')),
    active: @json(__('Active')),
    on_maintenance: @json(__('On Maintenance')),
    deactivated: @json(__('Deactivated')),
    status_updated: @json(__('Vehicle status updated successfully.')),
    saved: @json(__('Changes saved successfully.')),
    generic_error: @json(__('Something went wrong. Please try again.')),
    gcm: @json(__('GCM')),
    edit_url_base: @json(url('/app/vehicle/edit')),
    contractor_view_url_base: @json(auth()->user()->can('viewAny', \App\Models\Contractor::class) ? url('/app/contractor/view') : null),
    contractor: @json(__('Contractor')),
    last_updated_by: @json(__('Last updated by :name — :at')),
    doc_labels: {
      registration_card: @json(__('Registration card')),
      fitness_document: @json(__('Fitness document')),
      inspection_certificate: @json(__('Inspection certificate')),
      insurance: @json(__('Vehicle insurance')),
      entry_permit: @json(__('Truck entry permit'))
    },
    search: @json(__('Search')),
    no_documents: @json(__('No documents recorded for this vehicle.')),
    no_entry_permits_v: @json(__('No entry permits recorded for this vehicle.')),
    info: @json(__('Showing _START_ to _END_ of _TOTAL_ entries')),
    info_empty: @json(__('Showing 0 to 0 of 0 entries'))
  };
  window.vehicleViewId = {{ $vehicleId }};
</script>
@vite(['resources/assets/js/datatables-server-side.js', 'resources/assets/js/app-vehicle-view.js'])
@endsection

@section('content')

@include('_partials.breadcrumb', ['updatedId' => 'vv-updated-by', 'pageTitle' => __('Vehicle Details'), 'breadcrumbs' => [
  ['title' => __('Vehicles'), 'url' => route('app-vehicle-list')],
  ['title' => __('View')],
]])

<div id="vehicle-view-status" class="alert alert-success d-none"></div>
<div id="vehicle-view-error" class="alert alert-danger d-none"></div>

<div class="row">
  <div class="col-xl-4 col-lg-5">
    <div class="card mb-6">
      <div class="card-body text-center py-6" id="vehicle-view-loading">
        <div class="spinner-border" role="status"></div>
      </div>
      <div class="card-body pt-12 d-none" id="vehicle-view-content">
        <div class="d-flex align-items-center flex-column">
          <img id="vv-photo" class="img-fluid rounded mb-4" style="width: 100%; height: 260px; object-fit: cover" alt="Vehicle" />
          <h5 class="mb-1" id="vv-plate"></h5>
          <span class="badge" id="vv-status"></span>
        </div>

        <h5 class="pb-4 border-bottom mb-4 mt-6">{{ __('Details') }}</h5>

        <ul class="list-unstyled mb-6">
          <li class="mb-2"><span class="h6">{{ __('Category') }}:</span> <span id="vv-category"></span></li>
          <li class="mb-2"><span class="h6">{{ __('Embedded container') }}:</span> <span id="vv-embedded"></span></li>
          <li class="mb-2"><span class="h6">{{ __('Affiliation') }}:</span> <span id="vv-affiliation"></span></li>
          <li class="mb-2"><span class="h6">{{ __('Entity') }}:</span> <span id="vv-entity"></span></li>
        </ul>
        <div id="vv-additional-wrapper" class="mb-6 d-none">
          <span class="h6 d-block mb-2">{{ __('Additional Data') }}:</span>
          <div id="vv-additional"></div>
        </div>
        <div class="d-flex justify-content-center">
          <a href="#" id="vv-edit-link" class="btn btn-primary me-4">{{ __('Edit') }}</a>
          <a href="{{ route('app-vehicle-list') }}" class="btn btn-label-secondary">{{ __('Back to list') }}</a>
        </div>
      </div>
    </div>
  </div>

  <div class="col-xl-8 col-lg-7">
    <div class="card mb-6 d-none" id="vehicle-photos-card">
      <h5 class="card-header">{{ __('Vehicle Photos') }}</h5>
      <div class="card-body">
        <div class="row g-4">
          <div class="col-sm-6">
            <span class="h6 d-block mb-2">{{ __('Front view') }}</span>
            <div id="vv-photo-front"></div>
          </div>
          <div class="col-sm-6">
            <span class="h6 d-block mb-2">{{ __('Back view') }}</span>
            <div id="vv-photo-back"></div>
          </div>
        </div>
      </div>
    </div>

    <div class="card mb-6 d-none" id="vehicle-docs-card">
      <h5 class="card-header">{{ __('Documents') }}</h5>
      <div class="card-datatable table-responsive">
        <table class="table table-hover mb-0" id="vv-docs-table">
          <thead>
            <tr>
              <th>{{ __('Document') }}</th>
              <th>{{ __('Number') }}</th>
              <th>{{ __('Valid to') }}</th>
              <th>{{ __('Time left') }}</th>
              <th>{{ __('Status') }}</th>
              <th>{{ __('Attachment') }}</th>
            </tr>
          </thead>
          <tbody id="vv-docs-body"></tbody>
        </table>
      </div>
    </div>

    <div class="card mb-6 d-none" id="vehicle-permits-card">
      <h5 class="card-header">{{ __('Truck entry permits') }}</h5>
      <div class="card-datatable table-responsive">
        <table class="table table-hover mb-0" id="vv-permits-table">
          <thead>
            <tr>
              <th>{{ __('Area name') }}</th>
              <th>{{ __('Permit number') }}</th>
              <th>{{ __('Valid to') }}</th>
              <th>{{ __('Time left') }}</th>
              <th>{{ __('Status') }}</th>
              <th>{{ __('Attachment') }}</th>
            </tr>
          </thead>
          <tbody id="vv-permits-body"></tbody>
        </table>
      </div>
    </div>

    <div class="card mb-6">
      <h5 class="card-header">{{ __('Trips') }}</h5>
      <div class="card-body">
        {{-- FRD §1.5: total trips, total waste moved, and the daily rate (trips / days since the vehicle was registered). --}}
        <div class="row g-4 text-center">
          <div class="col-sm-4"><h4 class="mb-1" id="vv-stat-trips">0</h4><span>{{ __('Total trips') }}</span></div>
          <div class="col-sm-4"><h4 class="mb-1" id="vv-stat-tons">0</h4><span>{{ __('Waste moved (ton)') }}</span></div>
          <div class="col-sm-4"><h4 class="mb-1" id="vv-stat-rate">0</h4><span>{{ __('Daily rate (trips / day)') }}</span></div>
        </div>
      </div>
    </div>

    @can('viewAny', \App\Models\Trip::class)
      @include('tenant.trips._entity-trips', ['kind' => 'vehicle', 'entityId' => $vehicleId])
    @endcan

    <div class="card d-none" id="vehicle-status-card">
      <h5 class="card-header">{{ __('Vehicle Status') }}</h5>
      <div class="card-body">
        <div class="alert alert-warning">
          <h5 class="alert-heading mb-1">{{ __('Change this vehicle\'s operational status?') }}</h5>
          <p class="mb-0">{{ __('A vehicle on maintenance or deactivated cannot be selected for a trip.') }}</p>
        </div>
        <form id="vehicleStatusForm">
          <div class="mb-6">
            <div class="form-check form-check-inline">
              <input class="form-check-input" type="radio" name="new_status" id="ns-active" value="active">
              <label class="form-check-label" for="ns-active">{{ __('Active') }}</label>
            </div>
            <div class="form-check form-check-inline">
              <input class="form-check-input" type="radio" name="new_status" id="ns-maintenance" value="on_maintenance">
              <label class="form-check-label" for="ns-maintenance">{{ __('On Maintenance') }}</label>
            </div>
            <div class="form-check form-check-inline">
              <input class="form-check-input" type="radio" name="new_status" id="ns-deactivated" value="deactivated">
              <label class="form-check-label" for="ns-deactivated">{{ __('Deactivated') }}</label>
            </div>
          </div>
          <div class="form-check my-8">
            <input class="form-check-input" type="checkbox" id="vs-confirm" />
            <label class="form-check-label" for="vs-confirm">{{ __('I confirm this status change') }}</label>
          </div>
          <button type="submit" class="btn btn-danger" id="vs-submit" disabled>{{ __('Update Status') }}</button>
        </form>
      </div>
    </div>
  </div>
</div>

@endsection
