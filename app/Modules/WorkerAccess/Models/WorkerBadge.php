<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\WorkerAccess\WorkerBadgeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The badge a person marks with at the center's tablet (criterio 5.5): a random code printed on it, read by the camera or typed,
 * and a PIN of six digits the person chooses there. Only the code's SHA-256 and the PIN's bcrypt are kept, and neither reaches a
 * page, a log or the audit trail. RH reissues it (the one before stops: `reissued`) or revokes it (`revoked_by_hr`); a person who
 * leaves loses it (`left_company`).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property string $code_hash
 * @property string|null $pin_hash
 * @property CarbonImmutable|null $pin_set_at
 * @property int $failed_attempts The wrong PINs in a row, counted before comparing.
 * @property CarbonImmutable|null $locked_until
 * @property CarbonImmutable|null $revoked_at
 * @property string|null $revoked_reason
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'employee_id', 'code_hash', 'pin_hash', 'pin_set_at', 'failed_attempts', 'locked_until', 'revoked_at', 'revoked_reason'])]
#[Hidden(['code_hash', 'pin_hash'])]
#[UseFactory(WorkerBadgeFactory::class)]
final class WorkerBadge extends Model
{
    /** @use HasFactory<WorkerBadgeFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /** Crockford's base 32: no I, L, O nor U, so a code read aloud or typed is not mistaken. */
    private const string ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    private const int LENGTH = 12;

    /** A new code: 12 characters of Crockford's base 32, 60 random bits. */
    public static function newCode(): string
    {
        $code = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, 31)];
        }

        return $code;
    }

    /**
     * The hash a code is kept and found by, however it was typed: in lowercase, with spaces or dashes, and O, I or L for the
     * digits they look like. Its 60 random bits make a plain SHA-256 enough, and it survives a change of the app's key.
     */
    public static function hashCode(string $typed): string
    {
        $code = strtr(strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $typed)), ['O' => '0', 'I' => '1', 'L' => '1']);

        return hash('sha256', $code);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['pin_set_at' => 'immutable_datetime', 'failed_attempts' => 'integer', 'locked_until' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }
}
