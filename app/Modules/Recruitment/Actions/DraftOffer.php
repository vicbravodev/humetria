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
 * RH writes the offer of an application still in the process: a draft, the next version of its offers (after one declined
 * or withdrawn, a new offer is a new version). One already in play is changed with a new version (ReviseOffer), and one
 * accepted is final.
 */
final readonly class DraftOffer
{
    public function __construct(private RecordAudit $audit) {}

    /** @throws ValidationException on `probation_days` or `expires_on` for its terms, and on `offer` when it cannot have a new one. */
    public function handle(Application $application, OfferTerms $terms, int $by): Offer
    {
        $terms->check();

        $offer = DB::transaction(function () use ($application, $terms): Offer {
            $locked = Application::query()->lockForUpdate()->findOrFail($application->id, ['id', 'tenant_id', 'disposition']);
            $offers = Offer::query()->where('application_id', $locked->id)->get(['status', 'version']);

            if ($locked->disposition !== Disposition::Active) {
                throw ValidationException::withMessages(['offer' => 'Solo se hace una oferta a una postulación que sigue en el proceso.']);
            }

            if ($offers->contains(fn (Offer $offer): bool => $offer->status === OfferStatus::Accepted || in_array($offer->status, Offer::IN_PLAY, true))) {
                throw ValidationException::withMessages(['offer' => 'Esta postulación ya tiene una oferta: haz una versión nueva de esa.']);
            }

            $offer = Offer::query()->create([
                'tenant_id' => $locked->tenant_id, 'application_id' => $locked->id, 'version' => ($offers->sortByDesc('version')->first()->version ?? 0) + 1, 'status' => OfferStatus::Draft, ...$terms->columns(),
            ]);
            $this->audit->handle('recruitment.offer_drafted', $offer, ['application_id' => $locked->id, 'version' => $offer->version]);

            return $offer;
        });

        Log::info('recruitment.offer_drafted', ['offer_id' => $offer->id, 'application_id' => $application->id, 'version' => $offer->version, 'by' => $by]);

        return $offer;
    }
}
