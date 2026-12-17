{{-- The shell of every e-mail the system sends: the GCM logo and name, the message, a quiet footer. Inline styles
     only (mail clients drop <style>); direction follows the language of the message. The logo is embedded (cid:) —
     $message is there whenever the mailer renders the view, including Mailable::render() for previews, which turns
     it into a data: URI.

     Messages use: <p style="margin:0 0 14px;"> for paragraphs, the brand navy #12346a for buttons and figures,
     and #7b7f8f at 13px for the closing note. --}}
@php
  $rtl = app()->getLocale() === 'ar';
  $align = $rtl ? 'right' : 'left';
  $brand = \App\Support\Brand::name();
  $logo = isset($message) ? $message->embed(\App\Support\Brand::emailLogoPath()) : asset('assets/img/branding/logo-email.png');
  $font = "'Cairo', 'Segoe UI', Tahoma, Arial, sans-serif";
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="x-apple-disable-message-reformatting">
  <title>{{ $brand }}</title>
  {{-- The platform font where the mail client loads web fonts (Apple Mail, iOS); Tahoma/Arial elsewhere. --}}
  <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;700&display=swap" rel="stylesheet">
</head>
<body style="margin:0;padding:0;background:#f3f5f9;font-family:{{ $font }};color:#2f3349;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f5f9;padding:32px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border:1px solid #e4e7ee;border-top:4px solid #398033;border-radius:10px;">
          <tr>
            <td align="center" style="padding:28px 32px 20px;border-bottom:1px solid #eef0f5;">
              <img src="{{ $logo }}" width="72" height="72" alt="GCM" style="display:block;width:72px;height:72px;border:0;outline:none;text-decoration:none;">
              <div style="margin-top:12px;font-family:{{ $font }};font-size:15px;font-weight:bold;letter-spacing:{{ $rtl ? '0' : '1.5px' }};color:#12346a;">{{ $brand }}</div>
            </td>
          </tr>
          <tr>
            <td dir="{{ $rtl ? 'rtl' : 'ltr' }}" style="padding:28px 32px;font-family:{{ $font }};font-size:15px;line-height:1.7;color:#2f3349;text-align:{{ $align }};">
              @yield('body')
            </td>
          </tr>
          <tr>
            <td align="center" style="padding:18px 32px;background:#f8f9fb;border-top:1px solid #eef0f5;border-radius:0 0 10px 10px;font-family:{{ $font }};font-size:12px;line-height:1.6;color:#7b7f8f;">
              {{ __('This message was sent automatically by :app. Please do not reply to it.', ['app' => $brand]) }}<br>
              <span dir="ltr">&copy; {{ now()->year }}</span> {{ $brand }}
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
