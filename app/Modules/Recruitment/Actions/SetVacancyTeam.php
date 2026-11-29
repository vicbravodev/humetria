<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyInterviewer;
use Illuminate\Support\Facades\Log;

/**
 * Who hires and who interviews for a vacancy: the hiring manager (an employee RH marked as one) and the interviewers, each a
 * member of the panel (user:{id}) or a hiring manager of the portal (employee:{uuid}). The request checked that they may be.
 */
final readonly class SetVacancyTeam
{
    /**
     * @param  list<string>  $interviewerKeys
     */
    public function handle(Vacancy $vacancy, ?string $hiringManagerEmployeeId, array $interviewerKeys): void
    {
        $vacancy->update(['hiring_manager_employee_id' => $hiringManagerEmployeeId]);
        $keys = array_values(array_unique($interviewerKeys));
        VacancyInterviewer::query()->where('vacancy_id', $vacancy->id)->whereNotIn('interviewer_key', $keys)->delete();
        $kept = VacancyInterviewer::query()->where('vacancy_id', $vacancy->id)->get()->map(fn (VacancyInterviewer $interviewer): string => $interviewer->interviewer_key)->all();

        foreach (array_diff($keys, $kept) as $key) {
            VacancyInterviewer::query()->create(['tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id, 'interviewer_key' => $key]);
        }

        Log::info('recruitment.vacancy_team_set', ['vacancy_id' => $vacancy->id, 'interviewers' => count($keys)]);
    }
}
