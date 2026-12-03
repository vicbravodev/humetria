<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AuditEntry;
use App\Models\User;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\CompanyBranding;
use App\Modules\Tenancy\Data\CompanyBrand;
use Carbon\CarbonImmutable;

/**
 * What every printed document of a company carries (the `x-print.document` sheet): its brand, a folio taken from the audit
 * entry of the printing (no table of its own), the line at the head of each sheet and who put it together, and when.
 */
final readonly class PrintedDocument
{
    public function __construct(private CompanyBranding $branding, private Companies $companies) {}

    /**
     * @param  string  $prefix  the module's: QUE, DIF…
     * @param  string  $subject  what the document is about, after the company: a center, a case's reference
     * @return array{brand: CompanyBrand|null, company: string, subject: string, folio: string, running: string, generatedAt: string, generatedBy: string|null}
     */
    public function sheet(string $prefix, AuditEntry $entry, string $subject, ?User $user): array
    {
        $now = CarbonImmutable::now(config()->string('app.display_timezone'));
        $company = $this->companies->current()->tradeName;
        $folio = self::folio($prefix, $entry->id, $now);

        return [
            'brand' => $this->branding->current(),
            'company' => $company,
            'subject' => $subject,
            'folio' => $folio,
            'running' => self::cssText($company.' · '.$subject.' · '.$folio),
            'generatedAt' => $now->format('d/m/Y H:i'),
            'generatedBy' => $user?->name,
        ];
    }

    public static function folio(string $prefix, string $entryId, CarbonImmutable $now): string
    {
        return $prefix.'-'.$now->year.'-'.strtoupper(substr(str_replace('-', '', $entryId), -8));
    }

    /** A calendar day (Y-m-d) as the design system writes it on paper: "3 nov 2026". */
    public static function day(string $date): string
    {
        return str_replace('.', '', CarbonImmutable::parse($date)->isoFormat('D MMM YYYY'));
    }

    /** A text printed from a CSS string inside a style block: nothing in it ends either one. */
    public static function cssText(string $text): string
    {
        return str_replace(['\\', '"', '<', '>', "\n", "\r"], ['', '”', '‹', '›', ' ', ' '], $text);
    }
}
