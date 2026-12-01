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
 * The candidate accepts or takes back, from their personal link, the notices of their application by WhatsApp (C-06): a
 * consent of the current notice, or every valid one revoked at once. Only the person does this, never RH, and only with a
 * mobile to send to. Asking for what already is changes nothing; the earlier rows stay as history.
 */
final readonly class SetWhatsAppConsent
{
    public function handle(Candidate $candidate, bool $given): void
    {
        $changed = DB::transaction(function () use ($candidate, $given): bool {
            Candidate::query()->whereKey($candidate->id)->lockForUpdate()->first();
            $valid = CandidateConsent::query()->where('candidate_id', $candidate->id)->where('purpose', ConsentPurpose::WhatsApp)->whereNull('revoked_at');

            if (! $given) {
                return $valid->update(['revoked_at' => CarbonImmutable::now()]) > 0;
            }

            if ($candidate->mobile === null || $valid->exists()) {
                return false;
            }

            CandidateConsent::query()->create([
                'tenant_id' => $candidate->tenant_id, 'candidate_id' => $candidate->id, 'purpose' => ConsentPurpose::WhatsApp,
                'notice_version' => RecruitmentSetting::query()->firstOrFail()->privacy_notice_version, 'given_at' => CarbonImmutable::now(),
            ]);

            return true;
        });

        if ($changed) {
            Log::info('recruitment.whatsapp_consent_changed', ['candidate_id' => $candidate->id, 'given' => $given]);
        }
    }
}
