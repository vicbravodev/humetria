<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Support;

use App\Modules\Signatures\Models\Signature;
use App\Support\PrintedDocument;

/** The folio printed on an acta: `ACT`, the year it was signed in Mexico's time and the end of its id. */
final class SignatureFolio
{
    public static function of(Signature $signature): string
    {
        return PrintedDocument::folio('ACT', $signature->id, $signature->signed_at->setTimezone(config()->string('app.display_timezone')));
    }
}
