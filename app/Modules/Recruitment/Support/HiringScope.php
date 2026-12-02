<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewInterviewer;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Recruitment\Models\Scorecard;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyInterviewer;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a boss of the portal may reach (design §6.4, §6.9): the vacancies where they are the hiring manager or an interviewer
 * (of the vacancy, or of one of its interviews), and the candidates of those, never a blocked one. An internal application
 * is therefore seen by the applicant's current manager only when that manager is on that same vacancy (design §5.1).
 * Anything else is a 404.
 */
final readonly class HiringScope
{
    /** @return Builder<Vacancy> */
    public function vacancies(string $employeeId): Builder
    {
        $key = self::key($employeeId);

        return Vacancy::query()->where(fn (Builder $mine) => $mine->where('hiring_manager_employee_id', $employeeId)
            ->orWhereIn('id', VacancyInterviewer::query()->select('vacancy_id')->where('interviewer_key', $key))
            ->orWhereIn('id', Application::query()->select('vacancy_id')->whereIn('id', Interview::query()->select('application_id')->whereIn('id', self::interviews($employeeId)))));
    }

    public function vacancy(string $employeeId, string $id): Vacancy
    {
        return $this->vacancies($employeeId)->findOrFail($id);
    }

    /** @return Builder<Application> */
    public function applications(string $employeeId): Builder
    {
        return Application::query()->whereIn('vacancy_id', $this->vacancies($employeeId)->select('id'))
            ->whereIn('candidate_id', Candidate::query()->select('id')->whereNull('blocked_at'));
    }

    public function application(string $employeeId, string $id): Application
    {
        return $this->applications($employeeId)->findOrFail($id);
    }

    /** One of the boss's own requisitions. */
    public function requisition(string $employeeId, string $id): Requisition
    {
        return Requisition::query()->where('requested_by_employee_id', $employeeId)->findOrFail($id);
    }

    /**
     * The interviews the boss is on and has not scored yet.
     *
     * @return Builder<Interview>
     */
    public function unscored(string $employeeId): Builder
    {
        return Interview::query()->whereIn('id', self::interviews($employeeId))->whereNull('cancelled_at')
            ->whereNotIn('id', Scorecard::query()->select('interview_id')->where('interviewer_key', self::key($employeeId)));
    }

    /** How the boss is named on a team: `employee:{uuid}`. */
    public static function key(string $employeeId): string
    {
        return "employee:{$employeeId}";
    }

    /** @return Builder<InterviewInterviewer> */
    private static function interviews(string $employeeId): Builder
    {
        return InterviewInterviewer::query()->select('interview_id')->where('interviewer_key', self::key($employeeId));
    }
}
