@extends('layouts/layoutMaster')

@section('title', __('Add client companies from a file'))

@section('vendor-style')
@vite([
  'resources/assets/vendor/libs/datatables-bs5/datatables.bootstrap5.scss',
  'resources/assets/vendor/libs/datatables-responsive-bs5/responsive.bootstrap5.scss'
])
@endsection

@section('vendor-script')
@vite('resources/assets/vendor/libs/datatables-bs5/datatables-bootstrap5.js')
@endsection

@section('page-script')
<script>
  window.companyImportColumns = @json($columns);
  window.companyImportTranslations = {
    row: @json(__('Row')),
    status: @json(__('Status')),
    notes: @json(__('Reason')),
    id: @json(__('ID')),
    actions: @json(__('Actions')),
    view: @json(__('View')),
    edit: @json(__('Edit')),
    ready: @json(__('Ready')),
    rejected: @json(__('Rejected')),
    choose_file: @json(__('Choose the Excel file first.')),
    summary: @json(__(':total rows in the file: :valid ready to add, :invalid with errors.')),
    add_valid: @json(__('Add the :count ready companies')),
    added: @json(__(':count client companies were added.')),
    none_added: @json(__('No company was added.')),
    rejected_title: @json(__('Rows that were not added (:count)')),
    search: @json(__('Search')),
    info: @json(__('Showing _START_ to _END_ of _TOTAL_ entries')),
    info_empty: @json(__('Showing 0 to 0 of 0 entries')),
    view_url_base: @json(url('/app/company/view')),
    edit_url_base: @json(url('/app/company/edit'))
  };
</script>
@vite('resources/assets/js/app-company-import.js')
@endsection

@section('content')

@include('_partials.breadcrumb', ['pageTitle' => __('Add client companies from a file'), 'breadcrumbs' => [
  ['title' => __('Client Companies'), 'url' => route('app-company-list')],
  ['title' => __('Add client companies from a file')],
]])

<div id="company-import-error" class="alert alert-danger d-none"></div>

<div class="card mb-6" id="company-import-upload">
  <h5 class="card-header">{{ __('The Excel file') }}</h5>
  <div class="card-body">
    <ol class="mb-4">
      <li>{{ __('Download the template and fill one company per row. Columns marked with * are required.') }}</li>
      <li>{{ __('Row 2 of the template is an example. Replace it with your real data, changing or clearing every one of its cells; an example left as it is will not be added.') }}</li>
      <li>{{ __('The logo and the contract, commercial and tax registration copies are added later from each company\'s edit page.') }}</li>
      <li>{{ __('Upload the file to preview it. Nothing is saved before you confirm.') }}</li>
    </ol>
    <button type="button" class="btn btn-label-primary mb-6" id="company-import-template">
      <i class="ti ti-file-download me-1 ti-xs"></i>{{ __('Download the template') }}
    </button>

    <form id="companyImportForm" enctype="multipart/form-data" novalidate>
      <div class="row g-6">
        <div class="col-md-6">
          <label class="form-label" for="file">{{ __('Filled file') }}</label>
          <input type="file" id="file" name="file" class="form-control" accept=".xlsx" required />
          <div class="form-text">{{ __('Excel (.xlsx), max 2MB, up to :max companies.', ['max' => $maxRows]) }}</div>
          <div class="text-danger small mt-1 d-none" data-feedback></div>
        </div>
      </div>
      <div class="pt-4">
        <button type="submit" class="btn btn-primary me-4">{{ __('Preview') }}</button>
        <a href="{{ route('app-company-list') }}" class="btn btn-label-secondary">{{ __('Back to list') }}</a>
      </div>
    </form>
  </div>
</div>

<div class="card mb-6 d-none" id="company-import-preview">
  <h5 class="card-header">{{ __('Preview — nothing is saved yet') }}</h5>
  <div class="card-body">
    <div class="alert alert-info mb-4" id="company-import-summary"></div>
    <button type="button" class="btn btn-primary me-4" id="company-import-confirm"></button>
    <button type="button" class="btn btn-label-danger me-4 d-none" id="company-import-preview-download">
      <i class="ti ti-file-download me-1 ti-xs"></i>{{ __('Download the rejected rows') }}
    </button>
    <button type="button" class="btn btn-label-secondary" id="company-import-cancel">{{ __('Cancel') }}</button>
  </div>
  <div class="card-datatable">
    <table class="table text-nowrap" id="company-import-preview-table"></table>
  </div>
</div>

<div class="d-none" id="company-import-result">
  <div class="alert alert-success" id="company-import-added"></div>

  <div class="card mb-6 d-none" id="company-import-created">
    <h5 class="card-header">{{ __('Added companies') }}</h5>
    <div class="card-datatable">
      <table class="table text-nowrap" id="company-import-created-table"></table>
    </div>
  </div>

  <div class="card mb-6 d-none" id="company-import-rejected">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-3">
      <h5 class="mb-0" id="company-import-rejected-title"></h5>
      <button type="button" class="btn btn-label-danger" id="company-import-rejected-download">
        <i class="ti ti-file-download me-1 ti-xs"></i>{{ __('Download the rejected rows') }}
      </button>
    </div>
    <div class="card-datatable">
      <table class="table text-nowrap" id="company-import-rejected-table"></table>
    </div>
  </div>

  <button type="button" class="btn btn-primary me-4" id="company-import-again">{{ __('Upload another file') }}</button>
  <a href="{{ route('app-company-list') }}" class="btn btn-label-secondary">{{ __('Back to list') }}</a>
</div>

@endsection
