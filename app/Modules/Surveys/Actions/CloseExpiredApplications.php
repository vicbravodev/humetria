<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Actions;

use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Support\SurveyClock;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Support\Facades\Context;
use Throwable;

/** Closes, in every company, the launched applications whose last day is over in Mexico. Run every hour. */
final readonly class CloseExpiredApplications
{
    public function __construct(private Companies $companies, private CloseApplication $close) {}

    /** @return int how many were closed */
    public function handle(): int
    {
        $expired = Application::query()->withoutGlobalScopes()
            ->whereIn('status', [ApplicationStatus::Scheduled, ApplicationStatus::Open])
            ->where('closes_on', '<', SurveyClock::today()->toDateString())
            ->get();

        $closed = 0;
        foreach ($expired as $application) {
            try {
                // Each in its own company, as the system: no person closed it.
                Context::scope(function () use ($application): void {
                    $this->companies->enter($application->tenant_id);
                    $this->close->handle($application, automatic: true);
                }, ['user_id' => null]);
                $closed++;
            } catch (Throwable $failure) {
                // One company's failure never keeps the others open; the next hour tries it again.
                report($failure);
            }
        }

        return $closed;
    }
}
