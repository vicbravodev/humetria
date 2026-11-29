<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

/** A candidate's file as `RecruitmentFiles` kept it: where, how heavy, what its content proved it is, and what the person called it. */
final readonly class StoredFile
{
    public function __construct(
        public string $path,
        public int $bytes,
        public string $mime,
        public string $originalName,
    ) {}
}
