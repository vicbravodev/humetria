<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Notifications\OfferExpiring;
use App\Modules\Recruitment\Support\CandidateLinks;
use App\Modules\Recruitment\Support\CandidateWhatsApp;
use App\Modules\Recruitment\Support\OfferWording;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Data\PortalNotice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Reminds the candidate that their offer runs out soon (C-20): by mail and then by WhatsApp (`offer_expiring_v1`), only
 * while RemindExpiringOffers marked it, it still awaits an answer and the application is in the process, as SendOfferEmail.
 */
final class SendOfferExpiring implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $offerId) {}

    public function handle(Companies $companies, CandidateLinks $links, CandidateWhatsApp $whatsApp): void
    {
        $company = $companies->enter($this->tenantId);
        $offer = Offer::query()->where('status', OfferStatus::Sent)->whereNotNull('expiry_reminded_at')->find($this->offerId);
        $application = $offer?->awaitsAnswer() === true ? Application::query()->where('disposition', Disposition::Active)->find($offer->application_id) : null;
        $candidate = $application === null ? null : Candidate::query()->whereNull('blocked_at')->whereNotNull('email')->find($application->candidate_id);
        $vacancy = $application === null ? null : Vacancy::query()->find($application->vacancy_id);

        if ($offer?->expires_at === null || $candidate === null || $vacancy === null) {
            return;
        }

        Notification::route('mail', $candidate->email)->notify(new OfferExpiring($company, $candidate->name, $vacancy->title, OfferWording::moment($offer->expires_at), $links->issue($candidate)));
        $whatsApp->send($candidate, 'offer_expiring_v1', [$vacancy->title, $company->tradeName, PortalNotice::day($offer->expires_at->setTimezone(config()->string('app.display_timezone')))]);
    }
}
