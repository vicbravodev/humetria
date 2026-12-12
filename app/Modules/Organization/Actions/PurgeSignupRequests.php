<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Actions\RecordAudit;
use App\Modules\Organization\Enums\SignupRequestStatus;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The nightly purge of Solicitudes de alta: the requests RH decided `organization.signup.retention_days` ago or more are
 * erased, approved (the person lives on as an employee) or rejected. What still waits is never erased. Each company's
 * bitácora keeps how many, never who. It runs for every company, usable or not: data does not outlive its time because of a
 * bill; running it again changes nothing.
 */
final readonly class PurgeSignupRequests
{
    public function __construct(private Companies $companies, private RecordAudit $audit) {}

    /**
     * @return int how many requests were erased.
     */
    public function handle(): int
    {
        $purged = 0;
        $limit = CarbonImmutable::now()->subDays(config()->integer('organization.signup.retention_days'));
        $tenants = self::due(SignupRequest::query()->withoutGlobalScopes(), $limit)->distinct()->orderBy('tenant_id')->pluck('tenant_id');

        foreach ($tenants as $tenantId) {
            if (! is_string($tenantId)) {
                continue;
            }

            try {
                // Each in its own company, as the system: the audit entry has no actor.
                Context::scope(function () use ($tenantId, $limit, &$purged): void {
                    $this->companies->enter($tenantId);
                    $purged += DB::transaction(function () use ($limit): int {
                        // toBase() keeps the company scope and answers how many rows went.
                        $erased = self::due(SignupRequest::query(), $limit)->toBase()->delete();

                        if ($erased > 0) {
                            $this->audit->handle('signup_request.purged', null, ['count' => $erased]);
                        }

                        return $erased;
                    });
                }, ['user_id' => null]);
            } catch (Throwable $failure) {
                // One company's failure never keeps the others' requests from being erased.
                report($failure);
            }
        }

        Log::info('signup_request.purged', ['count' => $purged]);

        return $purged;
    }

    /**
     * @param  Builder<SignupRequest>  $query
     * @return Builder<SignupRequest>
     */
    private static function due(Builder $query, CarbonImmutable $limit): Builder
    {
        return $query->whereIn('status', [SignupRequestStatus::Approved->value, SignupRequestStatus::Rejected->value])->where('decided_at', '<=', $limit);
    }
}
