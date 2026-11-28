<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\CriterionKind;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\Vacancy;
use Illuminate\Support\Facades\Log;

/**
 * The criteria of the profile of a vacancy, in their order. A criterion that stays keeps its id (the interview kit and the
 * assessments point at it); one that is no longer sent goes.
 */
final readonly class SaveCriteria
{
    /**
     * @param  list<array{id: string|null, text: string, kind: CriterionKind}>  $criteria
     */
    public function handle(Vacancy $vacancy, array $criteria): void
    {
        $existing = JobCriterion::query()->where('vacancy_id', $vacancy->id)->get()->keyBy('id');
        $kept = [];

        foreach ($criteria as $position => $criterion) {
            $row = ['text' => $criterion['text'], 'kind' => $criterion['kind'], 'position' => $position];
            $current = $criterion['id'] === null ? null : $existing->get($criterion['id']);

            if ($current === null) {
                JobCriterion::query()->create([...$row, 'tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id]);
            } else {
                $current->update($row);
                $kept[] = $current->id;
            }
        }

        JobCriterion::query()->whereKey($existing->keys()->diff($kept)->all())->delete();

        Log::info('recruitment.criteria_saved', ['vacancy_id' => $vacancy->id, 'count' => count($criteria)]);
    }
}
