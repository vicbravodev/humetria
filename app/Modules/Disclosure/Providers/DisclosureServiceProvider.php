<?php

declare(strict_types=1);

namespace App\Modules\Disclosure\Providers;

use App\Modules\Disclosure\Contracts\DisclosureStanding;
use App\Modules\Disclosure\Events\PolicyPublished;
use App\Modules\Disclosure\Listeners\RequestOnPublication;
use App\Modules\Disclosure\Listeners\RequestPolicyFromNewStaff;
use App\Modules\Disclosure\Support\CenterWorkerSection;
use App\Modules\Disclosure\Support\CompanyDisclosureStanding;
use App\Modules\Disclosure\Support\PolicySignableSource;
use App\Modules\Disclosure\Support\PolicyWorkerSection;
use App\Modules\Organization\Events\EmployeeCreated;
use App\Modules\Organization\Events\EmployeeMoved;
use App\Modules\Organization\Events\EmployeeReactivated;
use App\Modules\Signatures\Contracts\SignableSource;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * NOM-035 policy of prevention, its disclosure and the permanent page of the workers (num. 5.1, 5.7 and 7.8). Its panel routes
 * live in routes/disclosure.php, required from the company group in routes/company.php; the public ones are
 * routes/workers.php. The contracts, listeners and limits of the module are bound here as they appear.
 */
final class DisclosureServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([PolicyWorkerSection::class, CenterWorkerSection::class], 'worker.sections');
        $this->app->bind(DisclosureStanding::class, CompanyDisclosureStanding::class);
        // The acknowledgment of the policy is signed (module Signatures).
        $this->app->tag([PolicySignableSource::class], SignableSource::TAG);
    }

    public function boot(): void
    {
        // One link is opened by a whole plant that scans the same poster: the limit per link is generous (against scraping),
        // and the one per address is what stops a single machine. Kept hashed, in the limiter's cache only: nothing is recorded.
        RateLimiter::for('workers-page', function (Request $request): array {
            $token = $request->route('token');

            return [
                Limit::perMinute(config()->integer('disclosure.workers_page.per_address_per_minute'))->by('workers-address:'.$request->ip()),
                Limit::perMinute(config()->integer('disclosure.workers_page.per_link_per_minute'))->by('workers-link:'.hash('sha256', is_string($token) ? $token : '')),
            ];
        });

        Event::listen(PolicyPublished::class, RequestOnPublication::class);
        Event::listen([EmployeeCreated::class, EmployeeReactivated::class, EmployeeMoved::class], RequestPolicyFromNewStaff::class);
    }
}
