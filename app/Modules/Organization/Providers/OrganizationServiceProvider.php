<?php

declare(strict_types=1);

namespace App\Modules\Organization\Providers;

use App\Contracts\PendingWork;
use App\Modules\Organization\Contracts\Areas;
use App\Modules\Organization\Contracts\CompensationRoster;
use App\Modules\Organization\Contracts\Headcount;
use App\Modules\Organization\Contracts\Hires;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Contracts\JobGrades;
use App\Modules\Organization\Contracts\Moves;
use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Organization\Contracts\Placements;
use App\Modules\Organization\Contracts\ReportingLines;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Contracts\Seniority;
use App\Modules\Organization\Contracts\SignupInbox;
use App\Modules\Organization\Support\ActionHires;
use App\Modules\Organization\Support\ActionMoves;
use App\Modules\Organization\Support\AuditedPlacements;
use App\Modules\Organization\Support\CompanyAreas;
use App\Modules\Organization\Support\CompanyCompensationRoster;
use App\Modules\Organization\Support\CompanyHeadcount;
use App\Modules\Organization\Support\CompanyJobGrades;
use App\Modules\Organization\Support\CompanyNewcomers;
use App\Modules\Organization\Support\CompanyReportingLines;
use App\Modules\Organization\Support\CompanyRoster;
use App\Modules\Organization\Support\CompanySeniority;
use App\Modules\Organization\Support\CompanySignupInbox;
use App\Modules\Organization\Support\EloquentIdentityDocuments;
use App\Modules\Organization\Support\SignupAddressKey;
use App\Modules\Organization\Support\SignupRequestsPendingWork;
use App\Modules\Organization\Support\TeamWorkerSection;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class OrganizationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([TeamWorkerSection::class], 'worker.sections');
        $this->app->tag([SignupRequestsPendingWork::class], PendingWork::TAG);
        $this->app->bind(Areas::class, CompanyAreas::class);
        $this->app->bind(CompensationRoster::class, CompanyCompensationRoster::class);
        $this->app->bind(Headcount::class, CompanyHeadcount::class);
        $this->app->bind(Hires::class, ActionHires::class);
        $this->app->bind(IdentityDocuments::class, EloquentIdentityDocuments::class);
        $this->app->bind(Moves::class, ActionMoves::class);
        $this->app->bind(JobGrades::class, CompanyJobGrades::class);
        $this->app->bind(ReportingLines::class, CompanyReportingLines::class);
        $this->app->bind(Placements::class, AuditedPlacements::class);
        $this->app->bind(Roster::class, CompanyRoster::class);
        // What Ingreso reads of a person, whoever is still incomplete too (a hire without gender, a union without a center).
        $this->app->bind(Newcomers::class, CompanyNewcomers::class);
        $this->app->bind(Seniority::class, CompanySeniority::class);
        $this->app->bind(SignupInbox::class, CompanySignupInbox::class);
    }

    public function boot(): void
    {
        // The signup form, keyed by a hash of the address and of the link's token, never either. A whole plant registers
        // from one Wi-Fi on its first day: one address takes a shift's worth; the limit per link stops a bot that hops addresses.
        RateLimiter::for('signup-view', fn (Request $request): Limit => Limit::perHour(config()->integer('organization.signup.rate_limits.views_per_hour'))->by(SignupAddressKey::for($request)));
        RateLimiter::for('signup-submit', fn (Request $request): array => [
            Limit::perHour(config()->integer('organization.signup.rate_limits.submissions_per_hour'))->by(SignupAddressKey::for($request)),
            Limit::perDay(config()->integer('organization.signup.rate_limits.submissions_per_day'))->by('day:'.SignupAddressKey::for($request)),
            Limit::perHour(config()->integer('organization.signup.rate_limits.submissions_per_link_per_hour'))->by(SignupAddressKey::link($request)),
        ]);
    }
}
