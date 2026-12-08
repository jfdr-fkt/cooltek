<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * The QR code for printed flyers and posters: scanning it opens the site's home page, where people
 * see the services and book. It is drawn on the server, so no outside QR website sees or controls
 * the link. Error correction level Q (about 25% can be lost) keeps a folded or smudged flyer scannable.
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
        return (new Writer(new ImageRenderer(new RendererStyle($size), new SvgImageBackEnd)))
            ->writeString(self::url(), 'UTF-8', ErrorCorrectionLevel::Q());
    }

    /** Picture file, for phones, chats and simple printing. */
    public static function png(int $size = 1200): string
    {
        return (new Writer(new GDLibRenderer($size)))
            ->writeString(self::url(), 'UTF-8', ErrorCorrectionLevel::Q());
    }

    /** The SVG for use inside a page: no XML header, scales with its box, described for screen readers. */
    public static function inlineSvg(string $label): string
    {
        $svg = preg_replace('/^<\?xml[^>]*>\s*/', '', self::svg(320)) ?? '';

        return preg_replace('/^<svg /', '<svg class="h-auto w-full" role="img" aria-label="'.e($label).'" ', $svg) ?? '';
    }
}
