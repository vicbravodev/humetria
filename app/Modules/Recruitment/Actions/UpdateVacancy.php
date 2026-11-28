<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\VacancyOrigin;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyOpening;
use App\Modules\Recruitment\Support\VacancyData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Changes a vacancy. One born of an approved requisition keeps the grade, the openings and the range the requisition fixed,
 * whatever comes. More openings add rows; fewer cancel open ones, never one already filled. The address never changes:
 * it may already be shared.
 */
final readonly class UpdateVacancy
{
    public function __construct(private SetVacancyTeam $team) {}

    public function handle(Vacancy $vacancy, VacancyData $data, int $by): void
    {
        DB::transaction(function () use ($vacancy, $data, $by): void {
            $columns = $data->columns();
            $locked = $vacancy->origin === VacancyOrigin::Requisition;

            if ($locked) {
                unset($columns['job_category'], $columns['job_level'], $columns['salary_min_cents'], $columns['salary_max_cents'], $columns['salary_unit']);
            } else {
                $this->resizeOpenings($vacancy, $data->openingsCount);
            }

            $vacancy->update($columns);
            $this->team->handle($vacancy, $data->hiringManagerEmployeeId, $data->interviewerIds);

            Log::info('recruitment.vacancy_updated', ['vacancy_id' => $vacancy->id, 'by' => $by]);
        });
    }

    private function resizeOpenings(Vacancy $vacancy, int $count): void
    {
        $openings = VacancyOpening::query()->where('vacancy_id', $vacancy->id)->where('status', '!=', 'cancelled')->lockForUpdate()->get();
        $filled = $openings->where('status', 'filled')->count();

        if ($count < max(1, $filled)) {
            throw ValidationException::withMessages(['openings_count' => trans_choice('{1} Ya cubriste 1 plaza: deja al menos 1.|[2,*] Ya cubriste :count plazas: deja al menos :count.', $filled)]);
        }

        $now = now();

        if ($count > $openings->count()) {
            VacancyOpening::query()->insert(array_map(fn (): array => [
                'id' => (string) Str::uuid(), 'tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id, 'status' => 'open', 'created_at' => $now, 'updated_at' => $now,
            ], range(1, $count - $openings->count())));
        }

        $surplus = $openings->where('status', 'open')->sortByDesc('created_at')->take(max(0, $openings->count() - $count));
        VacancyOpening::query()->whereKey($surplus->modelKeys())->update(['status' => 'cancelled', 'closed_at' => $now]);
    }
}
