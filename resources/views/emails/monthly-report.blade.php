@extends('emails.layout')

@section('body')
  <p style="margin:0 0 12px;">{{ __('Hello :name,', ['name' => $recipient->name]) }}</p>

  <p style="margin:0 0 12px;">{{ __('The sustainability report for :month is ready: :trips completed trips are included.', ['month' => $month, 'trips' => number_format($trips)]) }}</p>

  <p style="margin:18px 0;text-align:center;">
    <a href="{{ $url }}" style="display:inline-block;background:#12346a;color:#ffffff;text-decoration:none;padding:12px 28px;border-radius:6px;font-weight:bold;font-size:15px;">{{ __('Open the reports') }}</a>
  </p>

  <p style="margin:0;color:#7b7f8f;font-size:13px;">{{ __('The link opens the reports page set to that month; choose the detailed or the summary report and it will be prepared for download.') }}</p>
@endsection
