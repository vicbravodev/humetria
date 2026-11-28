<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use Illuminate\Http\UploadedFile;

/**
 * A candidate RH adds by hand to a vacancy: who they are, where they came from (always), their CV if RH has it, and the
 * employee they are when they already work in the company. Never their age, sex, marital status, photo or health.
 */
final readonly class ManualApplicantData
{
    public function __construct(
        public string $name,
        public string $email,
        public ?string $mobile,
        public ?string $sourceId,
        public ?string $employeeId,
        public ?UploadedFile $cv,
    ) {}
}
