<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * The QR of an invitation (its link, or its short code), for the person to read with «Escanear invitación» of the app: drawn
 * on the server, so no service outside ever sees the credential. For a page, an SVG data URI (the pages allow data images); for
 * the invitation mail, a PNG that goes inside the mail (mail clients hide SVG and data images). Black on white with its quiet
 * zone, whatever the theme of the screen.
 */
final class AccessQr
{
    private const int SIZE = 480; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    private const int MARGIN = 4; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public static function dataUri(string $text): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(self::SIZE, self::MARGIN), new SvgImageBackEnd)))->writeString($text);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /** The same QR as a PNG, drawn with GD (installed with the app). */
    public static function png(string $text): string
    {
        return (new Writer(new GDLibRenderer(self::SIZE, self::MARGIN)))->writeString($text);
    }
}
