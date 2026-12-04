<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\WorkerAccess\Contracts\WorkerBadges;
use App\Modules\WorkerAccess\Data\BadgeSigned;
use App\Modules\WorkerAccess\Data\BadgeSummary;
use App\Modules\WorkerAccess\Data\IssuedBadge;
use App\Modules\WorkerAccess\Events\BadgeLocked;
use App\Modules\WorkerAccess\Models\WorkerBadge;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * The badges of the current company (criterio 5.5). A PIN is checked under the badge's row lock and its try is counted before
 * comparing, so two tries sent together are both counted and the one after the fifth wrong is refused even when right. A badge
 * that does not exist, is revoked, locked or has no PIN yet is answered after a bcrypt of the same cost all the same: how long
 * the answer takes says nothing either. Logs carry ids only: never the code nor the PIN.
 */
final readonly class CompanyWorkerBadges implements WorkerBadges
{
    public function __construct(private CurrentTenant $tenant, private PortalPeople $people, private Roster $roster) {}

    public function issue(string $employeeId): IssuedBadge
    {
        if ($this->people->find($employeeId)?->active !== true) {
            throw new InvalidArgumentException('Only an active person of the company gets a badge.');
        }

        $code = WorkerBadge::newCode();

        $badge = DB::transaction(function () use ($employeeId, $code): array {
            $replaced = WorkerBadge::query()->where('employee_id', $employeeId)->whereNull('revoked_at')->lockForUpdate()->first();
            $replaced?->update(['revoked_at' => CarbonImmutable::now(), 'revoked_reason' => 'reissued']);

            return [WorkerBadge::query()->create(['tenant_id' => $this->tenant->id(), 'employee_id' => $employeeId, 'code_hash' => WorkerBadge::hashCode($code)]), $replaced?->id];
        });

        Log::info('worker_access.badge_issued', ['badge_id' => $badge[0]->id, 'employee_id' => $employeeId, 'replaced_id' => $badge[1]]);

        return new IssuedBadge($badge[0]->id, $code, $badge[1]);
    }

    public function revoke(string $employeeId): ?string
    {
        $badge = $this->inUse($employeeId);
        $badge?->update(['revoked_at' => CarbonImmutable::now(), 'revoked_reason' => 'revoked_by_hr']);

        if ($badge !== null) {
            Log::info('worker_access.badge_revoked', ['badge_id' => $badge->id, 'employee_id' => $employeeId]);
        }

        return $badge?->id;
    }

    public function clearPin(string $employeeId): ?string
    {
        $badge = $this->inUse($employeeId);
        $badge?->update(['pin_hash' => null, 'pin_set_at' => null, 'failed_attempts' => 0, 'locked_until' => null]);

        if ($badge !== null) {
            Log::info('worker_access.badge_pin_cleared', ['badge_id' => $badge->id, 'employee_id' => $employeeId]);
        }

        return $badge?->id;
    }

    public function verify(string $code, string $pin): ?BadgeSigned
    {
        [$signed, $locked] = DB::transaction(function () use ($code, $pin): array {
            $badge = WorkerBadge::query()->where('code_hash', WorkerBadge::hashCode($code))->whereNull('revoked_at')->lockForUpdate()->first();
            $now = CarbonImmutable::now();

            if ($badge === null || $badge->pin_hash === null || ($badge->locked_until !== null && $badge->locked_until->greaterThan($now))) {
                // As long as a wrong PIN: a bcrypt of the same cost.
                Hash::make($pin);

                return [null, null];
            }

            // Counted before comparing, under the row's lock.
            $tries = $badge->failed_attempts + 1;

            if (Hash::check($pin, $badge->pin_hash)) {
                $badge->update(['failed_attempts' => 0, 'locked_until' => null]);

                return [$this->people->find($badge->employee_id)?->active === true ? new BadgeSigned($badge->id, $badge->employee_id) : null, null];
            }

            $locks = $tries >= config()->integer('worker_access.badge.attempts');
            $badge->update($locks
                ? ['failed_attempts' => 0, 'locked_until' => $now->addMinutes(config()->integer('worker_access.badge.lock_minutes'))]
                : ['failed_attempts' => $tries]);
            Log::info($locks ? 'worker_access.badge_locked' : 'worker_access.badge_pin_wrong', ['badge_id' => $badge->id, 'employee_id' => $badge->employee_id]);

            return [null, $locks ? $badge : null];
        });

        if ($locked !== null) {
            event(new BadgeLocked($locked->employee_id, $locked->id));
        }

        return $signed;
    }

    public function choosePin(string $code, string $pin): ?BadgeSigned
    {
        $badge = WorkerBadge::query()->where('code_hash', WorkerBadge::hashCode($code))->whereNull('revoked_at')->whereNull('pin_hash')->first();

        if ($badge === null || $this->people->find($badge->employee_id)?->active !== true) {
            Hash::make($pin);

            return null;
        }

        // Only while it has none: of two choices at once, one wins.
        $chosen = WorkerBadge::query()->whereKey($badge->id)->whereNull('revoked_at')->whereNull('pin_hash')
            ->update(['pin_hash' => Hash::make($pin), 'pin_set_at' => CarbonImmutable::now(), 'failed_attempts' => 0, 'locked_until' => null]);

        if ($chosen === 0) {
            return null;
        }

        Log::info('worker_access.badge_pin_chosen', ['badge_id' => $badge->id, 'employee_id' => $badge->employee_id]);

        return new BadgeSigned($badge->id, $badge->employee_id);
    }

    public function stillValid(string $badgeId): ?BadgeSigned
    {
        $badge = WorkerBadge::query()->whereKey($badgeId)->whereNull('revoked_at')->whereNotNull('pin_hash')
            ->where(fn ($query) => $query->whereNull('locked_until')->orWhere('locked_until', '<=', CarbonImmutable::now()))
            ->first();

        return $badge === null || $this->people->find($badge->employee_id)?->active !== true ? null : new BadgeSigned($badge->id, $badge->employee_id);
    }

    public function summaries(array $employeeIds): array
    {
        if ($employeeIds === []) {
            return [];
        }

        $now = CarbonImmutable::now();

        return WorkerBadge::query()->whereIn('employee_id', $employeeIds)->whereNull('revoked_at')->get()
            ->mapWithKeys(fn (WorkerBadge $badge): array => [$badge->employee_id => new BadgeSummary(
                $badge->id,
                $badge->created_at,
                $badge->pin_hash !== null,
                $badge->locked_until?->greaterThan($now) === true ? $badge->locked_until : null,
            )])->all();
    }

    public function count(): int
    {
        $ids = WorkerBadge::query()->whereNull('revoked_at')->pluck('employee_id')->all();

        return count($this->roster->activeAmong(array_values(array_filter($ids, is_string(...)))));
    }

    private function inUse(string $employeeId): ?WorkerBadge
    {
        return WorkerBadge::query()->where('employee_id', $employeeId)->whereNull('revoked_at')->first();
    }
}
