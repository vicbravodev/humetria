<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Providers;

use App\Contracts\PendingWork;
use App\Modules\Onboarding\Contracts\OnboardingFileOf;
use App\Modules\Onboarding\Contracts\OnboardingStanding;
use App\Modules\Onboarding\Listeners\CancelOnLeave;
use App\Modules\Onboarding\Listeners\OpenOnHire;
use App\Modules\Onboarding\Support\ContractSignableSource;
use App\Modules\Onboarding\Support\EloquentOnboardingFileOf;
use App\Modules\Onboarding\Support\EloquentOnboardingStanding;
use App\Modules\Onboarding\Support\OnboardingPendingWork;
use App\Modules\Onboarding\Support\OnboardingWorkerSection;
use App\Modules\Organization\Events\EmployeeCreated;
use App\Modules\Organization\Events\EmployeeDeactivated;
use App\Modules\Organization\Events\EmployeeReactivated;
use App\Modules\Signatures\Contracts\SignableSource;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Ingreso: its contracts are bound here, «Mi ingreso» in the person's start, the file that opens when someone joins a work
 * center, its pending reviews in Pendientes, the acknowledgement of the contract as a document to sign, and the one still open
 * that is cancelled when they leave.
 */
final class OnboardingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OnboardingStanding::class, EloquentOnboardingStanding::class);
        $this->app->bind(OnboardingFileOf::class, EloquentOnboardingFileOf::class);
        $this->app->tag([OnboardingWorkerSection::class], 'worker.sections');
        $this->app->tag([OnboardingPendingWork::class], PendingWork::TAG);
        $this->app->tag([ContractSignableSource::class], SignableSource::TAG);
    }

    public function boot(): void
    {
        Event::listen([EmployeeCreated::class, EmployeeReactivated::class], OpenOnHire::class);
        Event::listen(EmployeeDeactivated::class, CancelOnLeave::class);
    }
}
