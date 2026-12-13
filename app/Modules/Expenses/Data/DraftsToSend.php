<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Data;

/** The expenses a person kept that they now ask to be reimbursed, in one request. */
final readonly class DraftsToSend
{
    /**
     * @param  list<string>  $draftIds  the ids of the expenses, as the person picked them
     * @param  array<string, string>  $overrunReasons  why each goes past the policy, by its id, written now: over the one it kept
     */
    public function __construct(
        public string $employeeId,
        public array $draftIds,
        public string $reason,
        public ?string $projectId = null,
        public array $overrunReasons = [],
    ) {}
}
