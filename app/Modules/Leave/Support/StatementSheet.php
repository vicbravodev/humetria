<?php

declare(strict_types=1);

namespace App\Modules\Leave\Support;

use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeaveStatement;
use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Organization\Contracts\Seniority;
use App\Modules\Signatures\Contracts\SignatureRecords;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;

/**
 * What the annual statement of LFT art. 81 says (criterio C-10), read from the period it belongs to: seniority, days, when
 * to enjoy them and the premium as a percent. The same sheet is read by the person in their portal and printed by RH. Days
 * and dates only, never an amount.
 */
final readonly class StatementSheet
{
    public function __construct(private Companies $companies, private Newcomers $people, private Seniority $seniority, private SignatureRecords $records) {}

    /**
     * @return array{company: string, name: string, startedOn: string, years: int, days: int, enjoyFrom: string, enjoyBy: string, premiumPercent: int, issuedOn: string, acknowledgedOn: string|null}
     */
    public function for(LeaveStatement $statement): array
    {
        $period = LeaveEntitlement::query()->findOrFail($statement->leave_entitlement_id);
        $started = $this->seniority->startDatesFor([$statement->employee_id])[$statement->employee_id] ?? $period->anniversary_on;

        return [
            'company' => $this->companies->current()->tradeName,
            // Read as the person's own portal reads them: a profile still incomplete is named too.
            'name' => $this->people->find($statement->employee_id)->name ?? '',
            'startedOn' => self::day($started),
            'years' => $period->years_of_service,
            'days' => $period->statutory_days + $period->extra_days,
            'enjoyFrom' => self::day($period->anniversary_on),
            'enjoyBy' => self::day($period->enjoy_by),
            'premiumPercent' => $period->premium_percent,
            'issuedOn' => self::localDay($statement->issued_at),
            'acknowledgedOn' => $statement->acknowledged_at === null ? null : self::localDay($statement->acknowledged_at),
        ];
    }

    /**
     * The acta the person signed the statement with (spec «Firma por documento» §7): the line the sheet says instead of the one to
     * sign by hand, and its level and folio as RH reads them; null for a confirmation without a signature or none yet. Never
     * its text nor its stroke.
     *
     * @return array{id: string, line: string, label: string}|null
     */
    public function acta(LeaveStatement $statement): ?array
    {
        $on = $statement->acknowledged_at;

        if ($statement->signature_id === null || $on === null) {
            return null;
        }

        $acta = $this->records->summaries([$statement->signature_id])[$statement->signature_id] ?? null;

        return $acta === null ? null : [
            'id' => $acta->id,
            'line' => "Firmada por {$acta->signerName} el ".self::localDay($on)." · Acta {$acta->folio}",
            'label' => "{$acta->levelLabel} · folio {$acta->folio}",
        ];
    }

    /** "15 de marzo de 2026". */
    private static function day(CarbonImmutable $date): string
    {
        return $date->isoFormat('D [de] MMMM [de] YYYY');
    }

    /** An instant, at the day the company lives it. */
    private static function localDay(CarbonImmutable $moment): string
    {
        return self::day($moment->setTimezone(PeriodWindow::today()->getTimezone()));
    }
}
