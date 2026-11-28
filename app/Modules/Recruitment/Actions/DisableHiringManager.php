<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Models\HiringManager;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyInterviewer;
use App\Modules\Recruitment\Support\HiringScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * RH takes the mark away: «Contratación» leaves the person's portal at their next page, and they leave the team of every
 * vacancy not closed (ruling R22): no longer its hiring manager nor one of its interviewers, so the editor saves those
 * vacancies as they are. A closed vacancy, the interviews already scheduled and the scorecards sent stay as history.
 * Gives how many vacancies they left.
 */
final readonly class DisableHiringManager
{
    public function __construct(private RecordAudit $audit) {}

    public function handle(HiringManager $manager, int $by): int
    {
        $employeeId = $manager->employee_id;
        $key = HiringScope::key($employeeId);

        $left = DB::transaction(function () use ($manager, $employeeId, $key): int {
            $vacancies = Vacancy::query()->where('status', '!=', VacancyStatus::Closed)
                ->where(fn ($team) => $team->where('hiring_manager_employee_id', $employeeId)
                    ->orWhereIn('id', VacancyInterviewer::query()->select('vacancy_id')->where('interviewer_key', $key)))
                ->pluck('id')->all();

            Vacancy::query()->whereIn('id', $vacancies)->where('hiring_manager_employee_id', $employeeId)->update(['hiring_manager_employee_id' => null]);
            VacancyInterviewer::query()->whereIn('vacancy_id', $vacancies)->where('interviewer_key', $key)->delete();
            $manager->delete();
            $this->audit->handle('recruitment.hiring_manager_disabled', $manager, ['employee_id' => $employeeId, 'vacancies' => count($vacancies)]);

            return count($vacancies);
        });

        Log::info('recruitment.hiring_manager_disabled', ['employee_id' => $employeeId, 'vacancies' => $left, 'by' => $by]);

        return $left;
    }
}
