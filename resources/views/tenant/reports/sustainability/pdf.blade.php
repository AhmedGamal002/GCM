{{--
  The sustainability report's own pages (part 8.5) — rendered by SustainabilityPdf, never directly:
    $section = 'front'  → the cover and the general summary (FRD "غلاف التقرير" + "ملخص عام");
    $section = 'letter' → one sub-service's Waste Diversion Certificate ("خطابات تفاصيل الخدمات الفرعية").
  The trips' documents under each letter are separate files the report merges after it (TripDocumentCache).

  English like the trip documents (FRD: "جميع الملفات باللغة الانجليزية"), the same look and footer, so the merged
  report reads as one document. Every name typed by a user goes through R::text() (Arabic shaping) and Blade escapes
  it. The page numbers are added when the report is merged (StreamingPdfMerger), under the footer.
--}}
@php
  use App\Domain\Trips\Documents\TripDocumentRenderer as R;
  use App\Support\Brand;
  $footer = config('trip_documents.footer');
  $kg = fn ($v) => number_format((int) $v);
  $t = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ','), '0'), '.');
  $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.').'%';
@endphp
<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <style>
    @page { size: A4 portrait; margin: 26pt 30pt 78pt 30pt; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5pt; color: #1d2433; }
    .page-break { page-break-before: always; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; }
    .nw { white-space: nowrap; }

    table.doc-head { margin-bottom: 10pt; border-bottom: 1.5pt solid #1b2a5c; }
    table.doc-head td { vertical-align: middle; padding-bottom: 6pt; }
    table.doc-head img { width: 36pt; height: 36pt; }
    .company { font-size: 11pt; font-weight: bold; color: #1b2a5c; }
    .company-sub { font-size: 7pt; color: #5b6478; }
    .doc-title { font-size: 13pt; font-weight: bold; color: #1b2a5c; text-align: right; letter-spacing: 0.5pt; }
    .doc-sub { font-size: 8pt; color: #5b6478; text-align: right; }

    /* Cover. */
    .cover { text-align: center; padding-top: 70pt; }
    .cover img { width: 96pt; height: 96pt; }
    .cover .company { font-size: 14pt; margin-top: 10pt; }
    .cover h1 { font-size: 28pt; color: #1b2a5c; margin: 46pt 0 4pt; letter-spacing: 1pt; }
    .cover h2 { font-size: 13pt; color: #5b6478; font-weight: normal; margin: 0 0 30pt; }
    .cover .scope { font-size: 15pt; font-weight: bold; color: #1b2a5c; margin-bottom: 24pt; }
    table.cover-meta { width: 78%; margin: 0 auto; }
    table.cover-meta td { border: 0.6pt solid #8592b8; padding: 5pt 7pt; text-align: left; }
    table.cover-meta td.label { background: #e3e8f6; color: #1b2a5c; font-weight: bold; width: 34%; }

    .section { background: #1b2a5c; color: #ffffff; font-weight: bold; padding: 3.5pt 6pt; font-size: 8.5pt; letter-spacing: 0.4pt; margin: 10pt 0 5pt; }
    table.grid td { border: 0.6pt solid #8592b8; padding: 4pt 6pt; }
    table.grid td.label { background: #e3e8f6; color: #1b2a5c; font-weight: bold; width: 22%; }

    /* The period's figures as tiles: value over label. */
    table.tiles { border-collapse: separate; border-spacing: 4pt; margin: 0 -4pt; }
    table.tiles td { border: 0.6pt solid #8592b8; padding: 6pt 6pt 5pt; width: 25%; vertical-align: top; }
    .tile-value { font-size: 12.5pt; font-weight: bold; color: #1b2a5c; white-space: nowrap; }
    .tile-label { font-size: 7pt; color: #5b6478; margin-top: 2pt; }
    .tile-note { font-size: 7pt; color: #1d2433; margin-top: 1pt; }
    td.accent { background: #eef6ee; border-color: #6fa86f; }
    td.accent .tile-value { color: #1f6b2a; }

    table.data th { background: #e3e8f6; color: #1b2a5c; border: 0.6pt solid #8592b8; padding: 3.5pt 5pt; text-align: right; font-size: 7.5pt; }
    table.data th.text, table.data td.text { text-align: left; }
    table.data td { border: 0.6pt solid #8592b8; padding: 3pt 5pt; text-align: right; white-space: nowrap; }
    table.data tr.total td { font-weight: bold; background: #f3f5fb; color: #1b2a5c; }
    .zero { color: #a3a9b8; }

    /* Letter. */
    table.letter-head td { padding: 0 0 2pt; }
    .ref { font-size: 8pt; color: #5b6478; }
    .ref strong { color: #1b2a5c; }
    .subject { font-size: 11pt; font-weight: bold; color: #1b2a5c; margin: 12pt 0 4pt; }
    .client { font-size: 9pt; margin-bottom: 10pt; }
    .body { font-size: 9pt; line-height: 1.55; text-align: justify; margin-bottom: 10pt; }
    .foot-note { font-size: 7.5pt; color: #5b6478; margin-top: 10pt; }
    table.approvals { margin-top: 18pt; }
    table.approvals td { width: 50%; text-align: center; padding-top: 22pt; }
    .approval-line { border-top: 0.6pt solid #8592b8; width: 70%; margin: 0 auto 3pt; }
    .approval-role { font-size: 7pt; color: #5b6478; letter-spacing: 0.4pt; }
    .approval-name { font-weight: bold; color: #1b2a5c; }

    #footer { position: fixed; bottom: -62pt; left: 0; right: 0; height: 52pt; border-top: 1pt solid #1b2a5c; padding-top: 4pt; text-align: center; font-size: 7pt; color: #3c4459; }
    #footer .f-title { font-weight: bold; color: #1b2a5c; font-size: 7.5pt; }
    #footer div { white-space: nowrap; }
  </style>
</head>
<body>
  <div id="footer">
    <div><span class="f-title">{{ $footer['title'] }}</span> · {{ $footer['issued_by'] }} · {{ $footer['binding'] }}</div>
    <div>{{ R::text($footer['issued_by_ar'].' · '.$footer['binding_ar']) }}</div>
    <div>{{ $footer['address'] }}</div>
    <div>{{ $footer['contact'] }}</div>
  </div>

@if ($section === 'front')
  {{-- ───────────────────────── Cover ───────────────────────── --}}
  <div class="cover">
    <img src="{{ Brand::logoPath() }}" alt="">
    <div class="company">{{ config('trip_documents.company_name') }}</div>
    <h1>{{ $report['title'] }}</h1>
    <h2>Construction Waste Diversion</h2>
    <div class="scope">{{ R::text($report['scope']) }}</div>
    <table class="cover-meta">
      <tr><td class="label">Reporting period</td><td class="nw">{{ $report['period_label'] }}</td></tr>
      <tr><td class="label">Issue date</td><td class="nw">{{ $report['issued_at'] }}</td></tr>
      <tr><td class="label">Services covered</td><td>
        @forelse ($report['services_covered'] as $name)
          <div class="nw">{{ R::text($name) }}</div>
        @empty
          <span class="zero">No completed waste trips in this period</span>
        @endforelse
      </td></tr>
      <tr><td class="label">Exported by</td><td class="nw">{{ R::text($report['exported_by']) }}</td></tr>
    </table>
  </div>

  {{-- ───────────────────────── General summary ───────────────────────── --}}
  <div class="page-break">
    <table class="doc-head">
      <tr>
        <td style="width: 44pt"><img src="{{ Brand::logoPath() }}" alt=""></td>
        <td>
          <div class="company">{{ config('trip_documents.company_name') }}</div>
          <div class="company-sub">{{ $footer['address'] }}</div>
        </td>
        <td style="width: 52%">
          <div class="doc-title">{{ strtoupper($report['title']) }}</div>
          <div class="doc-sub">General summary · {{ $report['period_label'] }}</div>
        </td>
      </tr>
    </table>

    <table class="grid">
      <tr><td class="label">Purpose</td><td>Construction Waste Diversion</td><td class="label">Scope</td><td>{{ R::text($report['scope']) }}</td></tr>
      <tr><td class="label">Prepared by</td><td>{{ R::text($report['exported_by']) }}</td><td class="label">Issue date</td><td class="nw">{{ $report['issued_at'] }}</td></tr>
    </table>

    @php $f = $report['figures']; @endphp
    <div class="section">STATISTICS FOR THE PERIOD</div>
    <table class="tiles">
      <tr>
        <td><div class="tile-value">{{ $kg($f['total_kg']) }} kg</div><div class="tile-label">Total waste transported (solid + liquid)</div></td>
        <td><div class="tile-value">{{ $kg($f['solid_kg']) }} kg</div><div class="tile-label">Total solid waste</div></td>
        <td><div class="tile-value">{{ $t($f['sewage_cbm']) }} m³</div><div class="tile-label">Total sewage waste</div></td>
        <td class="accent"><div class="tile-value">{{ $pct($f['diversion_rate']) }}</div><div class="tile-label">Diversion rate (target {{ $report['target'] }}%)</div></td>
      </tr>
      <tr>
        <td><div class="tile-value">{{ number_format($f['trips']) }}</div><div class="tile-label">Total trips</div></td>
        <td><div class="tile-value">{{ number_format($f['vehicles']) }}</div><div class="tile-label">Vehicles used</div></td>
        <td><div class="tile-value">{{ number_format($f['drivers']) }}</div><div class="tile-label">Drivers</div></td>
        <td><div class="tile-value">{{ number_format($f['facilities']) }}</div><div class="tile-label">Recycling facilities</div></td>
      </tr>
      <tr>
        <td colspan="2">
          <div class="tile-label">Most transported sub-service</div>
          @if ($f['top_sub_service'])
            <div class="tile-note"><strong>{{ R::text($f['top_sub_service']['name']) }}</strong> — {{ $kg($f['top_sub_service']['kg']) }} kg</div>
          @else <div class="tile-note zero">—</div> @endif
        </td>
        <td>
          <div class="tile-label">Busiest day</div>
          @if ($f['busiest_day'])
            <div class="tile-note"><strong>{{ $f['busiest_day']['date'] }}</strong> — {{ number_format($f['busiest_day']['trips']) }} trips</div>
          @else <div class="tile-note zero">—</div> @endif
        </td>
        <td>
          @if ($f['services']['monthly'])
            <div class="tile-label">Most transported week</div>
            @if ($f['top_week'])
              <div class="tile-note"><strong>Week {{ $f['top_week']['week'] }}</strong> — {{ $kg($f['top_week']['kg']) }} kg</div>
            @else <div class="tile-note zero">—</div> @endif
          @else
            <div class="tile-label">Recycled / landfilled</div>
            <div class="tile-note">{{ $kg($f['recycled_kg']) }} / {{ $kg($f['landfilled_kg']) }} kg</div>
          @endif
        </td>
      </tr>
    </table>

    <div class="section">SERVICES AND QUANTITIES</div>
    @php $svc = $f['services']; @endphp
    <table class="data">
      <thead>
        <tr>
          <th class="text">Waste Stream</th>
          @if ($svc['monthly'])
            @foreach ($report['weeks'] as $label)<th>{{ $label }}</th>@endforeach
          @endif
          <th>Total (kg)</th>
        </tr>
      </thead>
      <tbody>
        @forelse ($svc['rows'] as $row)
          <tr>
            <td class="text">{{ R::text($row['name']) }}</td>
            @if ($svc['monthly'])
              @foreach ($row['weeks'] as $w)<td class="{{ $w ? '' : 'zero' }}">{{ $kg($w) }}</td>@endforeach
            @endif
            <td class="{{ $row['kg'] ? '' : 'zero' }}">{{ $kg($row['kg']) }}</td>
          </tr>
        @empty
          <tr><td class="text zero" colspan="{{ $svc['monthly'] ? 7 : 2 }}">No services</td></tr>
        @endforelse
        <tr class="total">
          <td class="text">Grand total</td>
          @if ($svc['monthly'])
            @foreach ($svc['totals']['weeks'] as $w)<td>{{ $kg($w) }}</td>@endforeach
          @endif
          <td>{{ $kg($svc['totals']['kg']) }}</td>
        </tr>
      </tbody>
    </table>
    <div class="foot-note">Quantities in kilograms; sewage converted at 1 m³ = {{ $report['factor'] }} t. Completed trips only; cancelled and supply trips are not counted.</div>
  </div>

@else
  {{-- ───────────────────────── Waste Diversion Certificate ───────────────────────── --}}
  @php $l = $letter; $facilities = $l['facilities'] === [] ? '—' : implode(', ', $l['facilities']); @endphp
  <table class="doc-head">
    <tr>
      <td style="width: 44pt"><img src="{{ Brand::logoPath() }}" alt=""></td>
      <td>
        <div class="company">GCM Waste Management</div>
        <div class="company-sub">{{ config('trip_documents.company_name') }}</div>
      </td>
      <td style="width: 52%">
        <div class="doc-title">WASTE DIVERSION LETTER</div>
        <div class="doc-sub">Letter No. {{ $l['number'] }} · {{ $report['period_label'] }}</div>
      </td>
    </tr>
  </table>

  <table class="letter-head">
    <tr>
      <td class="ref"><strong>Letter No.</strong> {{ $l['number'] }}</td>
      <td class="ref" style="text-align: right"><strong>Period</strong> {{ $report['period_label'] }}</td>
    </tr>
  </table>

  <div class="subject">Subject: Waste Diversion Certificate — {{ R::text($l['name']) }}</div>
  <div class="client"><strong>Client:</strong> {{ R::text($report['scope']) }}</div>

  {{-- The FRD's paragraph; the names inside it are shaped one by one (each stays its own phrase in the sentence). --}}
  <div class="body">
    This is to certify that during the period {{ $report['period_label'] }}, for {{ R::text($report['scope']) }},
    a total of {{ $t($l['tons']) }} t of "{{ R::text($l['name']) }}" waste was collected across {{ number_format($l['trips']) }} trips,
    of which {{ number_format($l['recycled_trips']) }} trips ({{ $t($l['recycled_tons']) }} t) were diverted (recycled / reused)
    at {{ R::text($facilities) }}, while {{ number_format($l['landfilled_trips']) }} trips ({{ $t($l['landfilled_tons']) }} t) were landfilled
    — achieving a diversion rate of {{ $pct($l['diversion_rate']) }} against the {{ $report['target'] }}% target.
  </div>

  <table class="tiles">
    <tr>
      <td><div class="tile-value">{{ $t($l['tons']) }} t</div><div class="tile-label">Total transported{{ $l['asset_type'] === 'tank' ? ' ('.$t($l['cbm']).' m³)' : '' }}</div></td>
      <td><div class="tile-value">{{ $t($l['recycled_tons']) }} t</div><div class="tile-label">Recycled</div></td>
      <td><div class="tile-value">{{ $t($l['landfilled_tons']) }} t</div><div class="tile-label">Landfilled (total − recycled)</div></td>
      <td class="accent"><div class="tile-value">{{ $pct($l['diversion_rate']) }}</div><div class="tile-label">Diversion rate (target {{ $report['target'] }}%)</div></td>
    </tr>
  </table>

  <div class="section">PROCESS STEPS</div>
  <table class="data">
    <thead><tr><th class="text" style="width: 8%">No</th><th class="text">Process</th><th class="text">Hauler / Recycler</th></tr></thead>
    <tbody>
      <tr><td class="text">1</td><td class="text">On-site collection &amp; segregation</td><td class="text">GCM Waste Management</td></tr>
      <tr><td class="text">2</td><td class="text">Hauling &amp; transport</td><td class="text">GCM Waste Management</td></tr>
      <tr><td class="text">3</td><td class="text">Sorting &amp; recovery</td><td class="text">{{ R::text($facilities) }}</td></tr>
      <tr><td class="text">4</td><td class="text">Final disposition (recycle / reuse / landfill)</td><td class="text">{{ R::text($facilities) }}</td></tr>
    </tbody>
  </table>

  <div class="foot-note">Diverted includes material reused on the same site. Quantities in tonnes (volume conversion: 1 m³ = {{ $report['factor'] }} t).</div>

  <table class="approvals">
    <tr>
      <td><div class="approval-line"></div><div class="approval-role">PREPARED BY</div><div class="approval-name">GCM Environmental Reporting</div></td>
      <td><div class="approval-line"></div><div class="approval-role">APPROVED BY</div><div class="approval-name">Environmental Manager</div></td>
    </tr>
  </table>
@endif
</body>
</html>
