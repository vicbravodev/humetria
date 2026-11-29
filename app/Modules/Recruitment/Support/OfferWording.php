<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Models\Offer;
use Carbon\CarbonImmutable;

/** How an offer reads, the same in the panel, the candidate's link and the email: «$21,000 al mes», the contract, the days. */
final readonly class OfferWording
{
    private const array MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic']; // @pest-mutate-ignore: RemoveArrayItem

    /** «30 nov»: a moment on its day in the company's clock, or a calendar date as it is. */
    public static function short(CarbonImmutable $at, bool $isDate = false): string
    {
        $day = $isDate ? $at : $at->setTimezone(config()->string('app.display_timezone'));

        return $day->day.' '.self::MONTHS[$day->month - 1];
    }

    /** «$21,000 al mes». */
    public static function pay(Offer $offer): string
    {
        return trim(PublicVacancy::money($offer->salary_cents).' '.(PublicVacancy::UNITS[$offer->salary_unit] ?? ''));
    }

    /** «Por tiempo indeterminado, con 30 días de prueba». */
    public static function contract(Offer $offer): string
    {
        $type = PublicVacancy::CONTRACTS[$offer->contract_type] ?? $offer->contract_type;

        return match ($offer->probation_days) {
            0 => $type,
            1 => "{$type}, con 1 día de prueba",
            default => "{$type}, con {$offer->probation_days} días de prueba",
        };
    }

    /** «1 de diciembre de 2026»: a calendar date as it is. */
    public static function date(CarbonImmutable $date): string
    {
        return $date->translatedFormat('j \\d\\e F \\d\\e Y');
    }

    /** «30 de noviembre de 2026 a las 23:59», in the company's clock. */
    public static function moment(CarbonImmutable $at): string
    {
        $local = $at->setTimezone(config()->string('app.display_timezone'));

        return self::date($local).' a las '.$local->format('H:i');
    }

    /**
     * The terms as the candidate reads them, one line each.
     *
     * @return list<array{label: string, value: string}>
     */
    public static function terms(Offer $offer, ?string $schedule): array
    {
        return array_values(array_filter([
            ['label' => 'Salario', 'value' => self::pay($offer)],
            ['label' => 'Fecha de inicio', 'value' => self::date($offer->start_on)],
            ['label' => 'Contrato', 'value' => self::contract($offer)],
            $schedule === null || trim($schedule) === '' ? null : ['label' => 'Jornada', 'value' => $schedule],
            $offer->conditions === null || trim($offer->conditions) === '' ? null : ['label' => 'Condiciones', 'value' => $offer->conditions],
        ]));
    }
}
