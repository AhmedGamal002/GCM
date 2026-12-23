{{-- How long a sign-in lasts (system admin). --}}
<div id="general-ok" class="alert alert-success d-none"></div>
<div id="general-error" class="alert alert-danger d-none"></div>

<div class="card mb-6" id="general-loading">
  <div class="card-body text-center py-6">
    <div class="spinner-border" role="status"></div>
  </div>
</div>

<form id="generalSettingsForm" class="d-none" novalidate autocomplete="off">
  <div class="card mb-6">
    <h5 class="card-header">{{ __('Sign-in duration') }}</h5>
    <div class="card-body">
      <p class="text-muted">{{ __('How long a user stays signed in, counted from the moment of signing in. After it they sign in again, even if they were working.') }}</p>
      <div class="row g-6">
        <div class="col-md-6">
          <label class="form-label" for="sign_in_hours">{{ __('Duration (hours)') }}</label>
          <input type="number" id="sign_in_hours" name="sign_in_hours" class="form-control" min="{{ \App\Domain\Settings\Support\GeneralSettings::MIN_HOURS }}" max="{{ \App\Domain\Settings\Support\GeneralSettings::MAX_HOURS }}" step="1" dir="ltr" required />
          <div class="form-text">{{ __('From 1 to 168 hours (one week). It applies to everybody at once: whoever has been signed in for longer is signed out, including you.') }}</div>
          <div class="text-danger small mt-1 d-none" data-feedback></div>
        </div>
      </div>
    </div>
  </div>

  <div class="pt-2 mb-6">
    <button type="submit" class="btn btn-primary">{{ __('Submit') }}</button>
  </div>
</form>
