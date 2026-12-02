<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Contracts\Members;
use Illuminate\Support\Facades\Log;

/**
 * Who hears of an interview, as its invitation and its cancellation read it when they run: the interview with its
 * application, candidate and vacancy; the candidate's email while in the process and not blocked; an interviewer's email by
 * their key (`user:{id}`, `employee:{uuid}`).
 */
final readonly class InterviewRecipients
{
    public function __construct(private Members $members, private Roster $roster) {}

    /**
     * @return array{Interview, Application, Candidate, Vacancy}|null null when any of them is gone
     */
    public function load(string $interviewId): ?array
    {
        $interview = Interview::query()->find($interviewId);
        $application = $interview === null ? null : Application::query()->find($interview->application_id);
        $candidate = $application === null ? null : Candidate::query()->find($application->candidate_id);
        $vacancy = $application === null ? null : Vacancy::query()->find($application->vacancy_id);

        return $interview === null || $application === null || $candidate === null || $vacancy === null ? null : [$interview, $application, $candidate, $vacancy];
    }

    /** The candidate's email, or null when out of the process, blocked or without one. */
    public function candidateEmail(Application $application, Candidate $candidate): ?string
    {
        return $application->disposition === Disposition::Active && $candidate->blocked_at === null ? $candidate->email : null;
    }

    /** An interviewer's email, or null (logged as `$skipped`) when they have none or left the company. */
    public function interviewerEmail(string $key, string $skipped, string $interviewId): ?string
    {
        [$kind, $id] = explode(':', $key, 2);
        $email = $kind === 'user' ? (ctype_digit($id) ? $this->members->find(intval($id))?->email : null) : $this->roster->find($id)?->email;

        if ($email === null || $email === '') {
            Log::info($skipped, ['interview_id' => $interviewId, 'reason' => 'no_email']);

            return null;
        }

        return $email;
    }
}
