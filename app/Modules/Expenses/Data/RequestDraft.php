<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Data;

use App\Modules\Expenses\Enums\RequestKind;
use Carbon\CarbonImmutable;

/** What a person asks for, before it is checked: whose it is comes from their session, never from what they sent. */
final readonly class RequestDraft
{
    /**
     * @param  list<LineDraft>  $lines
     */
    public function __construct(
        public string $employeeId,
        public RequestKind $kind,
        public string $reason,
        public ?string $projectId,
        public CarbonImmutable $startsOn,
        public CarbonImmutable $endsOn,
        public array $lines,
    ) {}
}
