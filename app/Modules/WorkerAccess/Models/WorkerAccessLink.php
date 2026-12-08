<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Concerns\MatchesManyIds;
use App\Modules\WorkerAccess\Enums\LinkKind;
use Carbon\CarbonImmutable;
use Database\Factories\WorkerAccess\WorkerAccessLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * A one-time link a person enters with (spec «Identidad única de la persona trabajadora»): `issued` by RH or `requested` by
 * the person. Only the hash of its token is kept (derived from its id and APP_KEY), and it never reaches a page, a log or the
 * audit trail. It opens
 * once, before it expires and while nobody revoked it.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property string $token_hash
 * @property string|null $code_hash
 * @property LinkKind $kind
 * @property int|null $issued_by
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $used_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'employee_id', 'token_hash', 'kind', 'issued_by', 'expires_at', 'used_at', 'revoked_at'])]
#[Hidden(['token_hash', 'code_hash'])]
#[UseFactory(WorkerAccessLinkFactory::class)]
final class WorkerAccessLink extends Model
{
    /** @use HasFactory<WorkerAccessLinkFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids, MatchesManyIds;

    /** The letters of a code: Crockford's base 32, without I, L, O nor U, so none reads as another. */
    private const string CODE_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function hashCode(string $code): string
    {
        return hash('sha256', $code);
    }

    /**
     * The short code of the link with this id (8 characters, 40 bits), derived like its token so it is never kept in clear:
     * what a person types in the app when they cannot tap the link. Only RH's links carry one.
     */
    public static function codeFor(string $id): string
    {
        $bits = 0;
        foreach (str_split(substr(hash_hmac('sha256', "worker-access-code:{$id}", config()->string('app.key'), true), 0, 5)) as $byte) {
            $bits = ($bits << 8) | ord($byte);
        }

        $code = '';
        for ($shift = 35; $shift >= 0; $shift -= 5) {
            $code .= self::CODE_ALPHABET[($bits >> $shift) & 31];
        }

        return $code;
    }

    /**
     * A code as a person types it, as codeFor() writes it: capitals, without spaces nor dashes, O read as 0 and I or L as 1.
     * Null for what cannot be a code.
     */
    public static function normalizeCode(string $typed): ?string
    {
        $code = strtr(strtoupper(preg_replace('/[\s-]+/', '', $typed) ?? ''), ['O' => '0', 'I' => '1', 'L' => '1']);

        return preg_match('/^[0-9A-HJKMNP-TV-Z]{8}$/', $code) === 1 ? $code : null;
    }

    /**
     * The code of this link as a person reads it («K7Q4-MP2X»), or null for a link without one or whose code no longer derives
     * to the kept hash (APP_KEY rotated).
     */
    public function code(): ?string
    {
        $code = self::codeFor($this->id);

        if ($this->code_hash === null || ! hash_equals($this->code_hash, self::hashCode($code))) {
            return null;
        }

        return substr($code, 0, 4).'-'.substr($code, 4);
    }

    /** Whether a link of any company that may still open has this code: a new one never takes it. */
    public static function pendingCodeTaken(string $code): bool
    {
        return self::query()->withoutGlobalScope('tenant')->where('code_hash', self::hashCode($code))->whereNull('used_at')->whereNull('revoked_at')
            ->where('expires_at', '>', CarbonImmutable::now())->exists();
    }

    /** The link RH issued with this code (as normalizeCode() reads it), in whichever company, while it may still open. */
    public static function findPendingByCodeInAnyCompany(string $code): ?self
    {
        return self::query()->withoutGlobalScope('tenant')->where('code_hash', self::hashCode($code))->where('kind', LinkKind::Issued)
            ->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', CarbonImmutable::now())->first();
    }

    /**
     * The token of the link with this id, derived like a survey link's so the WhatsApp job can rebuild it when it runs (the queue
     * never carries it). Only its hash is kept.
     */
    public static function tokenFor(string $id): string
    {
        // ponytail: derived from APP_KEY, so rotating the key leaves the WhatsApp job and the fallback unable to rebuild the token of
        // a link already out (it still opens, by its hash: token() skips it); keep the old key until those links expire (48 h) if that matters.
        return hash_hmac('sha256', "worker-access-link:{$id}", config()->string('app.key'));
    }

    /**
     * The token of this link (see tokenFor()), or null when it no longer derives to the kept hash (APP_KEY rotated since it was
     * issued): a rebuilt token would not open it, so nothing goes out with it.
     */
    public function token(): ?string
    {
        $token = self::tokenFor($this->id);

        if (! hash_equals($this->token_hash, self::hashToken($token))) {
            Log::warning('worker_access.link_token_unrecoverable', ['link_id' => $this->id]);

            return null;
        }

        return $token;
    }

    /** The link of `$id` in the current company while it may still open. */
    public static function findPendingById(string $id): ?self
    {
        return self::query()->whereKey($id)->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', CarbonImmutable::now())->first();
    }

    /** The current company's link of `$token` while it may still open: not used, not revoked, within its time. */
    public static function findPending(string $token): ?self
    {
        return self::query()->where('token_hash', self::hashToken($token))->whereNull('used_at')->whereNull('revoked_at')
            ->where('expires_at', '>', CarbonImmutable::now())->first();
    }

    /** The link of `$token` in whichever company, while it may still open: the short address carries no company. */
    public static function findPendingInAnyCompany(string $token): ?self
    {
        return self::query()->withoutGlobalScope('tenant')->where('token_hash', self::hashToken($token))->whereNull('used_at')->whereNull('revoked_at')
            ->where('expires_at', '>', CarbonImmutable::now())->first();
    }

    /**
     * Spends the link: one conditional UPDATE, so of two requests with the same link at once only one finds it pending.
     */
    public function spend(): bool
    {
        $now = CarbonImmutable::now();

        return self::query()->whereKey($this->id)->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', $now)
            ->update(['used_at' => $now]) === 1;
    }

    /**
     * The links RH issued to these people that were neither used nor revoked, the newest of each person first; expired ones
     * too (RH sees that a link no longer opens). One query.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, self> by person
     */
    public static function issuedWaiting(array $employeeIds): array
    {
        $links = [];
        foreach (self::query()->among('employee_id', $employeeIds)->where('kind', LinkKind::Issued)->whereNull('used_at')->whereNull('revoked_at')
            ->orderByDesc('created_at')->get(['employee_id', 'created_at', 'expires_at']) as $link) {
            $links[$link->employee_id] ??= $link;
        }

        return $links;
    }

    /** Whether the link still opens: within its time (it was neither used nor revoked). */
    public function open(): bool
    {
        return $this->expires_at->greaterThan(CarbonImmutable::now());
    }

    /** Revokes the links of a person that may still open; of one kind only, when it is given. */
    public static function revokePending(string $employeeId, ?LinkKind $kind = null): void
    {
        self::query()->where('employee_id', $employeeId)->whereNull('used_at')->whereNull('revoked_at')
            ->when($kind !== null, fn ($query) => $query->where('kind', $kind))
            ->update(['revoked_at' => CarbonImmutable::now()]);
    }

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return ['kind' => LinkKind::class, 'issued_by' => 'integer', 'expires_at' => 'immutable_datetime', 'used_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }
}
