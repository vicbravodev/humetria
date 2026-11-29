<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The candidate opposes the review of their CV with AI from their personal link (LFPDPPP 26 fr. II), as the form records
 * it: every notice of the AI still given is revoked; one who never saw it gets a notice of the current version, revoked
 * at once. Candidate::opposesAi() reads it.
 */
final readonly class OpposeAi
{
    public function handle(Candidate $candidate): void
    {
        // Under the candidate's row: of two taps at once, the second finds the first's opposition.
        DB::transaction(function () use ($candidate): void {
            Candidate::query()->whereKey($candidate->id)->lockForUpdate()->first();
            $this->oppose($candidate);
        });
    }

    private function oppose(Candidate $candidate): void
    {
        if ($candidate->opposesAi()) {
            return;
        }

        $now = CarbonImmutable::now();
        $revoked = CandidateConsent::query()->where('candidate_id', $candidate->id)->where('purpose', ConsentPurpose::AiAssessmentNotice)
            ->whereNull('revoked_at')->update(['revoked_at' => $now]);

        if ($revoked === 0) {
            CandidateConsent::query()->create([
                'tenant_id' => $candidate->tenant_id, 'candidate_id' => $candidate->id, 'purpose' => ConsentPurpose::AiAssessmentNotice,
                'notice_version' => RecruitmentSetting::query()->firstOrFail()->privacy_notice_version, 'given_at' => $now, 'revoked_at' => $now,
            ]);
        }

        Log::info('recruitment.ai_opposed', ['candidate_id' => $candidate->id]);
    }
}
