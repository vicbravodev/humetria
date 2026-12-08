<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\Tenancy\Data\BrandPalette;
use App\Modules\Tenancy\Data\CompanyLogo;
use App\Modules\Tenancy\Data\CompanySummary;

/** The `company` object of the app's API: what the app needs to look like the company. Null where it set nothing. */
final class AppCompany
{
    /** @return array<string, mixed> */
    public static function of(CompanySummary $company): array
    {
        return [
            'slug' => $company->slug,
            'name' => $company->tradeName,
            'initials' => $company->initials(),
            'logo' => self::logo($company->logo),
            'logoDark' => self::logo($company->darkLogo),
            'colors' => $company->brandColor === null ? null : self::colors(BrandPalette::from($company->brandColor)),
        ];
    }

    /** @return array{url: string, width: int, height: int}|null */
    private static function logo(?CompanyLogo $logo): ?array
    {
        return $logo === null ? null : ['url' => $logo->url, 'width' => $logo->width, 'height' => $logo->height];
    }

    /** @return array{light: array{primary: string, onPrimary: string, soft: string}, dark: array{primary: string, onPrimary: string, soft: string}, band: array{color: string, onColor: string}} */
    private static function colors(BrandPalette $palette): array
    {
        return [
            'light' => ['primary' => $palette->light, 'onPrimary' => $palette->lightForeground, 'soft' => $palette->lightSoft],
            'dark' => ['primary' => $palette->dark, 'onPrimary' => $palette->darkForeground, 'soft' => $palette->darkSoft],
            'band' => ['color' => $palette->band, 'onColor' => $palette->onBand],
        ];
    }
}
