<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Listeners;

use App\Modules\Onboarding\Actions\OpenOnboardingFile;
use App\Modules\Organization\Events\EmployeeCreated;
use App\Modules\Organization\Events\EmployeeReactivated;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/**
 * Whoever joins a work center (by hand, by an import or by a hire) or comes back to one (a rehire) gets their onboarding
 * file, in a company that has Ingreso. A hire of Reclutamiento announces itself here too: Organization creates or
 * reactivates the person; an internal move is neither, and opens nothing. Queued, after the commit, entering the company the
 * event names: an import of many rows must not wait for one file per row.
 */
final class OpenOnHire implements ShouldQueue, ShouldQueueAfterCommit
{
    /** The job carries its own tries: Horizon's supervisors run with one. A retry finds the file already open. */
    public int $tries = 3;

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300];

    public function __construct(private Companies $companies, private OpenOnboardingFile $open) {}

    public function handle(EmployeeCreated|EmployeeReactivated $event): void
    {
        if ($this->companies->enter($event->tenantId)->stopped('onboarding')) {
            return;
        }

        $this->open->handle($event->employeeId);
    }
}
