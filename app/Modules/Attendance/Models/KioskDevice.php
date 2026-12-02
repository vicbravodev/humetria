<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\KioskDeviceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The QR screen of a work center: a fixed tablet whose token (shown once to RH, only its hash kept) authorizes it to show
 * the center's rotating code. Not a person's device: a person marks with their key (WorkerAccess), or, on a screen RH allowed
 * (`may_punch`), with their badge and PIN at it (criterio 4.2).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $work_center_id
 * @property string $name What RH calls it («Entrada principal»), to tell it apart in the list.
 * @property string $token_hash
 * @property CarbonImmutable|null $activated_at
 * @property CarbonImmutable|null $last_seen_at
 * @property CarbonImmutable|null $revoked_at
 * @property string|null $code_hash The HMAC of the six digits a tablet without a camera may type instead of opening the link.
 * @property CarbonImmutable|null $code_expires_at
 * @property int $code_tries The tries its company spent while the code waits, right or wrong.
 * @property bool $may_punch Whether RH lets it take marks with a badge and a PIN (criterio 4.2); off by default.
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'work_center_id', 'name', 'token_hash', 'activated_at', 'last_seen_at', 'revoked_at', 'code_hash', 'code_expires_at', 'code_tries', 'may_punch'])] // @pest-mutate-ignore: RemoveArrayItem
#[Table('attendance_kiosk_devices')]
#[UseFactory(KioskDeviceFactory::class)]
final class KioskDevice extends Model
{
    /** @use HasFactory<KioskDeviceFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** The code's HMAC: keyed with the app's key, so six digits cannot be tried against a copy of the table, and the company's. */
    public static function hashCode(string $tenantId, string $code): string
    {
        return hash_hmac('sha256', "{$tenantId}|{$code}", config()->string('app.key'));
    }

    /** The current company's activated screen whose cookie holds `$secret`, while RH has not revoked it. Never by its link. */
    public static function findActive(string $secret): ?self
    {
        return self::query()->where('token_hash', self::hashToken($secret))->whereNotNull('activated_at')->whereNull('revoked_at')->first();
    }

    /** How many screens of a center are in use: opened at least once and not revoked. */
    public static function inUseIn(string $workCenterId): int
    {
        return self::query()->where('work_center_id', $workCenterId)->whereNotNull('last_seen_at')->whereNull('revoked_at')->count();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['activated_at' => 'immutable_datetime', 'last_seen_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime', 'code_expires_at' => 'immutable_datetime', 'code_tries' => 'integer', 'may_punch' => 'boolean'];
    }
}
