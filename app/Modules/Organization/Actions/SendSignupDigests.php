<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Organization\Notifications\SignupRequestsDigest;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\DemoCompanies;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\CompanySummary;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * The daily email of Solicitudes de alta: to each person who manages the organization of a company where requests came by a
 * link in the last day, how many came by work center and how many wait in all (those RH reviews, as the page counts them).
 * A company gets it at most once a day, and none when nothing came; blocked companies and the demo get nothing.
 */
final readonly class SendSignupDigests
{
    /** The work centers the email names; the rest are counted. */
    private const int CENTERS = 5;

    public function __construct(private Companies $companies, private Members $members, private WorkCenters $workCenters, private DemoCompanies $demos) {}

    /**
     * @return int how many digests were sent.
     */
    public function handle(): int
    {
        $sent = 0;
        $since = CarbonImmutable::now()->subDay();
        $tenants = SignupRequest::query()->withoutGlobalScopes()
            ->tap(fn ($query) => SignupRequest::keepAwaitingReview($query))
            ->where('created_at', '>', $since)
            ->distinct()
            ->orderBy('tenant_id')
            ->pluck('tenant_id');

        foreach ($tenants as $tenantId) {
            if (! is_string($tenantId) || $this->demos->isDemo($tenantId)) {
                continue;
            }

            try {
                // Each in its own company, as the system.
                Context::scope(function () use ($tenantId, $since, &$sent): void {
                    $company = $this->companies->enter($tenantId);

                    if (! $company->blocked) {
                        $sent += $this->digest($company, $since);
                    }
                }, ['user_id' => null]);
            } catch (Throwable $failure) {
                // One company's failure never keeps the others' digests from going out.
                report($failure);
            }
        }

        Log::info('signup_request.digest_sent', ['count' => $sent]);

        return $sent;
    }

    private function digest(CompanySummary $company, CarbonImmutable $since): int
    {
        $arrived = SignupRequest::query()->awaitingReview()->where('created_at', '>', $since)->get(['work_center_id']);
        $today = CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString();

        if ($arrived->isEmpty() || ! Cache::add("organization:signup-digest:{$company->id}:{$today}", true, now()->addDay())) {
            return 0;
        }

        $byCenter = $arrived->countBy('work_center_id')->all();
        $lines = $this->lines($company, $byCenter, SignupRequest::query()->awaitingReview()->count());
        $url = route('tenant.employees.signup-requests.index', $company->slug);
        $sent = 0;

        foreach ($this->members->holding('manage-organization') as $member) {
            Notification::route('mail', $member->email)->notify(new SignupRequestsDigest($company, $member->name, $arrived->count(), $lines, $url));
            $sent++;
        }

        return $sent;
    }

    /**
     * @param  array<array-key, int>  $byCenter  the requests that came, by work center id
     * @return list<string>
     */
    private function lines(CompanySummary $company, array $byCenter, int $waiting): array
    {
        $names = [];

        foreach ($this->workCenters->all() as $center) {
            $names[$center->id] = $center->name;
        }

        $rows = [];

        foreach ($byCenter as $centerId => $count) {
            $rows[] = ['name' => $names[$centerId] ?? 'Centro archivado', 'count' => $count];
        }

        usort($rows, fn (array $a, array $b): int => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);
        $lines = [trans_choice('{1} Llegó :count solicitud de alta por los enlaces de :company:|[2,*] Llegaron :count solicitudes de alta por los enlaces de :company:', array_sum($byCenter), ['company' => $company->tradeName])];

        foreach (array_slice($rows, 0, self::CENTERS) as $row) {
            $lines[] = "{$row['name']}: {$row['count']}";
        }

        if (count($rows) > self::CENTERS) {
            $lines[] = trans_choice('{1} Y :count centro más.|[2,*] Y :count centros más.', count($rows) - self::CENTERS);
        }

        $lines[] = trans_choice('{1} En total, :count espera tu revisión.|[2,*] En total, :count esperan tu revisión.', $waiting);

        return $lines;
    }
}
