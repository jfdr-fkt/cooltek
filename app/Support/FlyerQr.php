<?php

namespace App\Support;

/**
 * The QR code for printed flyers and posters: scanning it opens the site's home page, where people
 * see the services and book. Drawn by QrCode (on the server, error correction level Q).
 */
final class FlyerQr
{
    /**
     * The site's public address (APP_URL; on Render the service's own address), not the address
     * this page happens to be opened with, so every printed code points to the same place.
     */
    public static function url(): string
    {
        return rtrim((string) config('app.url'), '/').'/';
    }

    /** Vector drawing: sharp at any size, the file print shops ask for. */
    public static function svg(int $size = 1024): string
    {
        return QrCode::svg(self::url(), $size);
    }

    /** Picture file, for phones, chats and simple printing. */
    public static function png(int $size = 1200): string
    {
        return QrCode::png(self::url(), $size);
    }

    /** The SVG for use inside a page: no XML header, scales with its box, described for screen readers. */
    public static function inlineSvg(string $label): string
    {
        return QrCode::inlineSvg(self::url(), $label);
    }
}
