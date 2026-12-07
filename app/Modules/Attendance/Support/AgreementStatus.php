<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Models\AgreementAcceptance;
use App\Modules\Attendance\Models\AttendanceAgreement;
use App\Modules\Signatures\Contracts\SignatureRecords;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Whether a person accepted their company's current agreement (criterio 5.1): an older version does not count. */
final readonly class AgreementStatus
{
    /** How an acta signed at the center's tablet reads (Signatures' level of a badge and its PIN). */
    public const string AT_TABLET = 'Firmado en la tableta';

    public function __construct(private CurrentAgreement $agreement, private SignatureRecords $actas) {}

    public function accepted(string $employeeId): bool
    {
        return AgreementAcceptance::query()
            ->where('employee_id', $employeeId)
            ->where('agreement_id', $this->agreement->get()->id)
            ->exists();
    }

    /**
     * Of these people, who accepted the current agreement, in one query whatever their number.
     *
     * @param  list<string>  $employeeIds
     * @return list<string>
     */
    public function acceptedAmong(array $employeeIds): array
    {
        return array_values(array_filter(AgreementAcceptance::query()->among('employee_id', $employeeIds)
            ->where('agreement_id', $this->agreement->get()->id)->distinct()->pluck('employee_id')->all(), is_string(...)));
    }

    /** The version of the current agreement the person accepted: null when they accepted only an older one, or none. */
    public function acceptedVersion(string $employeeId): ?int
    {
        return $this->acceptance($employeeId)['version'] ?? null;
    }

    /**
     * The version of the current agreement the person accepted, whether they signed it with a badge and a PIN at the center's
     * tablet before the actas (criterio 6.1), and the acta of their signature; null when they accepted only an older one, or none.
     *
     * @return array{version: int, withBadge: bool, signatureId: string|null}|null
     */
    public function acceptance(string $employeeId): ?array
    {
        $current = $this->agreement->get();
        $acceptance = AgreementAcceptance::query()->where('employee_id', $employeeId)->where('agreement_id', $current->id)->first(['badge_id', 'signature_id']);

        return $acceptance === null ? null : ['version' => $current->version, 'withBadge' => $acceptance->badge_id !== null, 'signatureId' => $acceptance->signature_id];
    }

    /**
     * Of these people, who signed their acceptance of the agreement with a badge and a PIN at the center's tablet (criterio
     * 6.1), by employee id: the latest version written, as acceptance() reads the current one. Before the actas the badge is in
     * the acceptance; since, the acta's level says it. One query whatever their number, and one more only when an acta is among
     * them. Never the badge.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, true>
     */
    public function acceptedWithBadge(array $employeeIds): array
    {
        $rows = AgreementAcceptance::query()->among('employee_id', $employeeIds)->where(fn (Builder $query) => $query->whereNotNull('badge_id')->orWhereNotNull('signature_id'))
            ->where('agreement_id', AttendanceAgreement::query()->select('id')->orderByDesc('version')->limit(1))
            ->get(['employee_id', 'badge_id', 'signature_id']);
        $actas = array_values(array_filter($rows->pluck('signature_id')->all(), is_string(...)));
        $levels = $actas === [] ? [] : $this->actas->summaries($actas);
        $withBadge = $rows->filter(fn (AgreementAcceptance $row): bool => $row->badge_id !== null || ($levels[$row->signature_id ?? '']->levelLabel ?? null) === self::AT_TABLET);

        return array_fill_keys(array_values($withBadge->map(fn (AgreementAcceptance $row): string => $row->employee_id)->all()), true);
    }

    /**
     * Whether the person had accepted the agreement in force at `$at` (the ticket's issue of a mark made without a connection):
     * the version in force then is the highest one written by that moment, and an acceptance of it or of a later one counts. A
     * version published while the phone was without a connection does not reject an earlier mark. With no version yet at `$at`,
     * any acceptance counts.
     */
    public function acceptedAt(string $employeeId, CarbonImmutable $at): bool
    {
        $inForce = AttendanceAgreement::query()->where('created_at', '<=', $at)->max('version');

        return AgreementAcceptance::query()
            ->where('employee_id', $employeeId)
            ->when($inForce !== null, fn (Builder $query) => $query->whereIn('agreement_id', AttendanceAgreement::query()->select('id')->where('version', '>=', $inForce)))
            ->exists();
    }
}
