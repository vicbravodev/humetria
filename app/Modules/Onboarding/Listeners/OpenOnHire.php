<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Listeners;

use App\Modules\Onboarding\Actions\OpenOnboardingFile;
use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Organization\Events\EmployeeCreated;
use App\Modules\Organization\Events\EmployeeReactivated;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/**
 * Whoever joins a work center (by hand, by an import or by a hire) or comes back to one (a rehire) gets their onboarding
 * file, in a company that has Ingreso. A hire of Reclutamiento announces itself here too: Organization creates or
 * reactivates the person; an internal move is neither, and opens nothing. Queued, after the commit, entering the company the
 * event names: an import of many rows must not wait for one file per row. A new person gets one only when they start
 * within the last RECENT_DAYS days or later (design §7): an import of people who have long worked there, or with no hire
 * date, opens nothing, and RH opens theirs by hand. Someone reactivated always gets one: a rehire from the panel keeps
 * their first hire date.
 */
final class OpenOnHire implements ShouldQueue, ShouldQueueAfterCommit
{
    /** The job carries its own tries: Horizon's supervisors run with one. A retry finds the file already open. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /** How many days back a start still counts as joining now, on the company's clock. */
    public const int RECENT_DAYS = 30; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private Companies $companies, private Newcomers $people, private OpenOnboardingFile $open) {}

    public function handle(EmployeeCreated|EmployeeReactivated $event): void
    {
        if ($this->companies->enter($event->tenantId)->stopped('onboarding')) {
            return;
        }

        $hiredOn = $this->people->find($event->employeeId)?->hiredOn?->toDateString();
        $since = CarbonImmutable::now(config()->string('app.display_timezone'))->subDays(self::RECENT_DAYS)->toDateString();

        if ($event instanceof EmployeeCreated && ($hiredOn === null || $hiredOn < $since)) {
            return;
        }

        $this->open->handle($event->employeeId);
    }
}
