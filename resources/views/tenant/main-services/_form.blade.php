@php($isCreate = ($mode ?? 'create') === 'create')

@unless($isCreate)
  <div class="card mb-6" id="main-service-form-loading">
    <div class="card-body text-center py-6">
      <div class="spinner-border" role="status"></div>
    </div>
  </div>

  {{-- Once it is used, its type and status are locked; the rest stays editable (client notes PH02, row 67). --}}
  <div class="alert alert-warning d-none" id="main-service-locked">
    {{ __('This main service is used in a purchase order or a trip: its type can no longer be changed and it can\'t be deactivated. The name, the supported vehicle categories and the additional data stay editable.') }}
  </div>
@endunless

<form id="mainServiceForm" class="{{ $isCreate ? '' : 'd-none' }}" novalidate>

  <div class="card mb-6">
    <h5 class="card-header">{{ __('Basic Data') }}</h5>
    <div class="card-body">
      <div class="row g-6">
        <div class="col-md-6">
          <label class="form-label" for="name">{{ __('Name') }}</label>
          <input type="text" id="name" name="name" class="form-control" maxlength="255" required />
          <div class="text-danger small mt-1 d-none" data-feedback></div>
        </div>

        <div class="col-md-6">
          <label class="form-label d-block">{{ __('Type of Service') }}</label>
          @foreach (['non_hazardous' => __('Non-Hazardous waste'), 'hazardous' => __('Hazardous waste'), 'supplying' => __('Supplying')] as $value => $label)
            <div class="form-check form-check-inline">
              <input class="form-check-input" type="radio" name="service_type" id="st-{{ $value }}" value="{{ $value }}">
              <label class="form-check-label" for="st-{{ $value }}">{{ $label }}</label>
            </div>
          @endforeach
          <div class="text-danger small mt-1 d-none" data-feedback></div>
        </div>

        @if($isCreate)
          <div class="col-md-6">
            <label class="form-label d-block">{{ __('Service Status') }}</label>
            <div class="form-check form-check-inline">
              <input class="form-check-input" type="radio" name="operational_status" id="os-active" value="active" checked required>
              <label class="form-check-label" for="os-active">{{ __('Active') }}</label>
            </div>
            <div class="form-check form-check-inline">
              <input class="form-check-input" type="radio" name="operational_status" id="os-deactivated" value="deactivated" required>
              <label class="form-check-label" for="os-deactivated">{{ __('Deactivated') }}</label>
            </div>
            <div class="text-danger small mt-1 d-none" data-feedback></div>
          </div>
        @endif
      </div>
    </div>
  </div>

  <div class="card mb-6">
    <h5 class="card-header">{{ __('Supported Vehicle Categories') }}</h5>
    <div class="card-body">
      <div class="row g-6">
        <div class="col-12" data-error-for="vehicle_category_ids">
          <div class="row g-3" id="vehicle-categories-box">
            <div class="col-12 text-muted small">{{ __('Loading...') }}</div>
          </div>
          <div class="text-danger small mt-2 d-none" data-feedback></div>
        </div>
      </div>
    </div>
  </div>

  <div class="card mb-6">
    <h5 class="card-header">{{ __('Additional Data') }}</h5>
    <div class="card-body">
      <div class="row g-6">
        <div class="col-12">
          <div class="comment-editor border" id="additional-data-editor"></div>
        </div>
      </div>
    </div>
  </div>

  <div class="pt-2">
    <button type="submit" class="btn btn-primary me-4">{{ __('Submit') }}</button>
    <a href="{{ route('app-main-service-list') }}" id="main-service-form-cancel" class="btn btn-label-secondary">{{ __('Back to list') }}</a>
  </div>
</form>
