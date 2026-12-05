<?php

declare(strict_types=1);

namespace App\Modules\Seating\Providers;

use App\Modules\Organization\Events\EmployeeDeactivated;
use App\Modules\Organization\Events\EmployeeMoved;
use App\Modules\Seating\Contracts\CommitteeWork;
use App\Modules\Seating\Contracts\SeatingApplicability;
use App\Modules\Seating\Contracts\SeatingRoute;
use App\Modules\Seating\Events\PersonInputSubmitted;
use App\Modules\Seating\Events\RiskAssessmentSigned;
use App\Modules\Seating\Listeners\EndOnDeactivationOrMove;
use App\Modules\Seating\Listeners\FlagOnPersonInput;
use App\Modules\Seating\Listeners\RequestOnSignature;
use App\Modules\Seating\Support\AssessmentSignableSource;
use App\Modules\Seating\Support\CertificateSignableSource;
use App\Modules\Seating\Support\CompanyCommitteeWork;
use App\Modules\Seating\Support\CompanySeatingApplicability;
use App\Modules\Seating\Support\CompanySeatingRoute;
use App\Modules\Seating\Support\RisksSignableSource;
use App\Modules\Seating\Support\SeatingWorkerSection;
use App\Modules\Signatures\Contracts\SignableSource;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Ley Silla. Its panel routes live in routes/seating.php, required from the company group in routes/company.php. The
 * listeners and contracts of the module are bound here as they appear.
 */
final class SeatingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([SeatingWorkerSection::class], 'worker.sections');
        $this->app->bind(SeatingRoute::class, CompanySeatingRoute::class);
        $this->app->bind(SeatingApplicability::class, CompanySeatingApplicability::class);
        $this->app->bind(CommitteeWork::class, CompanyCommitteeWork::class);
        $this->app->tag([AssessmentSignableSource::class, RisksSignableSource::class, CertificateSignableSource::class], SignableSource::TAG);
    }

    public function boot(): void
    {
        Event::listen([EmployeeDeactivated::class, EmployeeMoved::class], EndOnDeactivationOrMove::class);
        Event::listen(PersonInputSubmitted::class, FlagOnPersonInput::class);
        Event::listen(RiskAssessmentSigned::class, RequestOnSignature::class);
    }
}
