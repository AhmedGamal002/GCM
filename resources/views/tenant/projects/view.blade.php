@extends('layouts/layoutMaster')

@section('title', __('Project Details'))

@section('vendor-style')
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
  window.projectViewTranslations = {
    active: @json(__('Active')),
    deactivated: @json(__('Deactivated')),
    in_project: @json(__('In a project')),
    on_maintenance: @json(__('On Maintenance')),
    saved: @json(__('Changes saved successfully.')),
    asset_inserted: @json(__('The asset was inserted into the project.')),
    asset_removed: @json(__('The asset was removed from the project.')),
    remove_from_project: @json(__('Remove from project')),
    remove_confirm_title: @json(__('Remove this asset from the project?')),
    remove_confirm_message: @json(__('":asset" leaves this project and goes back to the available assets.')),
    generic_error: @json(__('Something went wrong. Please try again.')),
    last_updated_by: @json(__('Last updated by :name — :at')),
    all_types: @json(__('All types')),
    container: @json(__('Container')),
    tank: @json(__('Tank')),
    gcm: @json(__('GCM')),
    contractor: @json(__('Contractor')),
    view: @json(__('View')),
    actions: @json(__('Actions')),
    export: @json(__('Export')),
    search_asset: @json(__('Search Asset')),
    no_assets_found: @json(__('No assets are in this project.')),
    no_permission: @json(__("You don't have permission to view this data.")),
    info: @json(__('Showing _START_ to _END_ of _TOTAL_ entries')),
    info_empty: @json(__('Showing 0 to 0 of 0 entries')),
    can_manage: @json(auth()->user()->can('create', \App\Models\Project::class)),
    can_insert_asset: @json(auth()->user()->can('insertIntoProject', \App\Models\Asset::class)),
    insert_asset: @json(__('Insert asset into project')),
    insert_asset_url: @json(route('app-asset-insert-into-project')),
    asset_view_url_base: @json(url('/app/asset/view')),
    company_view_url_base: @json(url('/app/company/view')),
    edit_url_base: @json(url('/app/project/edit'))
  };
  window.projectViewId = {{ $projectId }};
</script>
@include('tenant.purchase-orders._related-translations')
@vite(['resources/assets/js/datatables-server-side.js', 'resources/assets/js/app-project-view.js'])
@endsection

@section('content')

@include('_partials.breadcrumb', ['updatedId' => 'pv-updated-by', 'pageTitle' => __('Project Details'), 'breadcrumbs' => [
  ['title' => __('Client Projects'), 'url' => route('app-project-list')],
  ['title' => __('Project Details')],
]])

<div id="project-view-status" class="alert alert-success d-none"></div>
<div id="project-view-error" class="alert alert-danger d-none"></div>

<div class="row">
  <div class="col-xl-4 col-lg-5">
    <div class="card mb-6">
      <div class="card-body text-center py-6" id="project-view-loading">
        <div class="spinner-border" role="status"></div>
      </div>
      <div class="card-body pt-6 d-none" id="project-view-content">
        <div class="d-flex align-items-center flex-column">
          <div class="avatar avatar-xl mb-4">
            <span class="avatar-initial rounded bg-label-primary"><i class="ti ti-briefcase ti-36px"></i></span>
          </div>
          <h5 class="mb-1" id="pv-name"></h5>
          <span class="badge" id="pv-status"></span>
        </div>

        <h5 class="pb-4 border-bottom mb-4 mt-6">{{ __('Details') }}</h5>
        <ul class="list-unstyled mb-6">
          <li class="mb-2"><span class="h6">{{ __('ID') }}:</span> <span id="pv-code" dir="ltr"></span></li>
          <li class="mb-2"><span class="h6">{{ __('Client company') }}:</span> <span id="pv-company"></span></li>
          <li class="mb-2"><span class="h6">{{ __('Operational region') }}:</span> <span id="pv-region"></span></li>
          <li class="mb-2"><span class="h6">{{ __('Phone') }}:</span> <span id="pv-phone" dir="ltr"></span></li>
          <li class="mb-2"><span class="h6">{{ __('Email') }}:</span> <span id="pv-email" dir="ltr"></span></li>
          <li class="mb-2"><span class="h6">{{ __('Address') }}:</span> <span id="pv-address"></span></li>
          <li class="mb-2"><span class="h6">{{ __('Location (map link)') }}:</span> <span id="pv-location">—</span></li>
        </ul>

        {{-- FRD V01.14 §1.12.3 "خريطة جوجل لموقع المشروع": built from the pasted map link (or the address) — see gcm-map-embed.js. --}}
        <div id="pv-map-wrapper" class="mb-6 d-none">
          <span class="h6 d-block mb-2">{{ __('Project location map') }}:</span>
          {{-- 4:3 box by padding (the theme ships no .ratio helper) --}}
          <div class="rounded border overflow-hidden" style="position: relative; padding-top: 75%;">
            <iframe id="pv-map" title="{{ __('Project location map') }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen
              style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; border: 0;"></iframe>
          </div>
        </div>

        <div id="pv-additional-wrapper" class="mb-6 d-none">
          <span class="h6 d-block mb-2">{{ __('Additional Data') }}:</span>
          <div id="pv-additional"></div>
        </div>

        <div class="d-flex justify-content-center">
          @can('create', \App\Models\Project::class)
            <a href="#" id="pv-edit-link" class="btn btn-primary me-4">{{ __('Edit') }}</a>
          @endcan
          <a href="{{ route('app-project-list') }}" class="btn btn-label-secondary">{{ __('Back to list') }}</a>
        </div>
      </div>
    </div>
  </div>

  <div class="col-xl-8 col-lg-7">
    {{-- FRD V01.14 §1.12.3 statistics. Contracts are real; trips and quantities come from a module that
         doesn't exist yet — 0 until then. A role without PO access has no contracts card. --}}
    <div class="row g-4 mb-6">
      @foreach ([
        ['key' => 'contracts',  'label' => __('Contracts'),         'color' => 'info',    'icon' => 'ti-file-invoice'],
        ['key' => 'trips',      'label' => __('Trips'),             'color' => 'success', 'icon' => 'ti-truck'],
        ['key' => 'waste_tons', 'label' => __('Waste moved (ton)'), 'color' => 'warning', 'icon' => 'ti-recycle'],
      ] as $c)
        <div class="col-lg-4 col-sm-6">
          <div class="card card-border-shadow-{{ $c['color'] }} h-100">
            <div class="card-body">
              <div class="d-flex align-items-center mb-2">
                <div class="avatar me-4">
                  <span class="avatar-initial rounded bg-label-{{ $c['color'] }}"><i class="ti {{ $c['icon'] }} ti-28px"></i></span>
                </div>
                <h4 class="mb-0" data-stat="{{ $c['key'] }}">0</h4>
              </div>
              <p class="mb-0 text-heading fw-medium">{{ $c['label'] }}</p>
            </div>
          </div>
        </div>
      @endforeach
    </div>

    {{-- FRD V01.14 §1.12.3 "قسم التعاقدات التابعة لهذا المشروع" — only for a role that may view POs. --}}
    <div class="mb-6">
      @include('tenant.purchase-orders._related-card', ['showProject' => false])
    </div>

    <div class="card mb-6">
      <h5 class="card-header">{{ __('Assets in this project') }}</h5>
      <div class="card-header border-top pt-4 pb-0">
        <div class="row">
          <div class="col-md-4 project_asset_type"></div>
        </div>
      </div>
      <div class="card-datatable table-responsive">
        <table class="datatables-project-assets table">
          <thead class="border-top">
            <tr>
              <th>{{ __('Asset name') }}</th>
              <th>{{ __('Capacity') }}</th>
              <th>{{ __('Affiliation') }}</th>
              <th>{{ __('Type') }}</th>
              <th>{{ __('Status') }}</th>
              <th>{{ __('Actions') }}</th>
            </tr>
          </thead>
        </table>
      </div>
    </div>

    {{-- PH03 row 7: the project's trips --}}
    @include('tenant.trips._entity-trips', ['kind' => 'project', 'entityId' => $projectId])
  </div>
</div>

@endsection
