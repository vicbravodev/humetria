<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Results;

use App\Modules\Surveys\Enums\CutAttribute;
use App\Modules\Surveys\Enums\FindingType;
use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Support\Definition\Question;

/**
 * «Lo que dicen los datos»: at most one finding of each kind (so five at most), the one that matters most first. Every
 * figure comes from a result that may be shown (Scope, QuestionTally): nothing of a hidden question, of a group under the
 * minimum nor of an application without results enters a finding. Subjects are the scales and matrix rows (Scope::items())
 * and, for a change or a gap, the main question too.
 *
 * - strength and opportunity: the best and the worst rated subject, against the survey's average favorable;
 * - change: the subject that moved most, 5 points or more, against the comparable application before (a sum: from the first
 *   application that shows it to the last);
 * - gap: the widest gap, 5 points or more, between two groups the cut shows (a sum: the main indicator against the sum of
 *   another value of the same field);
 * - distinguishes: the subject whose favorable share differs most between those who recommend (9–10) and those who do not
 *   (0–6), only when promoters, passives and detractors each reach the minimum per group (among those who answered the
 *   subject too, so no segment can be worked out from the others) and the main recommendation the index's floor.
 *
 * The impact is provisional: by the size of what the finding says, in points (15 or more high, 8 or more medium).
 */
final class Insights
{
    public const int CHANGE = 5; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    private const int HIGH = 15; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    private const int MEDIUM = 8; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    private const array ORDER = [FindingType::Distinguishes, FindingType::Opportunity, FindingType::Gap, FindingType::Change, FindingType::Strength]; // @pest-mutate-ignore: RemoveArrayItem

    /** @return list<Finding> */
    public static function for(Application $application, ?CutAttribute $cut = null): array
    {
        $scope = Scope::application($application);
        if ($scope === null) {
            return [];
        }
        $previous = MainIndicator::previous($application);
        $before = $previous === null ? null : Scope::application($previous);
        $groups = $cut === null ? null : self::byKey(ResultsBuilder::forApplication($application, $cut));

        return self::sorted([
            ...self::rated($scope),
            self::change($scope, $before === null ? [] : [$before, $scope]),
            $groups === null ? null : self::cutGap($scope, $groups),
            self::distinguishes($scope),
        ]);
    }

    /** @return list<Finding> */
    public static function forPool(ApplicationPool $pool): array
    {
        $scope = Scope::pool($pool);
        if ($scope === null) {
            return [];
        }

        return self::sorted([
            ...self::rated($scope),
            self::poolChange($scope),
            self::poolGap($pool),
            self::distinguishes($scope),
        ]);
    }

    /** @return list<Finding|null> the strength and the opportunity */
    private static function rated(Scope $scope): array
    {
        $items = $scope->items();
        if ($items === []) {
            return [];
        }
        $average = $scope->averageFavorable() ?? 0;
        $best = $items[0];
        $worst = $items[0];
        foreach ($items as $item) {
            $best = $item['favorable'] > $best['favorable'] ? $item : $best;
            $worst = $item['favorable'] < $worst['favorable'] ? $item : $worst;
        }

        return [
            self::finding(FindingType::Strength, $best, ['favorable' => $best['favorable'], 'average' => $average], $best['favorable'] - $average),
            $worst['favorable'] < $best['favorable'] ? self::finding(FindingType::Opportunity, $worst, ['favorable' => $worst['favorable'], 'average' => $average], $average - $worst['favorable']) : null,
        ];
    }

    /**
     * The subject that moved most from the first scope that shows it to the last.
     *
     * @param  list<Scope>  $scopes  in the order they close
     */
    private static function change(Scope $reference, array $scopes): ?Finding
    {
        $found = null;
        foreach (self::subjects($reference) as $subject) {
            $values = array_values(array_filter(array_map(fn (Scope $scope): ?int => self::valueIn($scope, $subject), $scopes), is_int(...)));
            $difference = count($values) < 2 ? 0 : $values[count($values) - 1] - $values[0];
            if (abs($difference) >= self::CHANGE && abs($difference) > abs($found['difference'] ?? 0)) {
                $found = [...$subject, 'from' => $values[0], 'to' => $values[count($values) - 1], 'difference' => $difference];
            }
        }

        return $found === null ? null : self::finding(FindingType::Change, $found, ['from' => $found['from'], 'to' => $found['to'], 'difference' => $found['difference']], abs($found['difference']));
    }

    /** A sum: from the first of its applications that shows a subject to the last. */
    private static function poolChange(Scope $scope): ?Finding
    {
        // Each application of the sum builds its own Scope, which reads its rows again: fine for the few applications a sum
        // joins today. If sums grow to many applications, read the rows once and build every Scope from them.
        return self::change($scope, array_values(array_filter(array_map(
            fn (ApplicationAnswers $answers): ?Scope => Scope::application($answers->application),
            $scope->loaded,
        ))));
    }

    /** @param  array<string, QuestionResult>  $results  the application's results under the cut, by question key */
    private static function cutGap(Scope $scope, array $results): ?Finding
    {
        $found = null;
        foreach (self::subjects($scope) as $subject) {
            $values = [];
            foreach ($results[$subject['question']->key]->groups ?? [] as $group => $result) {
                $value = self::valueOf($result, $subject);
                if ($value !== null) {
                    $values[$group] = $value;
                }
            }
            $found = self::wider($found, $subject, $values);
        }

        return self::gap($found);
    }

    /** A sum: its main indicator against the sum of each other value of its field. */
    private static function poolGap(ApplicationPool $pool): ?Finding
    {
        $values = [];
        $others = [];
        foreach ($pool->survey->applications()->get(['id', 'field_values']) as $application) {
            $value = $application->field_values[$pool->fieldKey] ?? null;
            if (is_string($value) && $value !== $pool->value) {
                $others[$value] = $value;
            }
        }
        foreach ([$pool->value, ...array_values($others)] as $value) {
            $indicator = MainIndicator::forPool(ApplicationPool::byField($pool->survey, $pool->fieldKey, $value));
            if ($indicator !== null) {
                $values[$value] = $indicator->value;
            }
        }
        $main = Scope::pool($pool)?->definition->mainQuestion();
        if ($main === null || ! isset($values[$pool->value])) {
            return null;
        }

        // Only the gaps of this value against the others.
        $found = null;
        foreach ($values as $other => $value) {
            if ((string) $other !== $pool->value) {
                $found = self::wider($found, ['question' => $main, 'row' => null, 'main' => true], [$pool->value => $values[$pool->value], $other => $value]);
            }
        }

        return self::gap($found);
    }

    /**
     * The widest of the gap found so far and the one between the highest and the lowest of `$values`, 5 points or more.
     *
     * @param  array{question: Question, row: int|null, main: bool, high: int, low: int, highGroup: string, lowGroup: string}|null  $found
     * @param  array{question: Question, row: int|null, main: bool}  $subject
     * @param  array<array-key, int>  $values  by group
     * @return array{question: Question, row: int|null, main: bool, high: int, low: int, highGroup: string, lowGroup: string}|null
     */
    private static function wider(?array $found, array $subject, array $values): ?array
    {
        if (count($values) < 2) {
            return $found;
        }
        arsort($values);
        $high = (string) array_key_first($values);
        $low = (string) array_key_last($values);
        $difference = $values[$high] - $values[$low];
        $widest = $found === null ? 0 : $found['high'] - $found['low'];

        return $difference >= self::CHANGE && $difference > $widest
            ? [...$subject, 'high' => $values[$high], 'low' => $values[$low], 'highGroup' => $high, 'lowGroup' => $low]
            : $found;
    }

    /** @param  array{question: Question, row: int|null, main: bool, high: int, low: int, highGroup: string, lowGroup: string}|null  $found */
    private static function gap(?array $found): ?Finding
    {
        if ($found === null) {
            return null;
        }
        $difference = $found['high'] - $found['low'];

        return self::finding(FindingType::Gap, $found, ['high' => $found['high'], 'low' => $found['low'], 'difference' => $difference, 'highGroup' => $found['highGroup'], 'lowGroup' => $found['lowGroup']], $difference);
    }

    private static function distinguishes(Scope $scope): ?Finding
    {
        $main = $scope->definition->mainQuestion();
        if ($main === null || $main->type !== QuestionType::Recommend || ! self::segmented($scope->groups, $scope->rows($main), $main, null, true)) {
            return null;
        }

        $found = null;
        foreach ($scope->items() as $item) {
            $rows = [];
            foreach ($scope->rowsByApplication($main, $item['question']) as $application) {
                $answered = array_values(array_filter($application['rows'], fn (array $answers): bool => Scope::valueIn($answers, $item['question'], $item['row']) !== null));
                // Each application's segments hold in it alone before they are summed.
                if (self::segmented($application['thresholds'], $answered, $main, $item, false)) {
                    array_push($rows, ...$answered);
                }
            }
            if (! self::segmented($scope->groups, $rows, $main, $item, false)) {
                continue;
            }
            $promoters = self::favorableAmong($rows, $main, $item, 9, 10);
            $detractors = self::favorableAmong($rows, $main, $item, 0, 6);
            if ($promoters - $detractors !== 0 && abs($promoters - $detractors) > abs($found['difference'] ?? 0)) {
                $found = [...$item, 'promoters' => $promoters, 'detractors' => $detractors, 'difference' => $promoters - $detractors];
            }
        }

        return $found === null ? null : self::finding(FindingType::Distinguishes, $found, ['promoters' => $found['promoters'], 'detractors' => $found['detractors'], 'difference' => $found['difference']], abs($found['difference']));
    }

    /**
     * Whether promoters, passives and detractors among these responses may each be told apart: each reaches the minimum per
     * group (with the complementary suppression), and the whole the index's floor when asked.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array{question: Question, row: int|null, favorable: int}|null  $item
     */
    private static function segmented(Thresholds $groups, array $rows, Question $main, ?array $item, bool $floor): bool
    {
        $segments = ['promoters' => 0, 'passives' => 0, 'detractors' => 0];
        foreach ($rows as $answers) {
            $score = Scope::valueIn($answers, $main);
            if ($score !== null && ($item === null || Scope::valueIn($answers, $item['question'], $item['row']) !== null)) {
                $segments[$score >= 9 ? 'promoters' : ($score >= 7 ? 'passives' : 'detractors')]++;
            }
        }

        return count($groups->visible($segments)) === 3 && (! $floor || array_sum($segments) >= config()->integer('surveys.min_recommend'));
    }

    /**
     * The favorable share (4 or 5) of the subject among those who gave the main question from $from to $to.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array{question: Question, row: int|null, favorable: int}  $item
     */
    private static function favorableAmong(array $rows, Question $main, array $item, int $from, int $to): int
    {
        $answered = 0;
        $favorable = 0;
        foreach ($rows as $answers) {
            $score = Scope::valueIn($answers, $main);
            $value = Scope::valueIn($answers, $item['question'], $item['row']);
            if ($score !== null && $value !== null && $score >= $from && $score <= $to) {
                $answered++;
                $favorable += $value >= 4 ? 1 : 0;
            }
        }

        return intdiv(200 * $favorable + $answered, 2 * $answered);
    }

    /** @return list<array{question: Question, row: int|null, main: bool}> the scales and matrix rows, then the main question */
    private static function subjects(Scope $scope): array
    {
        $subjects = array_map(fn (array $item): array => ['question' => $item['question'], 'row' => $item['row'], 'main' => false], $scope->items());
        $main = $scope->definition->mainQuestion();

        return $main === null ? $subjects : [...$subjects, ['question' => $main, 'row' => null, 'main' => true]];
    }

    /** @param  array{question: Question, row: int|null, main: bool}  $subject */
    private static function valueIn(Scope $scope, array $subject): ?int
    {
        $own = $scope->definition->question($subject['question']->key);

        return $own !== null && $own->comparableWith($subject['question']) ? self::valueOf($scope->result($own), $subject) : null;
    }

    /**
     * The figure of a subject in a result that may be shown: the main indicator's, a matrix row's favorable or a scale's.
     *
     * @param  array{question: Question, row: int|null, main: bool}  $subject
     */
    private static function valueOf(QuestionResult $result, array $subject): ?int
    {
        return match (true) { // @pest-mutate-ignore: TrueToFalse
            $result->hidden => null,
            $subject['main'] => MainIndicator::valueOf($result),
            $subject['row'] !== null => $result->matrix[$subject['row']]['favorable'] ?? null,
            default => $result->favorable,
        };
    }

    /**
     * @param  array{question: Question, row: int|null}  $subject
     * @param  array<string, int|string>  $numbers
     */
    private static function finding(FindingType $type, array $subject, array $numbers, int $size): Finding
    {
        $impact = $size >= self::HIGH ? 'high' : ($size >= self::MEDIUM ? 'medium' : 'low');

        return new Finding($type, $impact, $subject['question']->key, $subject['row'], $numbers);
    }

    /**
     * @param  list<Finding|null>  $findings
     * @return list<Finding>
     */
    private static function sorted(array $findings): array
    {
        $rank = ['high' => 0, 'medium' => 1, 'low' => 2];
        $found = array_values(array_filter($findings));
        usort($found, fn (Finding $a, Finding $b): int => [$rank[$a->impact], array_search($a->type, self::ORDER, true)] <=> [$rank[$b->impact], array_search($b->type, self::ORDER, true)]);

        return $found;
    }

    /**
     * @param  list<QuestionResult>  $results
     * @return array<string, QuestionResult>
     */
    private static function byKey(array $results): array
    {
        $byKey = [];
        foreach ($results as $result) {
            $byKey[$result->key] = $result;
        }

        return $byKey;
    }
}
