<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Data;

/**
 * What makes the pages of a company its own (white label): its name, its initials where it has no logo, its logo (and the one for dark mode), the
 * css of its accent (null while it keeps Humetría's), the icon of its app (its favicon too; null keeps Humetría's) and the
 * name under that icon. Humetría stays only as the "hecho con humetría" seal.
 */
final readonly class CompanyBrand
{
    public function __construct(public string $name, public string $initials, public ?CompanyLogo $logo, public ?CompanyLogo $darkLogo, public ?string $css, public ?CompanyAppIcon $appIcon = null, public string $shortName = '') {}

    public static function of(CompanySummary $company): self
    {
        return new self($company->tradeName, $company->initials(), $company->logo, $company->darkLogo, $company->brandColor === null ? null : BrandPalette::from($company->brandColor)->css(), $company->appIcon, $company->shortName());
    }

    /**
     * The brand without its app (icon and short name), for the public pages that are not the person's: they keep Humetría's
     * favicon and get nothing they do not paint.
     *
     * @return array{name: string, initials: string, logo: ?CompanyLogo, darkLogo: ?CompanyLogo, css: ?string}
     */
    public function withoutApp(): array
    {
        return ['name' => $this->name, 'initials' => $this->initials, 'logo' => $this->logo, 'darkLogo' => $this->darkLogo, 'css' => $this->css];
    }
}
