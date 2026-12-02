<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\EmailTemplate;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Notifications\OfferSent;
use App\Modules\Recruitment\Support\CandidateEmail;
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
 * Tells the candidate they have an offer, with its terms and their personal link to answer it. Only while it is still the
 * offer sent and the application is in the process; an internal candidate without an email gets nothing (RH records the
 * answer by hand). The link is issued here, so no token waits in the queue.
 */
final class SendOfferEmail implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $offerId) {}

    public function handle(Companies $companies, CandidateLinks $links, CandidateWhatsApp $whatsApp): void
    {
        $company = $companies->enter($this->tenantId);
        $offer = Offer::query()->where('status', OfferStatus::Sent)->find($this->offerId);
        $application = $offer === null ? null : Application::query()->where('disposition', Disposition::Active)->find($offer->application_id);
        $candidate = $application === null ? null : Candidate::query()->whereNull('blocked_at')->whereNotNull('email')->find($application->candidate_id);
        $vacancy = $application === null ? null : Vacancy::query()->find($application->vacancy_id);

        if ($offer === null || $candidate === null || $vacancy === null) {
            return;
        }

        Notification::route('mail', $candidate->email)->notify(new OfferSent(
            $company,
            CandidateEmail::template(EmailTemplate::Offer),
            ['candidato' => $candidate->name, 'vacante' => $vacancy->title, 'empresa' => $company->tradeName],
            $links->issue($candidate),
            [
                'Salario: '.OfferWording::pay($offer).'.',
                'Fecha de inicio: '.OfferWording::date($offer->start_on).'.',
                'Contrato: '.OfferWording::contract($offer).'.',
                ...($offer->expires_at === null ? [] : ['Puede responderla hasta el '.OfferWording::moment($offer->expires_at).'.']),
            ],
        ));

        // Its template asks for the day it ends: an offer without one goes by mail only.
        if ($offer->expires_at !== null) {
            $whatsApp->send($candidate, 'offer_sent_v1', [$company->tradeName, $vacancy->title, PortalNotice::day($offer->expires_at->setTimezone(config()->string('app.display_timezone')))]);
        }
    }
}
