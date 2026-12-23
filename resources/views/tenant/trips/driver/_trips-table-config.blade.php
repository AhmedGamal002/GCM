{{-- The texts and settings of the driver's trips table. $today: his home, today's trips only. --}}
@php
  $today ??= false;
@endphp
<script>
  window.driverTripListTranslations = {
    statuses: @json(collect(\App\Models\Trip::STATUSES)->mapWithKeys(fn ($s) => [$s => \App\Models\Trip::statusLabel($s)])),
    all_statuses: @json(__('All statuses')),
    view: @json(__('View')),
    actions: @json(__('Actions')),
    add_trip: @json(__('Add Trip')),
    search: @json(__('Search Trip')),
    no_trips_found: @json($today ? __('No trips today.') : __('No trips found.')),
    no_permission: @json(__("You don't have permission to view this data.")),
    info: @json(__('Showing _START_ to _END_ of _TOTAL_ entries')),
    info_empty: @json(__('Showing 0 to 0 of 0 entries')),
    view_url_base: @json(url('/app/driver-trip/view')),
    add_url: @json(url('/app/driver-trip/add')),
    // the home shows today's trips only: today by the system's clock, whatever the phone's
    today_in: @json($today ? config('app.timezone') : null)
  };
</script>
