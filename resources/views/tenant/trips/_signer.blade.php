{{-- One of the two sections of the trip form's last card (PH03 row 15): who represents this side, and — when the step
     completes the trip — their signature and stamp. $side = 'gcm' | 'client'. Driven by the trip form's script; whose saved
     images may be shown and used is TripSigners (GET /trips/options/{side}-signature). --}}
@php($gcm = $side === 'gcm')

<div class="col-lg-6" data-signer="{{ $side }}">
  <h6 class="mb-4">{{ $gcm ? __('GCM\'s representative') : __('The client\'s representative') }}</h6>
  <div data-field="{{ $side }}_approver_id">
    <label class="form-label" for="tf-{{ $side }}_approver_id">{{ $gcm ? __('Who approves the trip finally for GCM') : __('Who represents the client') }}</label>
    @unless ($gcm)
      {{-- Once the client approved, whoever did it is shown here instead of the list: it can't be changed (TripInput refuses it too). --}}
      <input type="text" class="form-control d-none" id="tf-client-approved-by" readonly aria-label="{{ __('Who represents the client') }}" />
    @endunless
    <div id="tf-{{ $side }}-choice">
    <select id="tf-{{ $side }}_approver_id" name="{{ $side }}_approver_id" class="form-select" data-placeholder="—"><option value=""></option></select>
    <div class="form-text">
      {{ $gcm
        ? __('The documents carry this person\'s name, signature and stamp, whoever completes the trip.')
        : __('Gets the approval request and the reminders. If the trip is completed without the client\'s approval, this person\'s signature and stamp are used.') }}
    </div>
    </div>
  </div>

  @unless ($gcm)
    {{-- The client approved: what they signed with stays (it is never replaced). --}}
    <div class="alert alert-success mt-4 mb-0 d-none" id="tf-client-signed"></div>
  @endunless

  <div class="mt-5 d-none" id="tf-{{ $side }}-signing">
    <div data-field="{{ $side }}_signature">
      <label class="form-label d-block">{{ __('Signature') }}</label>

      @if ($gcm)
        <div class="mb-3" id="tf-gcm-method">
          <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="gcm_signature_method" id="tf-gcm-draw" value="draw" checked />
            <label class="form-check-label" for="tf-gcm-draw">{{ __('Sign here') }}</label>
          </div>
          <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="gcm_signature_method" id="tf-gcm-upload" value="upload" />
            <label class="form-check-label" for="tf-gcm-upload">{{ __('Upload an image') }}</label>
          </div>
        </div>
        <div id="tf-gcm-pad-wrap">
          <div id="tf-gcm-pad"></div>
          <button type="button" class="btn btn-label-secondary btn-sm mt-3" id="tf-gcm-pad-clear"><i class="ti ti-eraser me-1"></i>{{ __('Clear') }}</button>
        </div>
      @endif

      {{-- The signature space: the saved signature, the uploaded one, or empty. --}}
      <div class="border rounded bg-white d-flex align-items-center justify-content-center p-2 d-none" style="height: 140px" id="tf-{{ $side }}-signature-box">
        <img alt="{{ __('Signature') }}" class="mw-100 mh-100 d-none" id="tf-{{ $side }}-signature-img" />
        <span class="small" style="color: #8a8d93" id="tf-{{ $side }}-signature-empty">{{ __('No signature yet') }}</span>
      </div>
      <div class="form-text" id="tf-{{ $side }}-signature-note"></div>

      <div class="mt-3 d-none" id="tf-{{ $side }}-signature-upload">
        <input type="file" class="form-control" id="tf-{{ $side }}_signature" name="{{ $side }}_signature" accept=".png,.jpg,.jpeg" aria-label="{{ __('Upload an image of the signature') }}" />
        <div class="form-text">{{ __('An image (PNG or JPG), 2 MB at most.') }}</div>
      </div>
    </div>

    @if ($gcm)
      {{-- Only ever the signed-in user's own profile, so it is offered only when they are the one chosen. --}}
      <div class="form-check mt-3 d-none" id="tf-save-signature-wrap">
        <input class="form-check-input" type="checkbox" id="tf-save-signature" />
        <label class="form-check-label" for="tf-save-signature">{{ __('Save it in my profile') }}</label>
      </div>
    @else
      <div class="mt-4 d-none" data-field="client_signer_name" id="tf-client-signer-name-wrap">
        <label class="form-label" for="tf-client_signer_name">{{ __('Signer\'s name') }}</label>
        <input type="text" class="form-control" id="tf-client_signer_name" name="client_signer_name" maxlength="255" />
      </div>
    @endif

    <div class="form-check mt-3 d-none" id="tf-{{ $side }}-different-wrap">
      <input class="form-check-input" type="checkbox" id="tf-{{ $side }}-different" />
      <label class="form-check-label" for="tf-{{ $side }}-different">{{ __('Use a different signature for this trip') }}</label>
    </div>

    <div class="mt-4" data-field="{{ $side }}_stamp" id="tf-{{ $side }}-stamp-wrap">
      <label class="form-label" for="tf-{{ $side }}_stamp">{{ __('Operational stamp (optional)') }}</label>
      <div class="border rounded bg-white d-flex align-items-center justify-content-center p-2 mb-3 d-none" style="height: 140px" id="tf-{{ $side }}-stamp-box">
        <img alt="{{ __('Stamp') }}" class="mw-100 mh-100" id="tf-{{ $side }}-stamp-img" />
      </div>
      <input type="file" class="form-control" id="tf-{{ $side }}_stamp" name="{{ $side }}_stamp" accept=".png,.jpg,.jpeg" />
    </div>
  </div>
</div>
