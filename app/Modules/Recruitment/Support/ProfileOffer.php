<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\NewHireData;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Contracts\CompanyLimits;
use App\Modules\Tenancy\Contracts\WorkCenters;

/**
 * The offer section of a candidate's page (board candidato): the latest version of the offer of the application in focus,
 * and, while it is in the process with no offer in play nor accepted, what «Hacer oferta» starts from (the contract, the
 * probation and the unit of its vacancy); and, once the candidate accepted it, what «Contratar» says before it hires them
 * (estado-plan-sin-lugares): the position, the center, the first day, the pay, and how many seats the plan has left; or,
 * for someone who works here today, that it is a move, which takes no seat.
 */
final readonly class ProfileOffer
{
    public function __construct(private WorkCenters $workCenters, private CompanyLimits $limits, private Roster $roster) {}

    /**
     * @return array{offer: array{version: int, status: string, salaryCents: int, salaryUnit: string, startOn: string}|null, offerId: string|null, offerDraft: array<string, mixed>|null, hire: array<string, mixed>|null}
     */
    public function of(?Application $focus): array
    {
        if ($focus === null) {
            return ['offer' => null, 'offerId' => null, 'offerDraft' => null, 'hire' => null];
        }

        $offers = Offer::query()->where('application_id', $focus->id)->orderByDesc('version')->get(['id', 'version', 'status', 'salary_cents', 'salary_unit', 'start_on']);
        $latest = $offers->first();
        $open = $focus->disposition === Disposition::Active
            && ! $offers->contains(fn (Offer $offer): bool => $offer->status === OfferStatus::Accepted || in_array($offer->status, Offer::IN_PLAY, true));
        $vacancy = $open ? Vacancy::query()->find($focus->vacancy_id, ['id', 'salary_min_cents', 'salary_max_cents', 'salary_unit', 'contract_type', 'probation_days']) : null;

        return [
            'offer' => $latest === null ? null : [
                'version' => $latest->version, 'status' => $latest->status->value, 'salaryCents' => $latest->salary_cents,
                'salaryUnit' => $latest->salary_unit, 'startOn' => $latest->start_on->toDateString(),
            ],
            'offerId' => $latest?->id,
            'offerDraft' => ! $open ? null : [
                // From the floor of the vacancy's range, which it says under the salary before RH leaves it.
                'salary' => ($vacancy->salary_min_cents ?? 0) / 100, 'range' => self::range($vacancy), 'salaryUnit' => $vacancy->salary_unit ?? 'MONTH', 'startOn' => '', 'contractType' => $vacancy->contract_type ?? 'indefinite',
                'probationDays' => $vacancy->probation_days ?? 0, 'managementOrSpecialist' => false, 'conditions' => '', 'expiresOn' => '',
            ],
            'hire' => $this->hire($focus, $focus->disposition === Disposition::Active ? $offers->firstWhere('status', OfferStatus::Accepted) : null),
        ];
    }

    /** «Rango de la vacante: $380 a $420 al día»; null when the vacancy has none. */
    private static function range(?Vacancy $vacancy): ?string
    {
        $min = $vacancy?->salary_min_cents;
        $max = $vacancy?->salary_max_cents;

        if ($min === null || $max === null) {
            return null;
        }

        $amount = $min === $max ? PublicVacancy::money($min) : PublicVacancy::money($min).' a '.PublicVacancy::money($max);

        return trim("Rango de la vacante: {$amount} ".(PublicVacancy::UNITS[$vacancy->salary_unit ?? ''] ?? ''));
    }

    /** @return array{startOn: string, internal: bool, area: string|null, genders: list<array{value: string, label: string}>, facts: list<array{label: string, value: string}>, limit: array{used: int, amount: int, remaining: int, over: bool}|null}|null */
    private function hire(Application $focus, ?Offer $accepted): ?array
    {
        if ($accepted === null) {
            return null;
        }

        $vacancy = Vacancy::query()->findOrFail($focus->vacancy_id, ['id', 'title', 'work_center_id', 'area']);
        $center = $vacancy->work_center_id === null ? null : $this->workCenters->findActive($vacancy->work_center_id);
        // The same test HireApplicant makes: tied to someone who works here today, it is a move.
        $employeeId = $focus->employee_id ?? Candidate::query()->whereKey($focus->candidate_id)->value('employee_id');
        $internal = is_string($employeeId) && $this->roster->find($employeeId)?->active === true;

        return [
            'startOn' => $accepted->start_on->toDateString(),
            'internal' => $internal,
            // What «Contratar» asks of a hire (C1): the area, prefilled from the vacancy, and the sex RH records.
            'area' => $vacancy->area,
            'genders' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys(NewHireData::genders()), NewHireData::genders()),
            'facts' => [
                ['label' => 'Puesto', 'value' => $vacancy->title],
                ['label' => 'Centro', 'value' => $center->name ?? 'Sin centro'],
                ['label' => 'Ingresa', 'value' => OfferWording::date($accepted->start_on)],
                ['label' => 'Salario', 'value' => OfferWording::pay($accepted)],
            ],
            'limit' => $internal ? null : $this->limits->limit($focus->tenant_id, CompanyLimits::SEATS)?->toArray(),
        ];
    }
}
