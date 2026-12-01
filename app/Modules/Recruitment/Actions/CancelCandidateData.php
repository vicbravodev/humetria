<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\DataRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * «Cancelar sus datos» (C-09; LFPDPPP art. 25, decided 2026-11-30): the request is answered first (the email still reaches
 * them, blocked or not), what was still in process is withdrawn as theirs, and the person is blocked today: nobody sees them
 * anymore and the retention erases them after the block (C-07). Someone hired keeps their data while they work there. The
 * bitácora says it happened, by which request and how many applications it withdrew.
 */
final readonly class CancelCandidateData
{
    public function __construct(private AnswerDataRequest $answer, private WithdrawApplication $withdraw, private RecordAudit $audit) {}

    /**
     * @throws ValidationException on `request` when the person works in the company.
     */
    public function handle(DataRequest $request, int $by): void
    {
        // Every ficha of their email still visible: a second application RH has not merged is the same person, and the
        // personal link that filed the request proves the inbox.
        $candidate = Candidate::query()->findOrFail($request->candidate_id);
        $fichas = Candidate::query()->whereNull('blocked_at')
            ->where(fn ($same) => $same->whereKey($candidate->id)->when($candidate->email !== null, fn ($query) => $query->orWhere('email', $candidate->email)))
            ->pluck('id');
        $works = Application::query()->whereIn('candidate_id', $fichas)->where('disposition', Disposition::Hired)
            ->whereIn('candidate_id', Candidate::query()->select('id')->whereNull('employment_ended_at'))->exists();

        if ($works) {
            throw ValidationException::withMessages(['request' => 'Trabaja en la empresa: sus datos no se cancelan mientras trabaje. Responde con la razón.']);
        }

        DB::transaction(function () use ($request, $candidate, $fichas, $by): void {
            if (! $this->answer->handle($request, $by)) {
                return;
            }

            $withdrawn = Application::query()->whereIn('candidate_id', $fichas)->where('disposition', Disposition::Active)->get()
                ->filter(fn (Application $application): bool => $this->withdraw->handle($application))->count();
            Candidate::query()->whereIn('id', $fichas)->whereNull('blocked_at')->update(['blocked_at' => CarbonImmutable::now()]);
            DataRequest::query()->whereKey($request->id)->update(['outcome' => 'cancelled']);

            $this->audit->handle('recruitment.candidate_data_cancelled', $candidate, ['data_request_id' => $request->id, 'kind' => $request->type->value, 'applications_withdrawn' => $withdrawn, 'candidates' => $fichas->count()]);
            Log::info('recruitment.candidate_data_cancelled', ['candidate_id' => $candidate->id, 'data_request_id' => $request->id, 'applications_withdrawn' => $withdrawn, 'candidates' => $fichas->count()]);
        });
    }
}
