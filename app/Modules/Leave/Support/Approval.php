<?php

declare(strict_types=1);

namespace App\Modules\Leave\Support;

/**
 * What approving vacations does with the days of the periods: where they come from and how many the periods would still
 * hold afterwards. The approval and the queue read it from here, so what RH is told fits is what approving charges. Days
 * given in advance (criterio C-17) are already used: of what the periods hold, only what is over them covers a request,
 * and the rest is given in advance again, only if the policy allows it.
 */
final readonly class Approval
{
    public function __construct(public Allocation $allocation, public int $leftAfter) {}

    /**
     * @param  list<PeriodBalance>  $periods  all of the person's periods
     * @param  int  $advanced  what the person was given in advance: zero or below (Balances::advanced)
     */
    public static function assess(array $periods, int $days, int $advanced): self
    {
        $left = array_sum(array_map(fn (PeriodBalance $period): int => $period->left(), $periods));
        $covered = max(0, min($days, $left + min(0, $advanced)));
        $allocation = $covered === 0 ? new Allocation([], 0) : Allocator::allocate($periods, $covered);

        return new self(new Allocation($allocation->lines, $days - $covered + $allocation->shortBy), $left + $advanced - $days);
    }

    /** Whether the periods cover every day, with none given in advance. */
    public function fits(): bool
    {
        return $this->allocation->covered();
    }
}
