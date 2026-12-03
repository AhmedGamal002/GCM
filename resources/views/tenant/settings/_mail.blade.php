{{-- E-mail settings (system admin): which mailbox the system sends from, and the "send test e-mail" button. --}}
<div class="card mb-6" id="mail-loading">
  <div class="card-body text-center py-6">
    <div class="spinner-border" role="status"></div>
  </div>
</div>

<div id="mail-ok" class="alert alert-success d-none"></div>
<div id="mail-error" class="alert alert-danger d-none"></div>

<form id="mailSettingsForm" class="d-none" novalidate autocomplete="off">
  <div class="card mb-6">
    <h5 class="card-header">{{ __('E-mail settings') }}</h5>
    <div class="card-body">
      <p class="text-muted">{{ __('The mailbox every e-mail of the system is sent from: verification codes, reminders, the monthly report and password reset links.') }}</p>

      <div class="alert alert-warning d-none" id="mail-not-sending">{{ __('The system does not send e-mail yet. Fill in the mailbox, test it and save it.') }}</div>
      <div class="alert alert-warning d-none" id="mail-not-in-use">{{ __('These settings are saved but not in use. Test them, then save them to use them.') }}</div>

      <div class="row g-6">
        <div class="col-md-6">
          <label class="form-label" for="mail_preset">{{ __('Mail provider (quick fill)') }}</label>
          <select id="mail_preset" class="select2 form-select">
            <option value="">{{ __('Other provider') }}</option>
            @foreach (collect(config('mail_settings.presets'))->reject(fn ($preset) => $preset['hidden'] ?? false) as $key => $preset)
              <option value="{{ $key }}">{{ $preset['label'] }}</option>
            @endforeach
          </select>
          <div class="form-text">{{ __('Fills in the server, port and encryption only. Any other provider works too: type what it gives you.') }}</div>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="host">{{ __('Mail server (SMTP)') }}</label>
          <input type="text" id="host" class="form-control" maxlength="253" dir="ltr" placeholder="smtp.example.com" autocomplete="off" required />
          <div class="text-danger small mt-1 d-none" data-feedback="host"></div>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="port">{{ __('Port') }}</label>
          <select id="port" class="select2 form-select" required>
            @foreach (config('mail_settings.ports') as $port)
              <option value="{{ $port }}" @selected($port === 587)>{{ $port }}</option>
            @endforeach
          </select>
          <div class="text-danger small mt-1 d-none" data-feedback="port"></div>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="encryption">{{ __('Encryption') }}</label>
          <select id="encryption" class="select2 form-select" required>
            <option value="starttls" selected>STARTTLS</option>
            <option value="ssl">SSL/TLS</option>
            <option value="none">{{ __('No encryption') }}</option>
          </select>
          <div class="form-text">{{ __('Usually: SSL/TLS with port 465, STARTTLS with port 587.') }}</div>
          <div class="form-text text-warning d-none" id="mail-no-encryption">{{ __('Without encryption the password and the messages travel readable on the network. Use it only if the provider offers nothing else.') }}</div>
          <div class="text-danger small mt-1 d-none" data-feedback="encryption"></div>
        </div>

        <div class="col-12 d-none" id="mail-preset-hint">
          <div class="alert alert-info mb-0">
            <div data-hint="hostinger" class="d-none">{{ __('Hostinger: use the full e-mail address and the password of the mailbox itself, not the hosting account.') }}</div>
            <div data-hint="google" class="d-none">{{ __('Google: turn on 2-Step Verification for the mailbox and create an app password. The normal password is refused. Some companies turn app passwords off; then their Google administrator has to allow them.') }}</div>
            <div data-hint="microsoft" class="d-none">{{ __('Microsoft 365: the administrator has to allow "SMTP AUTH" for the mailbox. Microsoft turns this login off by default at the end of December 2026 and will remove it later, so it may be refused even with the right password.') }}</div>
            <div data-hint="zoho" class="d-none">{{ __('Zoho: this server is for addresses on your own domain. Accounts opened in another region have a different server: take its name from the mailbox settings in Zoho. With two-factor login on, create an app password.') }}</div>
          </div>
        </div>

        <div class="col-md-6">
          <label class="form-label" for="username">{{ __('Mailbox username') }}</label>
          <input type="text" id="username" class="form-control" maxlength="255" dir="ltr" autocomplete="off" />
          <div class="form-text">{{ __('Usually the full e-mail address. Leave it empty only for a server that needs no login.') }}</div>
          <div class="text-danger small mt-1 d-none" data-feedback="username"></div>
        </div>
        <div class="col-md-6">
          <div class="form-password-toggle">
            <label class="form-label" for="mail_password">{{ __('Mailbox password') }}</label>
            <div class="input-group input-group-merge">
              <input type="password" id="mail_password" class="form-control" maxlength="255" dir="ltr" autocomplete="new-password" />
              <span class="input-group-text cursor-pointer"><i class="ti ti-eye-off"></i></span>
            </div>
          </div>
          <div class="form-text d-none" id="mail-password-saved">{{ __('A password is saved. Leave this empty to keep it.') }}</div>
          <div class="text-danger small mt-1 d-none" data-feedback="password"></div>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="from_address">{{ __('Sender e-mail') }}</label>
          <input type="email" id="from_address" class="form-control" maxlength="255" dir="ltr" autocomplete="off" required />
          <div class="form-text">{{ __('Usually the same address as the mailbox. Most providers refuse another one.') }}</div>
          <div class="text-danger small mt-1 d-none" data-feedback="from_address"></div>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="from_name">{{ __('Sender name') }}</label>
          <input type="text" id="from_name" class="form-control" maxlength="100" required />
          <div class="text-danger small mt-1 d-none" data-feedback="from_name"></div>
        </div>
        <div class="col-12">
          <p class="text-muted small mb-0">{{ __('These settings work with any provider that allows sending with a username and a password (SMTP). A mailbox that only allows signing in through a Google or Microsoft window (OAuth) is not supported.') }}</p>
        </div>
      </div>
    </div>
  </div>

  <div class="pt-2 mb-6">
    <button type="submit" class="btn btn-primary">{{ __('Submit') }}</button>
  </div>
</form>

<form id="mailTestForm" class="d-none" novalidate autocomplete="off">
  <div class="card mb-6">
    <h5 class="card-header">{{ __('Test the e-mail settings') }}</h5>
    <div class="card-body">
      <p class="text-muted">{{ __('Sends one e-mail now with the settings as they are on the screen, even before you save them.') }}</p>
      <div class="row g-6">
        <div class="col-md-6">
          <label class="form-label" for="test_to">{{ __('Send the test e-mail to') }}</label>
          <input type="email" id="test_to" class="form-control" maxlength="255" dir="ltr" value="{{ auth()->user()->email }}" required />
          <div class="text-danger small mt-1 d-none" data-feedback="test_to"></div>
        </div>
        <div class="col-md-6 d-flex align-items-end">
          <button type="submit" class="btn btn-label-primary"><i class="ti ti-send me-1"></i>{{ __('Send test e-mail') }}</button>
        </div>
        <div class="col-12">
          <div id="mail-test-result" class="alert d-none mb-0"></div>
        </div>
        <div class="col-12 d-none" id="mail-last-test">
          <h6 class="mb-2">{{ __('Last test') }}</h6>
          <div>
            <span class="badge" id="mail-last-badge"></span>
            <span class="ms-2" id="mail-last-at" dir="ltr"></span>
            <span class="ms-2 text-muted" id="mail-last-to" dir="ltr"></span>
          </div>
          <div class="mt-2" id="mail-last-message"></div>
          <div class="text-warning small mt-1 d-none" id="mail-last-old">{{ __('This result is not about the settings in use now.') }}</div>
        </div>
      </div>
    </div>
  </div>
</form>
