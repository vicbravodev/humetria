<?php

declare(strict_types=1);

use App\Http\Analytics;
use App\Http\Controllers\StopImpersonationController;
use App\Http\PageSeo;
use App\Http\ToolPages;
use App\Modules\Demos\Http\Middleware\RememberDemoAttribution;
use App\Modules\Tenancy\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

// Who operates Humetría (legal name and address), from the configuration; null while unset or blank.
$legal = static fn (string $key): ?string => is_string($value = config("mail.legal.{$key}")) && trim($value) !== '' ? trim($value) : null;

// The tags of the head of a public page come from PageSeo, and this file is the only place that calls it.
// The landing names its operator: Meta's business verification asks for the legal name on the website.
Route::get('/', function () use ($legal): Response {
    Analytics::flashLead();

    return Inertia::render('landing', ['legalName' => $legal('name'), 'legalAddress' => $legal('address'), 'seo' => PageSeo::for('home')]);
})->middleware(RememberDemoAttribution::class)->name('home');
// The notice of privacy: fixed text; the controller of the data (legal name and address) comes from the configuration.
Route::get('/privacy-notice', function () use ($legal): Response {
    return Inertia::render('privacy-notice', ['legalName' => $legal('name'), 'legalAddress' => $legal('address'), 'seo' => PageSeo::for('privacy-notice')]);
})->name('privacy-notice');
// What Humetría plans to add: fixed text in the page, nothing from the database, nothing from a person.
Route::get('/roadmap', fn (): Response => Inertia::render('roadmap', ['seo' => PageSeo::for('roadmap')]))->name('roadmap');
// One page per tool and the guide to the workday of 2027: fixed text from ToolPages, measured and remembered like the landing.
foreach (ToolPages::SLUGS as $key => $slug) {
    Route::get($slug, function () use ($key): Response {
        Analytics::flashLead();

        return Inertia::render('tool', ['seo' => PageSeo::tool($key), 'tool' => ToolPages::props($key)]);
    })->middleware(RememberDemoAttribution::class)->name(ToolPages::route($key));
}
Route::get(ToolPages::GUIDE_PATH, function (): Response {
    Analytics::flashLead();

    return Inertia::render('guide', ['seo' => PageSeo::guide(), 'guide' => ToolPages::guide()]);
})->middleware(RememberDemoAttribution::class)->name(ToolPages::GUIDE_ROUTE);

require __DIR__.'/demos.php';
require __DIR__.'/conversations.php';
require __DIR__.'/blog.php';
require __DIR__.'/tenancy.php';
require __DIR__.'/sso.php';
require __DIR__.'/billing.php';
require __DIR__.'/operations.php';
require __DIR__.'/announcements.php';
require __DIR__.'/assistant_console.php';
require __DIR__.'/survey.php';
require __DIR__.'/telework-portal.php';
require __DIR__.'/seating-portal.php';
require __DIR__.'/organization-portal.php';
require __DIR__.'/attendance-device.php';
require __DIR__.'/worker-access.php';
require __DIR__.'/notifications-portal.php';
require __DIR__.'/notices-portal.php';
require __DIR__.'/leave-portal.php';
require __DIR__.'/expenses-portal.php';
require __DIR__.'/engagement-survey.php';
require __DIR__.'/engagement-portal.php';
require __DIR__.'/surveys-respond.php';
require __DIR__.'/disclosure-portal.php';
require __DIR__.'/results-portal.php';
require __DIR__.'/workers.php';
require __DIR__.'/messaging.php';
require __DIR__.'/complaints-public.php';
require __DIR__.'/recruitment-public.php';
require __DIR__.'/organization-signup-public.php';
require __DIR__.'/recruitment-portal.php';
require __DIR__.'/onboarding-portal.php';
require __DIR__.'/signatures-portal.php';
require __DIR__.'/signatures-public.php';
require __DIR__.'/signatures-tablet.php';
require __DIR__.'/shared-report.php';
require __DIR__.'/compensation-shared.php';

Route::prefix('admin')->group(function () {
    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('/', HomeController::class)->name('dashboard');
    });

    Route::post('impersonation/stop', StopImpersonationController::class)
        ->middleware('auth')
        ->name('impersonation.stop');

    require __DIR__.'/settings.php';
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');

require __DIR__.'/company.php';
