<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

/**
 * A new interview: the stage of the vacancy it belongs to, when and where, and who interviews, each by the key of the team
 * of the vacancy (`user:{id}` or `employee:{uuid}`).
 */
final readonly class InterviewData
{
    /**
     * @param  list<string>  $interviewerKeys
     */
    public function __construct(
        public string $stageId,
        public InterviewSlot $slot,
        public array $interviewerKeys,
    ) {}
}
