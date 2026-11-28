<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Support\OfferTerms;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * «Hacer una versión nueva»: the offer in play is replaced (superseded) by a draft of the next version with the new terms;
 * the candidate's link no longer lets them accept the old one. Locked with the candidate's answer: an offer answered by then
 * is not revised.
 */
final readonly class ReviseOffer
{
    public function __construct(private RecordAudit $audit) {}

    /** @throws ValidationException on `probation_days` or `expires_on` for its terms, and on `offer` when it is no longer in play. */
    public function handle(Offer $offer, OfferTerms $terms, int $by): Offer
    {
        $terms->check();

        $next = DB::transaction(function () use ($offer, $terms): Offer {
            $locked = Offer::query()->lockForUpdate()->findOrFail($offer->id);
            $active = Application::query()->whereKey($locked->application_id)->lockForUpdate()->value('disposition') === Disposition::Active;

            if (! $active || ! in_array($locked->status, Offer::IN_PLAY, true)) {
                throw ValidationException::withMessages(['offer' => 'Esta oferta ya no se puede cambiar: la persona la respondió, se retiró o su postulación ya no sigue.']);
            }

            $locked->update(['status' => OfferStatus::Superseded]);
            $next = Offer::query()->create([
                'tenant_id' => $locked->tenant_id, 'application_id' => $locked->application_id,
                'version' => Offer::query()->where('application_id', $locked->application_id)->orderByDesc('version')->firstOrFail(['version'])->version + 1,
                'status' => OfferStatus::Draft, ...$terms->columns(),
            ]);
            $this->audit->handle('recruitment.offer_revised', $next, ['application_id' => $locked->application_id, 'version' => $next->version]);

            return $next;
        });

        Log::info('recruitment.offer_revised', ['offer_id' => $next->id, 'application_id' => $next->application_id, 'version' => $next->version, 'by' => $by]);

        return $next;
    }
}
