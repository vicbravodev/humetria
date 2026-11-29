<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Results;

use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Support\Definition\Question;

/**
 * The card results lead with: the main question's figure (the recommendation index, or the favorable share of a scale or
 * matrix), against its goal and against what it was before. It goes through the same minimums as the question's own result:
 * none while the question is hidden or, being a recommendation, under the index's floor; a comparison only when the other
 * scope shows the same question (comparable, and shown there too).
 */
final readonly class MainIndicator
{
    /**
     * @param  'below'|'met'|null  $status  against the goal; null without one
     * @param  int|null  $delta  the value minus the one compared with; null without one
     */
    private function __construct(
        public string $questionKey,
        public int $value,
        public ?int $goal,
        public ?string $status,
        public ?int $delta,
    ) {}

    /** The indicator of an application, compared with an earlier one (see previous()). */
    public static function for(Application $application, ?Application $previous = null): ?self
    {
        return self::of(Scope::application($application), $previous === null ? null : Scope::application($previous));
    }

    /** The indicator of a pool, compared with another pool (another value of the same field). */
    public static function forPool(ApplicationPool $pool, ?ApplicationPool $compared = null): ?self
    {
        return self::of(Scope::pool($pool), $compared === null ? null : Scope::pool($compared));
    }

    /** The application of the same survey that closed last before this one and has results: what «contra la anterior» compares with. Two that close the same day go in the order they were made. */
    public static function previous(Application $application): ?Application
    {
        $survey = $application->survey()->firstOrFail();
        $earlier = null;
        foreach ($survey->applications()->orderBy('closes_on')->orderBy('created_at')->orderBy('id')->get() as $candidate) {
            if ($candidate->id === $application->id) {
                return $earlier;
            }
            if (ApplicationAnswers::hasResults($candidate, $survey->mode)) {
                $earlier = $candidate;
            }
        }

        return null;
    }

    /** The figure of a question's result the indicator reads: the index of a recommendation, the favorable share otherwise. */
    public static function valueOf(QuestionResult $result): ?int
    {
        if ($result->hidden) {
            return null;
        }

        return $result->type === QuestionType::Recommend ? $result->recommend['score'] ?? null : $result->favorable;
    }

    private static function of(?Scope $scope, ?Scope $compared): ?self
    {
        $main = $scope?->definition->mainQuestion();
        if ($scope === null || $main === null) {
            return null;
        }
        $value = self::valueOf($scope->result($main));
        if ($value === null) {
            return null;
        }
        $goal = $scope->definition->goal();
        $before = $compared === null ? null : self::comparedValue($compared, $main);

        return new self(
            $main->key,
            $value,
            $goal,
            $goal === null ? null : ($value >= $goal ? 'met' : 'below'),
            $before === null ? null : $value - $before,
        );
    }

    private static function comparedValue(Scope $compared, Question $main): ?int
    {
        $own = $compared->definition->question($main->key);

        return $own !== null && $own->comparableWith($main) ? self::valueOf($compared->result($own)) : null;
    }
}
