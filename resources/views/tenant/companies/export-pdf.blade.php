@php use App\Support\PdfLabels; @endphp
@include('exports.pdf-table', [
  'title' => __('Client Companies'),
  'headers' => [__('ID'), __('Company'), __('Short name'), __('Business sector'), __('Projects'), __('Users'), __('Status'), __('Created At')],
  'rows' => $companies->map(fn ($c) => [
    $c->code,
    $c->name,
    $c->prefix,
    $c->business_sector,
    $c->projects_count,
    (int) $c->users_count,
    PdfLabels::of($c->operational_status),
    $c->created_at,
  ]),
])
