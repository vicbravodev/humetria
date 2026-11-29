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
    private function __construct(private SmallGroups $groups, private bool $floors) {}

    /** An anonymous application, with the minimum per group it froze when it launched. */
    public static function at(int $minimum): self
    {
        return new self(resolve(SmallGroups::class)->at($minimum), true);
    }

    /**
     * A sum of anonymous applications: each one that entered a question already met its own minimum for it, so the sum
     * only keeps the floors of the texts and the index.
     */
    public static function summed(): self
    {
        return new self(resolve(SmallGroups::class)->at(1), true);
    }

    /** An identified survey: what one person answered is shown, so there is no minimum, only nothing for nobody. */
    public static function live(): self
    {
        return new self(resolve(SmallGroups::class)->at(1), false);
    }

    /** Whether a question $n people answered may be shown. */
    public function met(int $n): bool
    {
        return $this->groups->visibleKeys(['n' => $n]) !== [];
    }

    /**
     * The groups of a cut that may be shown, the largest first, with the complementary suppression of Results.
     *
     * @param  array<string, int>  $countByGroup
     * @return list<string>
     */
    public function visible(array $countByGroup): array
    {
        return $this->groups->visibleKeys($countByGroup);
    }

    /** Whether a question's $n open texts may be counted (and read). */
    public function texts(int $n): bool
    {
        return $this->met($n) && (! $this->floors || $n >= config()->integer('surveys.min_comments'));
    }

    /** Whether $n answers are enough for the recommendation index; under it, only the distribution. */
    public function recommend(int $n): bool
    {
        return ! $this->floors || $n >= config()->integer('surveys.min_recommend');
    }
}
