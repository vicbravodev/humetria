<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Support;

use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Data\Stroke;

/** What a signature begun freezes until it completes: the document, who signs (a person or an account) and their name of then, the stroke and the acta's id. */
final readonly class PendingSigning
{
    public function __construct(
        public SignableDocument $document,
        public Signer $signer,
        public string $signerName,
        public ?Stroke $stroke,
        public string $signatureId,
    ) {}
}
