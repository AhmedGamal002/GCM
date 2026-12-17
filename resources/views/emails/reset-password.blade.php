@extends('emails.layout')

@section('body')
  <p style="margin:0 0 14px;">{{ __('Hello :name,', ['name' => $user->name]) }}</p>

  <p style="margin:0 0 14px;">{{ __('We received a request to reset the password of your account. Choose a new password from the button below.') }}</p>

  <p style="margin:22px 0;text-align:center;">
    <a href="{{ $url }}" style="display:inline-block;background:#12346a;color:#ffffff;text-decoration:none;padding:12px 28px;border-radius:6px;font-weight:bold;font-size:15px;">{{ __('Reset Password') }}</a>
  </p>

  <p style="margin:0 0 14px;">{{ trans_choice('{1} The link is valid for :count minute and can be used once.|[2,*] The link is valid for :count minutes and can be used once.', $expiresInMinutes) }}</p>

  <p style="margin:0 0 14px;color:#7b7f8f;font-size:13px;">{{ __('If you did not ask to reset your password, ignore this e-mail: your password stays as it is.') }}</p>

  <p style="margin:18px 0 0;padding-top:14px;border-top:1px solid #eef0f5;color:#7b7f8f;font-size:12px;">
    {{ __('If the button does not open, copy this link into your browser:') }}<br>
    <a href="{{ $url }}" dir="ltr" style="color:#12346a;word-break:break-all;">{{ $url }}</a>
  </p>
@endsection
