<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Models\CareersPage;
use App\Modules\Tenancy\Data\CompanySummary;

/**
 * The tags of the head of the careers pages, in the shape the React `SeoHead` and the Blade fallback read (App\Http\PageSeo):
 * in the company's name, with its photo when it has one, so a link shared on WhatsApp shows the company and the job. The
 * vacancy's page carries its JobPosting; the list only names the company (Google forbids job markup on lists).
 *
 * @phpstan-type Seo array{title: string, description: string, canonical: string, image: array{url: string, width: int, height: int, alt: string}, locale: string, siteName: string, jsonLd: string}
 */
final class CareersSeo
{
    /** @return Seo */
    public static function board(CompanySummary $company, ?CareersPage $page, ?string $cover): array
    {
        $url = PublicVacancies::boardUrl($company);
        $description = $page->pitch ?? "Vacantes abiertas en {$company->tradeName}: salario, horario y requisitos de cada una. Postúlese en línea.";

        return self::seo("{$company->tradeName} · Empleos", $description, $url, $company, $cover, [
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => $company->tradeName,
            'url' => $url,
            ...($company->logo === null ? [] : ['logo' => $company->logo->url]),
        ]);
    }

    /** @return Seo */
    public static function vacancy(PublicVacancy $posting, ?string $cover): array
    {
        $place = $posting->placeName(withState: false);
        $description = $posting->company->tradeName.' busca '.$posting->vacancy->title.($place === null ? '' : " en {$place}").'.'
            .($posting->pay() === null ? '' : ' '.$posting->pay().'.').' Postúlese en línea.';

        return self::seo($posting->vacancy->title, $description, $posting->url, $posting->company, $cover, JobPostingSchema::for($posting));
    }

    /**
     * @param  array<string, mixed>  $jsonLd
     * @return Seo
     */
    private static function seo(string $title, string $description, string $url, CompanySummary $company, ?string $cover, array $jsonLd): array
    {
        return [
            'title' => $title,
            'description' => $description,
            'canonical' => $url,
            // ponytail: the size is the share card's, not the photo's (stored WebP no wider than 2000 px); keep the real one at upload if a crawler minds.
            'image' => ['url' => $cover ?? url('/og-v1.png'), 'width' => 1200, 'height' => 630, 'alt' => "Empleos en {$company->tradeName}"],
            'locale' => 'es_MX',
            'siteName' => $company->tradeName,
            // JSON_HEX_TAG turns `<` and `>` into escapes, so a text with `</script>` cannot close the block it is printed in.
            'jsonLd' => json_encode($jsonLd, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ];
    }
}
