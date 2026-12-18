<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Concerns\MatchesManyIds;
use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Support\WeekPeriod;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\WeeklyConfirmationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * A person's answer about one week of their record (criterio 5.2): pending, confirmed or disputed with the reason, with the
 * moment and the device that signed it. A dispute RH resolved goes back to pending with RH's note, who and when, keeping
 * what was disputed, until the person answers again. Its current state only; every answer is also kept, insert-only, in WeekAnswer (criterio 5.4). No hours are kept: they
 * are counted again from the marks every time.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property CarbonImmutable $week_start
 * @property WeekStatus $status
 * @property CarbonImmutable|null $confirmed_at
 * @property CarbonImmutable|null $disputed_at
 * @property string|null $reason
 * @property string|null $credential_id
 * @property string|null $badge_id The badge and PIN that answered at the center's tablet instead of a key (criterio 5.2, enmienda C).
 * @property string|null $signature_id The acta of the last answer signed with the key (spec «Firma por documento» §8); the earlier ones stay in `signatures`.
 * @property string|null $digest
 * @property string|null $resolution_note
 * @property int|null $resolved_by
 * @property CarbonImmutable|null $resolved_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'employee_id', 'week_start', 'status', 'confirmed_at', 'disputed_at', 'reason', 'credential_id', 'badge_id', 'signature_id', 'digest', 'resolution_note', 'resolved_by', 'resolved_at'])]
#[UseFactory(WeeklyConfirmationFactory::class)]
final class WeeklyConfirmation extends Model
{
    /** @use HasFactory<WeeklyConfirmationFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids, MatchesManyIds;

    protected $table = 'attendance_weekly_confirmations';

    protected $attributes = ['status' => 'pending'];

    /** What an answer of the person clears: the resolution of a dispute is about the answer before it. */
    public const array NO_RESOLUTION = ['resolution_note' => null, 'resolved_by' => null, 'resolved_at' => null];

    /** What a week back to pending no longer carries: who signed the answer, a key, a badge or an acta. */
    public const array NO_SIGNER = ['credential_id' => null, 'badge_id' => null, 'signature_id' => null];

    /** The row of a person's week, created pending when there is none, locked until the transaction ends. */
    public static function lockedFor(string $tenantId, string $employeeId, WeekPeriod $week): self
    {
        $keys = ['employee_id' => $employeeId, 'week_start' => $week->start()->toDateString()];
        self::query()->createOrFirst($keys, ['tenant_id' => $tenantId]);

        return self::query()->where($keys)->lockForUpdate()->firstOrFail();
    }

    /**
     * Who signs an answer, a key or a badge at the center's tablet, or the acta of a signature (spec «Firma por documento» §8):
     * its columns, and its id as the log and the audit trail name it.
     *
     * @return array{columns: array{credential_id: string|null, badge_id: string|null, signature_id: string|null}, ids: array<string, string>}
     *
     * @throws InvalidArgumentException unless exactly one is given
     */
    public static function signer(?string $credentialId, ?string $badgeId, ?string $signatureId = null): array
    {
        $ids = array_filter(['key_id' => $credentialId, 'badge_id' => $badgeId, 'signature_id' => $signatureId], fn (?string $id): bool => $id !== null);

        if (count($ids) !== 1) {
            throw new InvalidArgumentException('An answer is signed by a key, a badge or an acta: exactly one.');
        }

        return ['columns' => ['credential_id' => $credentialId, 'badge_id' => $badgeId, 'signature_id' => $signatureId], 'ids' => $ids];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['week_start' => 'immutable_date', 'status' => WeekStatus::class, 'confirmed_at' => 'immutable_datetime', 'disputed_at' => 'immutable_datetime', 'resolved_at' => 'immutable_datetime'];
    }
}
