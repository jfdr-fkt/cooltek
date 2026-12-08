<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * QR codes drawn on the server, so no outside QR website sees or controls the links. Error
 * correction level Q (about 25% can be lost) keeps a folded flyer or a dusty sticker scannable.
 * The SVG uses attributes only (no style), so it passes the Content Security Policy.
 */
final class QrCode
{
    /** Vector drawing: sharp at any size. $margin is the white border, in squares (4 is the standard). */
    public static function svg(string $text, int $size = 1024, int $margin = 4): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle($size, $margin), new SvgImageBackEnd)))
            ->writeString($text, self::encodingFor($text), ErrorCorrectionLevel::Q());
    }

    /** Picture file, for phones, chats and simple printing. */
    public static function png(string $text, int $size = 1200): string
    {
        return (new Writer(new GDLibRenderer($size)))
            ->writeString($text, self::encodingFor($text), ErrorCorrectionLevel::Q());
    }

    /** The SVG for use inside a page: no XML header, scales with its box, described for screen readers. */
    public static function inlineSvg(string $text, string $label, int $margin = 4): string
    {
        $svg = preg_replace('/^<\?xml[^>]*>\s*/', '', self::svg($text, 320, $margin)) ?? '';

        return preg_replace('/^<svg /', '<svg class="h-auto w-full" role="img" aria-label="'.e($label).'" ', $svg) ?? '';
    }

    /**
     * Plain ASCII, as every link here is, is written without a character-set marker (ECI): some older
     * scanner apps cannot read codes that carry one. Other text keeps UTF-8 and its marker.
     */
    private static function encodingFor(string $text): string
    {
        return mb_check_encoding($text, 'ASCII') ? Encoder::DEFAULT_BYTE_MODE_ENCODING : 'UTF-8';
    }
}
