<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Contracts\Seniority;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Surveys\Enums\TenureBand;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Support\Str;

/**
 * Who an application by roster invites: the active people of its work centers (every one of the company when it names none)
 * who are in one of its areas (any, when it names none). Its invitations keep the coarse group each person was invited in,
 * as of the launch: a move afterwards changes nothing.
 */
final readonly class ApplicationAudience
{
    public function __construct(private Roster $roster, private WorkCenters $workCenters, private Seniority $seniority) {}

    /**
     * @param  array<array-key, mixed>  $audience  {work_center_ids: list<string>, area_ids: list<string>}
     * @return array<string, RosterEntry> by id
     */
    public function people(array $audience): array
    {
        $centers = self::ids($audience, 'work_center_ids');
        $areas = self::ids($audience, 'area_ids');
        if ($centers === []) {
            $centers = array_map(fn ($center): string => $center->id, $this->workCenters->all());
        }

        $people = $this->roster->findMany(array_values(array_unique(array_merge([], ...array_values($this->roster->activeIdsInMany($centers))))));

        return $areas === [] ? $people : array_filter($people, fn (RosterEntry $person): bool => in_array($person->areaId, $areas, true));
    }

    /**
     * One invitation per person, with the group they are in today in Mexico.
     *
     * @param  array<string, RosterEntry>  $people
     */
    public function invite(Application $application, array $people): void
    {
        $starts = $this->seniority->startDatesFor(array_keys($people));
        $today = SurveyClock::today();
        $rows = array_map(fn (RosterEntry $person): array => [
            'id' => (string) Str::uuid(),
            'tenant_id' => $application->tenant_id,
            'application_id' => $application->id,
            'employee_id' => $person->id,
            'work_center_id' => $person->workCenterId,
            'area_id' => $person->areaId,
            'tenure_band' => isset($starts[$person->id]) ? TenureBand::on($starts[$person->id], $today)->value : null,
        ], array_values($people));

        foreach (array_chunk($rows, 500) as $chunk) { // @pest-mutate-ignore: DecrementInteger,IncrementInteger
            Invitation::query()->insert($chunk);
        }
    }

    /**
     * @param  array<array-key, mixed>  $audience
     * @return list<string>
     */
    private static function ids(array $audience, string $key): array
    {
        $ids = $audience[$key] ?? [];

        return is_array($ids) ? array_values(array_filter($ids, is_string(...))) : [];
    }
}
