<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\Vacancy;

/**
 * The offer section of a candidate's page (board candidato): the latest version of the offer of the application in focus,
 * and, while it is in the process with no offer in play nor accepted, what «Hacer oferta» starts from (the contract, the
 * probation and the unit of its vacancy).
 */
final readonly class ProfileOffer
{
    /**
     * @return array{offer: array{version: int, status: string, salaryCents: int, salaryUnit: string, startOn: string}|null, offerId: string|null, offerDraft: array<string, mixed>|null}
     */
    public function of(?Application $focus): array
    {
        if ($focus === null) {
            return ['offer' => null, 'offerId' => null, 'offerDraft' => null];
        }

        $offers = Offer::query()->where('application_id', $focus->id)->orderByDesc('version')->get(['id', 'version', 'status', 'salary_cents', 'salary_unit', 'start_on']);
        $latest = $offers->first();
        $open = $focus->disposition === Disposition::Active
            && ! $offers->contains(fn (Offer $offer): bool => $offer->status === OfferStatus::Accepted || in_array($offer->status, Offer::IN_PLAY, true));
        $vacancy = $open ? Vacancy::query()->find($focus->vacancy_id, ['id', 'salary_unit', 'contract_type', 'probation_days']) : null;

        return [
            'offer' => $latest === null ? null : [
                'version' => $latest->version, 'status' => $latest->status->value, 'salaryCents' => $latest->salary_cents,
                'salaryUnit' => $latest->salary_unit, 'startOn' => $latest->start_on->toDateString(),
            ],
            'offerId' => $latest?->id,
            'offerDraft' => ! $open ? null : [
                'salary' => 0, 'salaryUnit' => $vacancy->salary_unit ?? 'MONTH', 'startOn' => '', 'contractType' => $vacancy->contract_type ?? 'indefinite',
                'probationDays' => $vacancy->probation_days ?? 0, 'managementOrSpecialist' => false, 'conditions' => '', 'expiresOn' => '',
            ],
        ];
    }
}
