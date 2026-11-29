<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Data;

/** A CV as the candidate gave it: its name, its type (PDF or DOCX) and its bytes. */
final readonly class HiredCvData
{
    public function __construct(
        public string $filename,
        public string $mime,
        public string $contents,
    ) {}
}
