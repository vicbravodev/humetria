<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Models\Offer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** Someone with «Aprobar ofertas» approves an offer that waited for it; it is then ready to send. Who approved stays on it. */
final readonly class ApproveOffer
{
    public function __construct(private RecordAudit $audit) {}

    /** @throws ValidationException on `offer` when it no longer waits for approval. */
    public function handle(Offer $offer, int $by): void
    {
        DB::transaction(function () use ($offer, $by): void {
            $locked = Offer::query()->lockForUpdate()->findOrFail($offer->id);

            if ($locked->status !== OfferStatus::PendingApproval) {
                throw ValidationException::withMessages(['offer' => 'Esta oferta ya no espera aprobación.']);
            }

            $locked->update(['status' => OfferStatus::Approved, 'approved_by_user_id' => $by]);
            $this->audit->handle('recruitment.offer_approved', $locked, ['application_id' => $locked->application_id, 'version' => $locked->version]);
        });

        $offer->refresh();
        Log::info('recruitment.offer_approved', ['offer_id' => $offer->id, 'by' => $by]);
    }
}
