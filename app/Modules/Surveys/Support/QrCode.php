<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** The QR of an open link, drawn on the server as an SVG: no service outside ever sees the address it carries. */
final readonly class QrCode
{
    private const int SIZE = 480; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    private const int MARGIN = 2; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function svg(string $text): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(self::SIZE, self::MARGIN), new SvgImageBackEnd)))->writeString($text);
    }
}
