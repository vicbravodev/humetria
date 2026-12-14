<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * A QR drawn on the server as an SVG data URI (the pages allow data images), so no service outside ever sees what it holds:
 * the access link RH hands over on approving a request, and the signup link of a center's poster. Black on white with its
 * quiet zone, whatever the theme of the screen.
 */
final class QrImage
{
    private const int SIZE = 480; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    private const int MARGIN = 4; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public static function dataUri(string $text): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(self::SIZE, self::MARGIN), new SvgImageBackEnd)))->writeString($text);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
