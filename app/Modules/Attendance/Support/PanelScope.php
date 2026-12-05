<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Illuminate\Support\Str;

/**
 * Whom a list of RH's panel is about: the people active in the company's centers in use, or in one of them, and the
 * name of each center. Two queries, whatever the number of people.
 *
 * Of a week (the overview's), three more: the people of that week and not only of today. Whoever was hired after it is not
 * of it, whoever left and marked in it is, and a person is of the center where they marked that week (the one they have
 * when they marked there too), or of the one they have today when they marked nothing. ponytail: a person who moved and marked nothing that week counts in today's center; read
 * Organization's Placements per person if RH needs it exact.
 */
final readonly class PanelScope
{
    /**
     * @param  array<string, string>  $names  the name of each center in use, by id
     * @param  list<string>  $people  the ids of the people in scope
     * @param  array<string, list<string>>  $byCenter  the ids of the active people of each center in use, by center id
     * @param  array<string, string>  $centerOf  the center of each person in scope, the week's when a week was asked
     * @param  array<string, string>  $baseOf  of a week, the center each person in scope has today, their base (criterio 4.2)
     */
    private function __construct(public array $names, public array $people, public array $byCenter, public array $centerOf = [], public array $baseOf = []) {}

    public static function of(WorkCenters $workCenters, Roster $roster, ?WorkCenterSummary $center, ?WeekPeriod $week = null): self
    {
        $names = [];
        foreach ($workCenters->all() as $summary) {
            if (! $summary->archived) {
                $names[$summary->id] = $summary->name;
            }
        }
        $byCenter = $names === [] ? [] : $roster->activeIdsInMany(array_keys($names));
        $scope = $center === null ? array_keys($names) : [$center->id];

        if ($week === null) {
            return new self($names, array_merge([], ...array_values(array_intersect_key($byCenter, array_flip($scope)))), $byCenter);
        }

        [$centerOf, $baseOf] = self::during($roster, $week, $byCenter, array_flip($scope));

        return new self($names, array_keys($centerOf), $byCenter, $centerOf, $baseOf);
    }

    /**
     * The center of each active person in the week, among those in scope, and the one they have today.
     *
     * @param  array<string, list<string>>  $byCenter
     * @param  array<string, int>  $scope  the centers in view, as keys
     * @return array{0: array<string, string>, 1: array<string, string>} center id by employee id: the week's and today's
     */
    private static function during(Roster $roster, WeekPeriod $week, array $byCenter, array $scope): array
    {
        $marked = [];
        foreach (AttendanceMark::query()->where('marked_at', '>=', $week->startUtc())->where('marked_at', '<', $week->nextStartUtc())
            ->distinct()->orderBy('work_center_id')->get(['employee_id', 'work_center_id']) as $mark) {
            $marked[$mark->employee_id][] = $mark->work_center_id;
        }
        $last = $week->end()->toDateString();
        $centerOf = [];
        $baseOf = [];

        // Whoever left is of the week only when they marked in it.
        foreach ($roster->findMany(array_values(array_unique([...array_merge([], ...array_values($byCenter)), ...array_keys($marked)]))) as $id => $person) {
            $centers = array_values(array_filter($marked[$id] ?? [$person->workCenterId], fn (string $centerId): bool => isset($scope[$centerId])));
            $hired = $person->hiredOn === null || $person->hiredOn->toDateString() <= $last;

            if ($centers !== [] && $hired && ($person->active || isset($marked[$id]))) {
                // The center they have, when they also marked there.
                $centerOf[$id] = in_array($person->workCenterId, $centers, true) ? $person->workCenterId : $centers[0];
                $baseOf[$id] = $person->workCenterId;
            }
        }

        return [$centerOf, $baseOf];
    }

    /** The center a list is narrowed to: none when not asked; a 404 for one not in use of the company, or not an id. */
    public static function center(WorkCenters $workCenters, string $id): ?WorkCenterSummary
    {
        if ($id === '') {
            return null;
        }

        return (Str::isUuid($id) ? $workCenters->findActive($id) : null) ?? abort(404);
    }
}
