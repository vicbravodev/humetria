<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Providers;

use App\Modules\Organization\Events\EmployeeDeactivated;
use App\Modules\Surveys\Contracts\SurveysStanding;
use App\Modules\Surveys\Listeners\CancelOnDeactivation;
use App\Modules\Surveys\Support\SurveysStandingReader;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Encuestas (custom surveys). Its panel routes live in routes/surveys.php, required from the company group in
 * routes/company.php; what the person answers (personal link, open link and tablet) in routes/surveys-respond.php, required
 * from routes/web.php.
 */
final class SurveysServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SurveysStanding::class, SurveysStandingReader::class);
    }

    public function boot(): void
    {
        Event::listen(EmployeeDeactivated::class, CancelOnDeactivation::class);
    }
}
