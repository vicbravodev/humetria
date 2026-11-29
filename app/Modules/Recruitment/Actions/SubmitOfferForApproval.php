<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\OfferApproval;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * A draft is done: it waits for someone with «Aprobar ofertas» only when it needs it (OfferApproval); otherwise it is
 * approved on its own, ready to send. Returns where it stands.
 */
final readonly class SubmitOfferForApproval
{
    public function __construct(private OfferApproval $approval, private RecordAudit $audit) {}

    /** @throws ValidationException on `offer` when it is no longer a draft. */
    public function handle(Offer $offer, int $by): OfferStatus
    {
        $status = DB::transaction(function () use ($offer): OfferStatus {
            $locked = Offer::query()->lockForUpdate()->findOrFail($offer->id);

            if ($locked->status !== OfferStatus::Draft) {
                throw ValidationException::withMessages(['offer' => 'Esta oferta ya no es un borrador.']);
            }

            $vacancy = Vacancy::query()->whereKey(Application::query()->whereKey($locked->application_id)->valueOrFail('vacancy_id'))->firstOrFail();
            $reason = $this->approval->reason($locked, $vacancy);
            $status = $reason === null ? OfferStatus::Approved : OfferStatus::PendingApproval;
            $locked->update(['status' => $status]);
            $this->audit->handle('recruitment.offer_submitted', $locked, ['application_id' => $locked->application_id, 'version' => $locked->version, 'status' => $status->value, 'reason' => $reason]);

            return $status;
        });

        $offer->refresh();
        Log::info('recruitment.offer_submitted', ['offer_id' => $offer->id, 'status' => $status->value, 'by' => $by]);

        return $status;
    }
}
