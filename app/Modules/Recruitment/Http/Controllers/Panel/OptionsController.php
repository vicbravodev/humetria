<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Controllers\Panel;

use App\Modules\Organization\Contracts\Areas;
use App\Modules\Organization\Contracts\JobGrades;
use App\Modules\Organization\Data\JobGradeData;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Illuminate\Http\Request;

/**
 * The centers, grades and areas of the company for the fields of Reclutamiento, a few at a time: whoever recruits may not
 * see the pages of the organization, and still chooses them for a vacancy.
 */
final readonly class OptionsController
{
    public const int LIMIT = 20;

    /** @return list<array{value: string, label: string}> */
    public function centers(Request $request, WorkCenters $centers): array
    {
        return array_map(fn (WorkCenterSummary $center): array => ['value' => $center->id, 'label' => $center->name], $centers->search($this->query($request), self::LIMIT));
    }

    /** @return list<array{value: string, label: string}> */
    public function grades(Request $request, JobGrades $grades): array
    {
        return array_values(array_map(fn (JobGradeData $grade): array => ['value' => $grade->id, 'label' => "{$grade->category} · {$grade->level}"], $grades->page($this->query($request), self::LIMIT)->items()));
    }

    /** By name: a vacancy keeps the name of its area. */
    /** @return list<array{value: string, label: string}> */
    public function areas(Request $request, Areas $areas): array
    {
        return array_map(fn (string $name): array => ['value' => $name, 'label' => $name], $areas->search($this->query($request)));
    }

    private function query(Request $request): string
    {
        return $request->string('q')->trim()->limit(100, '')->toString();
    }
}
