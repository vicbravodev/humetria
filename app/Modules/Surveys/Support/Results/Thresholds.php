<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Results;

use App\Modules\Results\Contracts\SmallGroups;

/**
 * The minimums a result goes through. The minimum per group is never written here: it is the one an anonymous application
 * froze when it launched, asked of Results' SmallGroups. This class only adds the module's stricter floors for texts and
 * the recommendation index. An identified survey is read live, with no minimums.
 */
final readonly class Thresholds
{
    private function __construct(private SmallGroups $groups) {}

    /** An anonymous application, with the minimum per group it froze when it launched. */
    public static function at(int $minimum): self
    {
        return new self(resolve(SmallGroups::class)->at($minimum));
    }

    /** An identified survey: what one person answered is shown, so there is no minimum, only nothing for nobody. */
    public static function live(): self
    {
        return new self(resolve(SmallGroups::class)->at(1));
    }

    /** Whether a question $n people answered may be shown. */
    public function met(int $n): bool
    {
        return $this->groups->visibleKeys(['n' => $n]) !== [];
    }
}
