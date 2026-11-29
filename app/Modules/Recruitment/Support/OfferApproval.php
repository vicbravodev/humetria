<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\Vacancy;

/**
 * Whether an offer needs someone with «Aprobar ofertas» before it goes out, and why (design §6.3): the company asks it of
 * every offer, or the pay is outside the range of its vacancy. A vacancy without its whole range, or with it in another unit,
 * cannot tell, so it asks too.
 */
final readonly class OfferApproval
{
    /** Why the offer needs approval, as the panel says it; null when it goes out without it. */
    public function reason(Offer $offer, Vacancy $vacancy): ?string
    {
        $min = $vacancy->salary_min_cents;
        $max = $vacancy->salary_max_cents;
        $unit = PublicVacancy::UNITS[$offer->salary_unit] ?? '';
        $pay = PublicVacancy::money($offer->salary_cents).' '.$unit;

        return match (true) { // @pest-mutate-ignore: TrueToFalse
            $min === null || $max === null || $vacancy->salary_unit === null => "La vacante no tiene rango para comparar {$pay}.",
            $vacancy->salary_unit !== $offer->salary_unit => "{$pay} está en otra unidad que el rango de la vacante (".PublicVacancy::money($min).' a '.PublicVacancy::money($max).' '.(PublicVacancy::UNITS[$vacancy->salary_unit] ?? '').').',
            $offer->salary_cents > $max => "{$pay} sale del rango de la vacante (".PublicVacancy::money($min).' a '.PublicVacancy::money($max).'), un '.self::percent($offer->salary_cents - $max, $max).' arriba del tope.',
            $offer->salary_cents < $min => "{$pay} sale del rango de la vacante (".PublicVacancy::money($min).' a '.PublicVacancy::money($max).'), un '.self::percent($min - $offer->salary_cents, $min).' abajo del mínimo.',
            RecruitmentSetting::query()->value('offers_always_need_approval') === true => 'La empresa pide aprobar toda oferta.',
            default => null,
        };
    }

    /** «6.8 %». */
    private static function percent(int $part, int $of): string
    {
        return number_format($part * 100 / $of, 1).' %';
    }
}
