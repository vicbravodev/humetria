<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Models\Offer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * «Retirar oferta»: an offer in play stops being one; the candidate's link no longer shows it. The application stays in its
 * stage: RH decides what follows.
 */
final readonly class WithdrawOffer
{
    public function __construct(private RecordAudit $audit) {}

    /** @throws ValidationException on `offer` when the candidate answered it or it was already replaced or withdrawn. */
    public function handle(Offer $offer, int $by): void
    {
        DB::transaction(function () use ($offer): void {
            $locked = Offer::query()->lockForUpdate()->findOrFail($offer->id);

            if (! in_array($locked->status, Offer::IN_PLAY, true)) {
                throw ValidationException::withMessages(['offer' => 'Esta oferta ya no se puede retirar: la persona la respondió o ya no está vigente.']);
            }

            $locked->update(['status' => OfferStatus::Withdrawn]);
            $this->audit->handle('recruitment.offer_withdrawn', $locked, ['application_id' => $locked->application_id, 'version' => $locked->version]);
        });

        $offer->refresh();
        Log::info('recruitment.offer_withdrawn', ['offer_id' => $offer->id, 'by' => $by]);
    }
}
