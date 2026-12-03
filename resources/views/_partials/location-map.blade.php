{{--
  The Google map of a record's location, under its details list — the same box as the project details page
  (FRD V01.14 §1.12.3), reused on the company / contractor / facility pages (client notes: "show the map the
  same way as the project details"). Hidden until the page script fills it:

    window.gcmShowLocationMap('<id>', record.location_url, record.address)

  Params: id (element id prefix, e.g. 'cv'), title (the map's label).
--}}
<div id="{{ $id }}-map-wrapper" class="mb-6 d-none">
  <span class="h6 d-block mb-2">{{ $title }}:</span>
  {{-- 4:3 box by padding (the theme ships no .ratio helper) --}}
  <div class="rounded border overflow-hidden" style="position: relative; padding-top: 75%;">
    <iframe id="{{ $id }}-map" title="{{ $title }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen
      style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; border: 0;"></iframe>
  </div>
</div>
