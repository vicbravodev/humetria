<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

/**
 * How many managers approve a request and who can, in order: the levels count steps, the approvers are who may take them
 * (one inactive or away is skipped, so the list is longer than the levels).
 */
final readonly class ApprovalPlan
{
    /**
     * @param  list<string>  $approvers  employee ids, from the first level up, never the person themself
     */
    public function __construct(public int $levels, public array $approvers) {}
}
