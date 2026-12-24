<?php

namespace App\Support;

/**
 * The product's name and logo, in one place — the sidebar/navbar brand, the
 * sign-in screens, the browser tab title and the page loader all read it
 * from here, so a rename is a one-line change.
 *
 * The name is "GLOBAL CLEAR MISSION" in English and "الرسالة الواضحة
 * العالمية" in Arabic (a lang key, so it follows the language switcher).
 * Platform (Super Admin) pages are always English, like the rest of that
 * area, whatever locale the tenant session holds.
 */
final class Brand
{
    public const NAME = 'GLOBAL CLEAR MISSION';

    public static function name(): string
    {
        return request()->is('platform', 'platform/*') ? self::NAME : __(self::NAME);
    }

    /** One line about the product for the page's <meta name="description"> and link previews (og:description). */
    public static function description(): string
    {
        $text = 'GLOBAL CLEAR MISSION portal: waste transport and recycling trips, contracts, fleet and sustainability reports.';

        return request()->is('platform', 'platform/*') ? $text : __($text);
    }

    public static function logoUrl(): string
    {
        return asset('assets/img/branding/logo-light.png');
    }

    /** The same logo as a file path, for DomPDF (which reads the file rather than fetching a URL). */
    public static function logoPath(): string
    {
        return public_path('assets/img/branding/logo-light.png');
    }

    /**
     * The logo for e-mails: the same mark with its padding trimmed, 144px (shown at 72px), ~10KB. It is embedded in
     * the message (cid:) by emails/layout rather than linked, so it shows without "load remote images" and without
     * depending on APP_URL being reachable.
     */
    public static function emailLogoPath(): string
    {
        return public_path('assets/img/branding/logo-email.png');
    }

    /**
     * The designer's stylesheet, with a version that changes with every edit so browsers fetch it at once. The file is
     * read next to the index.php that is running: on the server the site's folder is a copy of public/, and that copy
     * is the one the designer edits over FTP. The size is there for FTP programs that keep the file's old date.
     */
    public static function customCssUrl(): string
    {
        $css = 'assets/css/gcm_custom.css';
        $served = dirname((string) request()->server('SCRIPT_FILENAME')).'/'.$css;
        $file = is_file($served) ? $served : public_path($css);

        return asset($css).(is_file($file) ? '?v='.filemtime($file).'-'.filesize($file) : '');
    }
}
