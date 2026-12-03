@extends('emails.layout')

@section('body')
  <p style="margin:0 0 12px;">{{ __('This is a test message.') }}</p>

  <p style="margin:0;">{{ __('If you are reading it, the e-mail settings work and the system can send e-mail.') }}</p>
@endsection
