@extends('layouts/layoutMaster')

@section('title', 'Browser components')

@section('vendor-style')
@vite(['resources/assets/vendor/libs/select2/select2.scss'])
@endsection

@section('vendor-script')
@vite(['resources/assets/vendor/libs/select2/select2.js'])
@endsection

@section('page-script')
@vite('resources/assets/js/dev-components.js')
@endsection

@section('content')

{{-- Developer try-out page (SHOW_COMPONENT_DEMOS, never in production): English only on purpose, like the Platform pages. --}}
@include('_partials.breadcrumb', ['pageTitle' => 'Browser components', 'breadcrumbs' => [
  ['title' => 'Components'],
]])

<div class="alert alert-info">
  The camera and the location need HTTPS (or localhost) and a real device to be tried properly — open this page on a phone.
</div>

<div class="card mb-6">
  <h5 class="card-header">1. Live location → Google Maps link</h5>
  <div class="card-body">
    <button type="button" class="btn btn-primary" id="demo-geo-btn"><i class="ti ti-map-pin me-1"></i>Get my location</button>
    <div class="mt-4 d-none" id="demo-geo-result">
      <p class="mb-1">Coordinates: <span dir="ltr" id="demo-geo-coords"></span> (±<span id="demo-geo-accuracy"></span> m)</p>
      <a href="#" target="_blank" rel="noopener" id="demo-geo-link">Open in Google Maps</a>
    </div>
    <div class="text-danger mt-3 d-none" id="demo-geo-error"></div>
  </div>
</div>

<div class="card mb-6">
  <h5 class="card-header">2. Live camera with a stamp (date, time and the lines below)</h5>
  <div class="card-body">
    <div class="mb-3">
      <label class="form-label" for="demo-cam-lines">Stamped lines (one per row)</label>
      <textarea class="form-control" id="demo-cam-lines" rows="2">Site: RITZ / ريتز
Vehicle: LTA 8702</textarea>
    </div>
    <button type="button" class="btn btn-primary" id="demo-cam-btn"><i class="ti ti-camera me-1"></i>Open camera</button>
    <div class="mt-4 d-none" id="demo-cam-result">
      <p class="mb-2 text-muted small" id="demo-cam-info"></p>
      <img id="demo-cam-img" alt="" class="img-fluid rounded border" style="max-height: 360px" />
    </div>
    <div class="text-danger mt-3 d-none" id="demo-cam-error"></div>
  </div>
</div>

<div class="card mb-6">
  <h5 class="card-header">3. Signature pad (PNG, up to 2 MB)</h5>
  <div class="card-body">
    <div id="demo-signature" style="max-width: 600px"></div>
    <div class="mt-3 d-flex gap-2">
      <button type="button" class="btn btn-label-secondary" id="demo-sig-clear"><i class="ti ti-eraser me-1"></i>Clear</button>
      <button type="button" class="btn btn-primary" id="demo-sig-export" disabled><i class="ti ti-check me-1"></i>Export PNG</button>
    </div>
    <div class="mt-4 d-none" id="demo-sig-result">
      <p class="mb-2 text-muted small" id="demo-sig-info"></p>
      <img id="demo-sig-img" alt="" class="border rounded" style="background: repeating-conic-gradient(#eee 0 25%, #fff 0 50%) 0 / 16px 16px; max-width: 100%" />
    </div>
    <div class="text-danger mt-3 d-none" id="demo-sig-error"></div>
  </div>
</div>

<div class="card mb-6">
  <h5 class="card-header">4. Trip form lists (cascading, from /api/v1/trips/options/*)</h5>
  <div class="card-body">
    <div class="form-check form-switch mb-4">
      <input class="form-check-input" type="checkbox" id="demo-trip-needs-po" checked />
      <label class="form-check-label" for="demo-trip-needs-po">The trip needs a purchase order</label>
    </div>
    <div class="row g-4" id="demo-trip-lists">
      @foreach ([
        'driver_id' => 'Driver', 'vehicle_id' => 'Vehicle', 'company_id' => 'Company', 'project_id' => 'Project',
        'purchase_order_id' => 'Purchase order', 'main_service_id' => 'Main service', 'sub_service_id' => 'Sub-service',
        'going_asset_id' => 'Going container', 'returning_asset_id' => 'Returning container',
        'intermediate_facility_id' => 'Intermediate facility', 'client_approver_id' => 'Client approver', 'gcm_approver_id' => 'GCM approver',
      ] as $field => $label)
        <div class="col-md-4">
          <label class="form-label" for="demo-trip-{{ $field }}">{{ $label }}</label>
          <select id="demo-trip-{{ $field }}" data-field="{{ $field }}" class="form-select" data-placeholder="—"><option value=""></option></select>
        </div>
      @endforeach
    </div>
    <pre class="mt-4 mb-0 small bg-lighter p-3 rounded" id="demo-trip-log" style="max-height: 220px; overflow:auto" dir="ltr"></pre>
  </div>
</div>
@endsection
