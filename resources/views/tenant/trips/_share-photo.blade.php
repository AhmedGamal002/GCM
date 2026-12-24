{{--
  The buttons that send and save a trip's photo (trip/share-photo.js), for every details page whose reader may open the photo:
  GCM staff, the client's accounts and the driver. Hidden until the trip is here and has one. The page places the line
  they write under them: <div id="trip-share-note">.
--}}
<div class="d-none" id="trip-share" data-texts="{{ json_encode([
  'downloaded' => __('This browser cannot share photos, so the photo was downloaded. Send it from WhatsApp.'),
  'copied_title' => __('The photo is copied'),
  'copied' => __('Choose the chat in WhatsApp, press Ctrl+V to paste the photo, then send it.'),
  'attach_title' => __('The photo was downloaded'),
  'attach' => __('Choose the chat in WhatsApp and attach the photo from your downloads.'),
  'open' => __('Open WhatsApp'),
  'no_app' => __('If WhatsApp did not open, install its app on this computer.'),
  'loading' => __('Preparing your file...'),
  'failed' => __('The photo could not be loaded. Check your connection and try again.'),
  'again' => __('The photo is ready. Press Share again.'),
]) }}">
  <div class="d-flex flex-wrap gap-2">
    <button type="button" class="btn btn-primary" id="trip-share-button"><i class="ti ti-share me-1"></i>{{ __('Share') }}</button>
    <button type="button" class="btn btn-label-primary" id="trip-download-button"><i class="ti ti-download me-1"></i>{{ __('Download') }}</button>
  </div>
</div>
