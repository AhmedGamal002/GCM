{{-- One representative's box: name (+ phone), then the signature and the stamp snapshotted on the trip. --}}
@php use App\Domain\Trips\Documents\TripDocumentRenderer as R; @endphp
<div class="sign-title">{{ $title }}</div>
<div class="sign-line">Name: <strong>{{ R::text($person['name']) ?: '—' }}</strong></div>
@if (! empty($withPhone))
  <div class="sign-line">Tel. No.: {{ $person['phone'] ?: '—' }}</div>
@endif
@include('tenant.trips.documents._sign-images')
