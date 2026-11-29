<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Providers;

use App\Modules\Onboarding\Contracts\OnboardingFileOf;
use App\Modules\Onboarding\Contracts\OnboardingStanding;
use App\Modules\Onboarding\Listeners\CancelOnLeave;
use App\Modules\Onboarding\Listeners\OpenOnHire;
use App\Modules\Onboarding\Support\EloquentOnboardingFileOf;
use App\Modules\Onboarding\Support\EloquentOnboardingStanding;
use App\Modules\Onboarding\Support\OnboardingWorkerSection;
use App\Modules\Organization\Events\EmployeeCreated;
use App\Modules\Organization\Events\EmployeeDeactivated;
use App\Modules\Organization\Events\EmployeeReactivated;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Ingreso: its contracts are bound here, «Mi ingreso» in the person's start, the file that opens when someone joins a work
 * center, and the one still open that is cancelled when they leave.
 */
final class OnboardingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OnboardingStanding::class, EloquentOnboardingStanding::class);
        $this->app->bind(OnboardingFileOf::class, EloquentOnboardingFileOf::class);
        $this->app->tag([OnboardingWorkerSection::class], 'worker.sections');
    }

    public function boot(): void
    {
        Event::listen([EmployeeCreated::class, EmployeeReactivated::class], OpenOnHire::class);
        Event::listen(EmployeeDeactivated::class, CancelOnLeave::class);
    }
}
