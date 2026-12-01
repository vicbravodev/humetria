<?php

declare(strict_types=1);

namespace App\Modules\Organization\Providers;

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
use App\Modules\Organization\Support\EloquentIdentityDocuments;
use App\Modules\Organization\Support\TeamWorkerSection;
use Illuminate\Support\ServiceProvider;

final class OrganizationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([TeamWorkerSection::class], 'worker.sections');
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
    }
}
