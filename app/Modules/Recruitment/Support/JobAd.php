<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Contracts\Companies;

/**
 * «Copiar anuncio»: the ad of a vacancy as plain text, ready to paste in OCC, Computrabajo or Indeed. Those boards take
 * text, so no HTML of any field gets through; it ends with the statement (R6) and the link to apply on the careers page.
 */
final readonly class JobAd
{
    public function __construct(private PublicVacancies $vacancies, private Companies $companies) {}

    public function text(Vacancy $vacancy): string
    {
        $posting = $this->vacancies->posting($vacancy, $this->companies->current());
        $facts = array_filter([
            'Salario' => $posting->pay(),
            'Lugar' => $posting->placeName(),
            'Horario' => $vacancy->schedule,
            'Modalidad' => $posting->mode(),
            'Contrato' => $posting->contract(),
        ]);
        $lines = [
            "{$vacancy->title} · {$posting->company->tradeName}",
            '',
            ...($vacancy->description === null ? [] : [self::plain($vacancy->description), '']),
            ...array_map(fn (string $label, string $value): string => "{$label}: ".self::plain($value), array_keys($facts), $facts),
        ];

        foreach (['Lo que hará día a día' => $vacancy->daily_tasks, 'Indispensable' => $posting->required, 'Deseable' => $posting->preferred, 'Prestaciones' => $vacancy->benefits] as $title => $items) {
            if ($items !== []) {
                $lines = [...$lines, '', "{$title}:", ...array_map(fn (string $item): string => '- '.self::plain($item), $items)];
            }
        }

        return implode("\n", [...$lines, '', self::plain($posting->statement), '', "Postúlese en: {$posting->url}"]);
    }

    /** What a person wrote, with its entities read and then without tags (a script's code goes with its tags). */
    private static function plain(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(strip_tags(preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $text) ?? $text));
    }
}
