<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** The QR of an acta's public page, printed on the acta: a plain SVG (black square modules on white, quiet zone of 4) as a data URI. */
final class VerificationQr
{
    private const int SIZE = 320; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    private const int MARGIN = 4; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public static function dataUri(string $url): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode((new Writer(new ImageRenderer(new RendererStyle(self::SIZE, self::MARGIN), new SvgImageBackEnd)))->writeString($url));
    }
}
