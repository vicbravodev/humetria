<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\StageTransition;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The candidate answers the offer from their personal link (design §6.6): «Acepto» or «Declino», with no reason asked. As
 * proof it keeps the exact version answered, the moment in UTC, the address and the browser. Only the offer sent, in time
 * and of an application still in the process: one replaced by a new version, expired or already answered is not. Locked
 * with RH's changes, so a version replaced meanwhile is not accepted; a second tap answers nothing. False when nothing was
 * answered.
 */
final readonly class AnswerOffer
{
    public function __construct(private RecordAudit $audit) {}

    public function handle(Offer $offer, bool $accept, string $ip, string $userAgent): bool
    {
        $answered = DB::transaction(function () use ($offer, $accept, $ip, $userAgent): bool {
            $locked = Offer::query()->lockForUpdate()->find($offer->id);

            // The application locked too (after the offer, as SendOffer does): a rejection committing meanwhile wins or waits.
            $application = $locked === null ? null : Application::query()->whereKey($locked->application_id)->lockForUpdate()->first();

            if ($locked === null || ! $locked->awaitsAnswer() || $application?->disposition !== Disposition::Active) {
                return false;
            }

            $now = CarbonImmutable::now();
            $locked->update([
                'status' => $accept ? OfferStatus::Accepted : OfferStatus::Declined, 'answered_at' => $now, 'answered_by' => 'candidate',
                'accepted_ip' => Str::limit($ip, 45, ''), 'accepted_user_agent' => Str::limit($userAgent, 500, ''),
            ]);

            if ($accept) {
                StageTransition::accepted($application, 'candidate', $now);
            }
            $this->audit->handle($accept ? 'recruitment.offer_accepted' : 'recruitment.offer_declined', $locked, ['application_id' => $locked->application_id, 'version' => $locked->version]);

            return true;
        });

        if ($answered) {
            Log::info($accept ? 'recruitment.offer_accepted' : 'recruitment.offer_declined', ['offer_id' => $offer->id, 'application_id' => $offer->application_id, 'by' => 'candidate']);
        }

        return $answered;
    }
}
