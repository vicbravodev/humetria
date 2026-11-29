<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Jobs\SendOfferEmail;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\StageTransition;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * An approved offer goes to the candidate: by email, with their personal link, where they accept it or decline it. Sending
 * it is what brings the application to the offer stage of its vacancy (no person moves it there by hand), and the history
 * keeps it with its own event; a new version sent to an application already there moves nothing. Withdrawing or declining
 * the offer later does not move it back.
 */
final readonly class SendOffer
{
    public function __construct(private RecordAudit $audit) {}

    /** @throws ValidationException on `offer` when it is not approved, its day passed or the application left the process. */
    public function handle(Offer $offer, int $by): void
    {
        DB::transaction(function () use ($offer, $by): void {
            $locked = Offer::query()->lockForUpdate()->findOrFail($offer->id);
            $application = Application::query()->lockForUpdate()->findOrFail($locked->application_id);
            $now = CarbonImmutable::now();

            if ($locked->status !== OfferStatus::Approved) {
                throw ValidationException::withMessages(['offer' => $locked->status === OfferStatus::PendingApproval
                    ? 'Esta oferta espera aprobación antes de enviarse.'
                    : 'Esta oferta ya no se puede enviar.']);
            }

            if ($locked->expires_at === null || $locked->expires_at->lessThanOrEqualTo($now)) {
                throw ValidationException::withMessages(['offer' => 'Su día de vencimiento ya pasó: haz una versión nueva con otro día.']);
            }

            if ($application->disposition !== Disposition::Active) {
                throw ValidationException::withMessages(['offer' => 'La postulación ya no sigue en el proceso.']);
            }

            $locked->update(['status' => OfferStatus::Sent, 'sent_at' => $now]);
            $this->toOfferStage($application, $by, $now);
            $this->audit->handle('recruitment.offer_sent', $locked, ['application_id' => $application->id, 'version' => $locked->version]);
            SendOfferEmail::dispatch($locked->tenant_id, $locked->id);
        });

        $offer->refresh();
        Log::info('recruitment.offer_sent', ['offer_id' => $offer->id, 'application_id' => $offer->application_id, 'version' => $offer->version, 'by' => $by]);
    }

    private function toOfferStage(Application $application, int $by, CarbonImmutable $now): void
    {
        $to = PipelineStage::query()->where('vacancy_id', $application->vacancy_id)->where('type', StageType::Offer)->orderBy('position')->first(['id', 'type']);
        $from = PipelineStage::query()->find($application->pipeline_stage_id, ['id', 'type']);

        // A pipeline without an offer stage, or the application already there: the offer goes out without a move.
        if (! $to instanceof PipelineStage || ! $from instanceof PipelineStage || $from->type === StageType::Offer) {
            return;
        }

        $application->update(['pipeline_stage_id' => $to->id]);
        StageTransition::query()->create([
            'tenant_id' => $application->tenant_id, 'vacancy_id' => $application->vacancy_id, 'application_id' => $application->id,
            'event' => TransitionEvent::Offer, 'from_type' => $from->type, 'to_type' => $to->type, 'from_stage_id' => $from->id, 'to_stage_id' => $to->id,
            'source_id' => $application->source_id, 'actor_key' => "user:{$by}", 'occurred_at' => $now,
        ]);
    }
}
