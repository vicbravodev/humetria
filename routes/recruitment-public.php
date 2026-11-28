<?php

declare(strict_types=1);

use App\Http\Middleware\AssignRequestContext;
use App\Http\Middleware\EndRevokedImpersonation;
use App\Http\Middleware\ForbidWhileImpersonating;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RejectCrossSiteRequests;
use App\Modules\Recruitment\Http\Controllers\Public\CareersController;
use App\Modules\Recruitment\Http\Middleware\GuardApplication;
use App\Modules\Recruitment\Http\Middleware\HandleCareersRequests;
use App\Modules\Recruitment\Http\Middleware\ResolveCareersTenant;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// The public careers pages of a company (/empleos/{company}): no account and no session, like the complaints channel. A
// candidate reads them from a search result or a link on WhatsApp, and nothing of the visit is kept: no session row, no
// cookie. Unlike the channel they are meant to be found: indexable (IndexablePages), rendered in Node (SsrPages) and in
// the company's brand. The company comes from its slug in one place (ResolveCareersTenant), which the own-domain PR moves
// to the host.
Route::withoutMiddleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
    EndRevokedImpersonation::class,
    AssignRequestContext::class,
    ForbidWhileImpersonating::class,
    HandleAppearance::class,
    HandleInertiaRequests::class,
])->middleware(['throttle:careers-view', ResolveCareersTenant::class, HandleCareersRequests::class])->group(function (): void {
    $slug = '[a-z0-9]+(?:-[a-z0-9]+)*';

    Route::get('empleos/{company}', [CareersController::class, 'index'])->where('company', $slug)->name('careers.index');
    Route::get('empleos/{company}/{vacancy}', [CareersController::class, 'show'])->where(['company' => $slug, 'vacancy' => $slug])->name('careers.show');
    // Applying: a signed ticket stands for the forgery token, a hidden field catches bots, and each address has its limit.
    Route::post('empleos/{company}/{vacancy}', [CareersController::class, 'apply'])->where(['company' => $slug, 'vacancy' => $slug])
        ->middleware(['throttle:careers-apply', RejectCrossSiteRequests::class, GuardApplication::class])
        ->name('careers.apply');
});
