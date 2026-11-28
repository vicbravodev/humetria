<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;

/** The answer to an offer that RH records by hand (by phone or on paper): which, on what day, and the signed letter if there is one. */
final readonly class OfferAnswerData
{
    public function __construct(
        public bool $accept,
        public CarbonImmutable $answeredOn,
        public ?UploadedFile $letter,
    ) {}
}
