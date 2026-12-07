<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Data;

/** An acta as a list shows it: its folio, who signed, when (d/m/Y H:i, Mexico's time), its level and its verification code. */
final readonly class SignatureSummary
{
    public function __construct(
        public string $id,
        public string $folio,
        public string $signerName,
        public string $signedAt,
        public string $levelLabel,
        public string $verificationCode,
    ) {}
}
