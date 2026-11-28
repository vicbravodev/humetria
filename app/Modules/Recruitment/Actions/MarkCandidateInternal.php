<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * RH says a candidate is an employee of the company: the person and all their applications are tied to that employee, who
 * must work in the company today. Nobody is told: their current manager never learns of an internal application (design
 * §5.1). The source of each application stays as it came; the metrics read it from the transitions.
 */
final readonly class MarkCandidateInternal
{
    public function __construct(private Roster $roster) {}

    /**
     * @throws ValidationException on `employee_id` when that person is not an active employee of this company, or already is
     *                             another candidate (then `existing_candidate` and `existing_candidate_name` say which).
     */
    public function handle(Candidate $candidate, string $employeeId, int $by): void
    {
        if ($this->roster->find($employeeId)?->active !== true) {
            throw ValidationException::withMessages(['employee_id' => 'Esa persona no trabaja en la empresa.']);
        }

        // Already a candidate of their own (say, from their portal): RH sees that one or joins the two (MergeCandidates).
        $theirs = Candidate::query()->where('employee_id', $employeeId)->whereKeyNot($candidate->id)->first(['id', 'name']);

        if ($theirs !== null) {
            throw ValidationException::withMessages([
                'employee_id' => 'Esa persona ya tiene su candidatura.', 'existing_candidate' => $theirs->id, 'existing_candidate_name' => $theirs->name,
            ]);
        }

        DB::transaction(function () use ($candidate, $employeeId): void {
            $candidate->update(['employee_id' => $employeeId]);
            Application::query()->where('candidate_id', $candidate->id)->update(['employee_id' => $employeeId]);
        });

        Log::info('recruitment.candidate_marked_internal', ['candidate_id' => $candidate->id, 'employee_id' => $employeeId, 'by' => $by]);
    }
}
