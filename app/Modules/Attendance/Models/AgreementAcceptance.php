<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Concerns\MatchesManyIds;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Model;

/**
 * That a person accepted a version of the agreement, with the acta of their signature (or, before the actas, their key or their badge and PIN at the center's tablet), and when (criterio 5.1): half of the
 * evidence that the record was agreed (criterio 1.3). Append-only.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $agreement_id
 * @property string $employee_id
 * @property string|null $credential_id The key that signed it, or
 * @property string|null $badge_id the badge and PIN at the center's tablet (criterio 5.1, enmienda C), before the actas, or
 * @property string|null $signature_id the acta of the signature (spec «Firma por documento» §7): exactly one of the three.
 * @property CarbonImmutable $accepted_at
 */
#[Fillable(['tenant_id', 'agreement_id', 'employee_id', 'credential_id', 'badge_id', 'signature_id', 'accepted_at'])]
#[Table('attendance_agreement_acceptances')]
final class AgreementAcceptance extends Model
{
    use BelongsToCurrentTenant, HasVersion4Uuids, MatchesManyIds;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['accepted_at' => 'immutable_datetime'];
    }
}
