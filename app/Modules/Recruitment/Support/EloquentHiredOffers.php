<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Contracts\HiredOffers;
use App\Modules\Recruitment\Data\HiredOfferData;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\Vacancy;

final readonly class EloquentHiredOffers implements HiredOffers
{
    public function forEmployee(string $employeeId): ?HiredOfferData
    {
        $application = HiredApplication::latestOf($employeeId);
        $offer = $application === null ? null : Offer::acceptedFor($application->id);
        $vacancy = $application === null ? null : Vacancy::query()->find($application->vacancy_id, ['id', 'title', 'work_center_id', 'schedule', 'description', 'work_mode']);

        if ($offer === null || $vacancy?->work_center_id === null) {
            return null;
        }

        return new HiredOfferData(
            $vacancy->title, $vacancy->work_center_id, $offer->salary_cents, $offer->salary_unit, $offer->start_on, $offer->contract_type, $offer->probation_days, $offer->conditions,
            $offer->management_or_specialist, $vacancy->schedule, $vacancy->description, $vacancy->work_mode?->value,
        );
    }
}
