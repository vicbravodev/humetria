<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\WorkMode;

/**
 * The JobPosting of a public vacancy for Google for Jobs: the properties Google requires (title, description, datePosted,
 * hiringOrganization, jobLocation) and the recommended ones the vacancy has (employmentType, baseSalary, identifier,
 * directApply; a remote one is TELECOMMUTE from Mexico). validThrough is left out: a vacancy has no closing date, and
 * closing it tells Google (JobIndex) and answers 410. Only the vacancy's page carries it: Google forbids it on a list.
 */
final class JobPostingSchema
{
    /** @return array<string, mixed> */
    public static function for(PublicVacancy $posting): array
    {
        $vacancy = $posting->vacancy;
        $remote = $vacancy->work_mode === WorkMode::Remote;

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'JobPosting',
            'title' => $vacancy->title,
            'description' => self::description($posting),
            'datePosted' => $vacancy->published_at?->setTimezone(config()->string('app.display_timezone'))->toDateString(),
            'url' => $posting->url,
            'hiringOrganization' => array_filter([
                '@type' => 'Organization',
                // No sameAs: it names the company's own site, and Tenancy keeps none; the board is ours.
                'name' => $posting->company->tradeName,
                'logo' => $posting->company->logo?->url,
            ]),
            'jobLocation' => $remote ? null : self::location($posting->place),
            'jobLocationType' => $remote ? 'TELECOMMUTE' : null,
            'applicantLocationRequirements' => $remote ? ['@type' => 'Country', 'name' => 'México'] : null,
            'employmentType' => $vacancy->employment_type?->value,
            'baseSalary' => self::salary($posting),
            'identifier' => ['@type' => 'PropertyValue', 'name' => $posting->company->tradeName, 'value' => $vacancy->id],
            'directApply' => true,
        ], fn (mixed $value): bool => $value !== null);
    }

    /** Google reads HTML here: each text is escaped and set in its paragraph or list. */
    private static function description(PublicVacancy $posting): string
    {
        $vacancy = $posting->vacancy;
        $html = $vacancy->description === null ? '' : self::paragraph($vacancy->description);

        foreach ([['Lo que hará día a día:', $vacancy->daily_tasks], ['Indispensable:', $posting->required], ['Deseable:', $posting->preferred], ['Prestaciones:', $vacancy->benefits]] as [$title, $items]) {
            if ($items !== []) {
                $html .= self::paragraph($title).'<ul>'.implode('', array_map(fn (string $item): string => '<li>'.e($item).'</li>', $items)).'</ul>';
            }
        }

        return $html.self::paragraph($posting->statement);
    }

    private static function paragraph(string $text): string
    {
        return '<p>'.e($text).'</p>';
    }

    /** @return array<string, mixed> */
    private static function location(?VacancyPlace $place): array
    {
        return [
            '@type' => 'Place',
            ...($place === null ? [] : ['name' => $place->name]),
            'address' => array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => $place?->publicAddress,
                'addressLocality' => $place?->municipality,
                'addressRegion' => $place?->state,
                'postalCode' => $place?->postalCode,
                'addressCountry' => 'MX',
            ], fn (?string $value): bool => $value !== null && $value !== ''),
        ];
    }

    /** @return array<string, mixed>|null */
    private static function salary(PublicVacancy $posting): ?array
    {
        $vacancy = $posting->vacancy;

        if ($vacancy->salary_min_cents === null || $vacancy->salary_max_cents === null || $vacancy->salary_unit === null) {
            return null;
        }

        return [
            '@type' => 'MonetaryAmount',
            'currency' => 'MXN',
            'value' => [
                '@type' => 'QuantitativeValue',
                'minValue' => $vacancy->salary_min_cents / 100,
                'maxValue' => $vacancy->salary_max_cents / 100,
                'unitText' => $vacancy->salary_unit,
            ],
        ];
    }
}
