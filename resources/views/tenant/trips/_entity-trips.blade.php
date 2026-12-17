{{--
  The trips of ONE vehicle / driver / contractor / client company / project / main service / sub service / PO, for its
  details page (FRD V01.14 §1.5 / §1.6; the 12-12 PH03 sheet: row 6 the contractor — row 7 of the 12-10 one —, rows 5 / 7 / 10 / 11 / 12 the company / project / main service / sub service / PO). Params: $kind (a key of $fixed below), $entityId.
  Rows come from /api/v1/trips with that entity's id fixed (trip/entity-trips.js; a contractor's = Trip::scopeInvolvingContractor,
  a PO's = the trips on its items, and only for whoever may open that PO), so who sees which trip and which fields is the
  trips list's own rule. A column or a picker the page already fixes is left out (the client on a company's page, the
  client and the project on a project's or a PO's…); the pickers read lists only GCM staff may read, so no other role
  gets them. A row opens the trip page of the viewer's role.
--}}
@php
  $viewer = auth()->user();
  $fixed = [
    'vehicle' => 'vehicle_id',
    'driver' => 'driver_id',
    'contractor' => 'contractor_id',
    'company' => 'company_id',
    'project' => 'project_id',
    'main_service' => 'main_service_id',
    'sub_service' => 'sub_service_id',
    'purchase_order' => 'purchase_order_id',
  ][$kind];
  // the columns of a row besides its No., date and status: whatever the page doesn't fix already
  $columns = [
    'driver' => $kind !== 'driver',
    'vehicle' => $kind !== 'vehicle',
    'client' => ! in_array($kind, ['company', 'project', 'purchase_order'], true),
    'project' => ! in_array($kind, ['project', 'purchase_order'], true),
  ];
  // the pickers next to the dates and the status (three at most, one row), for GCM staff only
  $pickers = $viewer->hasAnyRole(['system_admin', 'data_entry', 'auditor']) ? [
    'vehicle' => ['company', 'project', 'driver'],
    'driver' => ['company', 'project', 'service'],
    'contractor' => ['company', 'project', 'service'],
    'company' => ['project', 'driver', 'service'],
    'project' => ['driver', 'service'],
    'main_service' => ['company', 'project', 'driver'],
    'sub_service' => ['company', 'project', 'driver'],
    'purchase_order' => ['driver', 'service'],
  ][$kind] : [];
  $viewUrlBase = match (true) {
    $viewer->isContractorUser() => url('/app/contractor-trip/view'),
    $viewer->isClient() => url('/app/client-trip/view'),
    default => url('/app/trip/view'),
  };
@endphp

<script>
  window.entityTripsConfig = {
    kind: @json($kind),
    entityId: {{ (int) $entityId }},
    fixedParam: @json($fixed),
    columns: @json($columns),
    pickers: @json($pickers),
    viewUrlBase: @json($viewUrlBase),
    t: {
      statuses: @json(collect(\App\Models\Trip::STATUSES)->mapWithKeys(fn ($s) => [$s => \App\Models\Trip::statusLabel($s)])),
      driver: @json(__('Driver')),
      vehicle: @json(__('Vehicle')),
      view: @json(__('View')),
      search: @json(__('Search Trip')),
      no_trips: @json(__('No trips found.')),
      no_permission: @json(__("You don't have permission to view this data.")),
      export: @json(__('Export')),
      all_projects: @json(__('All projects')),
      all_clients: @json(__('All clients')),
      all_drivers: @json(__('All drivers')),
      all_services: @json(__('All main services')),
      info: @json(__('Showing _START_ to _END_ of _TOTAL_ entries')),
      info_empty: @json(__('Showing 0 to 0 of 0 entries'))
    }
  };
</script>

<div class="card mb-6" id="et-card">
  <h5 class="card-header">{{ __('Trips') }}</h5>
  <div class="card-body border-bottom">
    <div class="row g-4">
      <div class="col-md-3"><input type="date" class="form-control" id="et-date-from" aria-label="{{ __('Duration from') }}" title="{{ __('Duration from') }}"></div>
      <div class="col-md-3"><input type="date" class="form-control" id="et-date-to" aria-label="{{ __('Duration to') }}" title="{{ __('Duration to') }}"></div>
      <div class="col-md-3">
        <select class="form-select" id="et-status" aria-label="{{ __('Status') }}"><option value="">{{ __('All statuses') }}</option></select>
      </div>
      @foreach ($pickers as $picker)
        <div class="col-md-3"><select class="form-select" id="et-{{ $picker }}"><option value=""></option></select></div>
      @endforeach
    </div>
  </div>
  <div class="card-datatable table-responsive">
    <table class="table" id="et-table">
      <thead class="border-top">
        <tr>
          <th>{{ __('Trip No.') }}</th>
          <th>{{ __('Date') }}</th>
          @if ($columns['driver'])<th>{{ __('Driver') }}</th>@endif
          @if ($columns['vehicle'])<th>{{ __('Vehicle') }}</th>@endif
          @if ($columns['client'])<th>{{ __('Client') }}</th>@endif
          @if ($columns['project'])<th>{{ __('Project') }}</th>@endif
          <th>{{ __('Status') }}</th>
          <th>{{ __('Details') }}</th>
        </tr>
      </thead>
    </table>
  </div>
</div>
