<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Billing\Contracts\AccessRenewals;
use App\Modules\Tenancy\Contracts\DemoCompanies;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Notifications\AccessEnding;
use App\Modules\Tenancy\Support\CompanyDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Each morning, tells the owner of a company and the superadmins that its access (its «Activa hasta», or its trial) ends soon:
 * once seven days before its last day and once the day before, by the day of Mexico City. A date that moves is told again when
 * the new one comes near; a company a person stopped, the demo, or one whose subscription renews itself is not told. A missed morning is made up by the next.
 */
final readonly class WarnAccessEnding
{
    /** The days before the last day at which the company is told, farthest first. */
    private const array MARKS = [7, 1];

    public function __construct(private DemoCompanies $demos, private AccessRenewals $renewals) {}

    /** @return int companies warned */
    public function handle(): int
    {
        $timezone = config()->string('app.display_timezone');
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $warned = 0;

        $tenants = Tenant::query()->whereNull('restriction')
            ->where(fn ($query) => $query->where('active_until', '>', now())->orWhere(fn ($trial) => $trial->whereNull('active_until')->where('trial_started_at', '>', now()->subDays(Tenant::TRIAL_DAYS))))
            ->when($this->demos->id(), fn ($query, string $demo) => $query->whereKeyNot($demo))
            ->orderBy('id')->get();

        foreach ($tenants as $tenant) {
            $endsAt = $tenant->active_until ?? $tenant->trialEndsAt();

            if ($endsAt === null) {
                continue;
            }

            // The last day with access: the one the moment of the end falls at the end of, in Mexico City.
            $lastDay = $endsAt->setTimezone($timezone)->subMicrosecond()->startOfDay();
            $mark = $this->mark((int) $today->diffInDays($lastDay));

            if ($mark !== null && ! $this->renewals->renewsPast($tenant->id, $endsAt) && $this->claim($tenant, $endsAt, $mark)) {
                $this->tell($tenant, $lastDay, $tenant->active_until === null);
                Log::info('tenant.access_ending_warned', ['tenant_id' => $tenant->id, 'days' => $mark, 'ends_at' => $endsAt->toIso8601String()]);
                $warned++;
            }
        }

        return $warned;
    }

    /** The nearest mark the days left have reached; null while the last day is farther than every mark. */
    private function mark(int $daysLeft): ?int
    {
        $reached = array_filter(self::MARKS, fn (int $mark): bool => $daysLeft <= $mark);

        return $reached === [] ? null : min($reached);
    }

    /** Takes the right to tell this mark of this date, in one statement: true for the one run that may. */
    private function claim(Tenant $tenant, CarbonImmutable $endsAt, int $mark): bool
    {
        return DB::table('tenants')->where('id', $tenant->id)
            ->where(fn (Builder $query): Builder => $query->whereNull('access_ending_noticed_for')
                ->orWhere('access_ending_noticed_for', '<>', $endsAt)
                ->orWhere('access_ending_noticed_days', '>', $mark))
            ->update(['access_ending_noticed_for' => $endsAt, 'access_ending_noticed_days' => $mark]) === 1;
    }

    private function tell(Tenant $tenant, CarbonImmutable $lastDay, bool $trial): void
    {
        $notice = new AccessEnding(CompanyDirectory::summaryOf($tenant), $lastDay->isoFormat('D [de] MMMM'), $trial);
        $owner = $tenant->ownerMembership()->with('user')->first()?->user;

        if ($owner === null || ! $owner->hasVerifiedEmail()) {
            Log::warning('tenant.owner_not_notified', ['tenant_id' => $tenant->id, 'event' => 'tenant.access_ending', 'why' => $owner === null ? 'no_owner' : 'unverified_email']);
        } else {
            $owner->notify($notice);
        }

        Notification::send(User::role(User::SUPERADMIN)->get(), $notice);
    }
}
