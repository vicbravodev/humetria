<?php

declare(strict_types=1);

use App\Http\Middleware\AssignRequestContext;
use App\Http\Middleware\EndRevokedImpersonation;
use App\Http\Middleware\ForbidWhileImpersonating;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RejectCrossSiteRequests;
use App\Modules\Recruitment\Http\Controllers\Public\CandidateStatusController;
use App\Modules\Recruitment\Http\Controllers\Public\CareersController;
use App\Modules\Recruitment\Http\Controllers\Public\DataDownloadController;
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

    // The candidate's personal link, before the vacancy page (its {vacancy} would take «seguimiento»). The link is good once
    // (its token, 64 hex characters, is no other address of here) and opens a signed cookie of an hour, the only one of these
    // pages; nothing else keeps a session. Every send is from this site: no forgery token without a session.
    Route::get('empleos/{company}/seguimiento', [CandidateStatusController::class, 'show'])->where('company', $slug)->name('careers.status.show');
    Route::middleware('throttle:careers-link')->group(function () use ($slug): void {
        Route::get('empleos/{company}/seguimiento/{token}', [CandidateStatusController::class, 'enter'])->where(['company' => $slug, 'token' => '[0-9a-f]{64}'])->name('careers.status.enter');
        Route::post('empleos/{company}/seguimiento/{token}', [CandidateStatusController::class, 'open'])->where(['company' => $slug, 'token' => '[0-9a-f]{64}'])
            ->middleware(RejectCrossSiteRequests::class)->name('careers.status.open');
    });
    Route::middleware(RejectCrossSiteRequests::class)->group(function () use ($slug): void {
        Route::post('empleos/{company}/seguimiento/{application}/retirar', [CandidateStatusController::class, 'withdraw'])->where('company', $slug)->whereUuid('application')->name('careers.status.withdraw');
        Route::post('empleos/{company}/seguimiento/ofertas/{offer}/aceptar', [CandidateStatusController::class, 'acceptOffer'])->where('company', $slug)->whereUuid('offer')->name('careers.status.offers.accept');
        Route::post('empleos/{company}/seguimiento/ofertas/{offer}/declinar', [CandidateStatusController::class, 'declineOffer'])->where('company', $slug)->whereUuid('offer')->name('careers.status.offers.decline');
        Route::post('empleos/{company}/seguimiento/datos', [CandidateStatusController::class, 'dataRequest'])->where('company', $slug)->name('careers.status.data');
        Route::post('empleos/{company}/seguimiento/ia', [CandidateStatusController::class, 'opposeAi'])->where('company', $slug)->name('careers.status.ai');
        Route::post('empleos/{company}/seguimiento/bolsa', [CandidateStatusController::class, 'renewTalentPool'])->where('company', $slug)->name('careers.status.pool');
        Route::post('empleos/{company}/seguimiento/bolsa/salir', [CandidateStatusController::class, 'leaveTalentPool'])->where('company', $slug)->name('careers.status.pool.leave');
        Route::post('empleos/{company}/seguimiento/whatsapp', [CandidateStatusController::class, 'whatsApp'])->where('company', $slug)->name('careers.status.whatsapp');
        Route::post('empleos/{company}/seguimiento/nuevo-enlace', [CandidateStatusController::class, 'requestLink'])->where('company', $slug)
            ->middleware('throttle:careers-link-request')->name('careers.status.link');
    });

    // The link of the answer to a request for access (R27): good once for 7 days, with no session; opening it spends nothing.
    Route::middleware('throttle:careers-link')->group(function () use ($slug): void {
        Route::get('empleos/{company}/mis-datos/{token}', [DataDownloadController::class, 'enter'])->where(['company' => $slug, 'token' => '[0-9a-f]{64}'])->name('careers.data.enter');
        Route::post('empleos/{company}/mis-datos/{token}', [DataDownloadController::class, 'download'])->where(['company' => $slug, 'token' => '[0-9a-f]{64}'])
            ->middleware(RejectCrossSiteRequests::class)->name('careers.data.download');
    });

    Route::get('empleos/{company}/{vacancy}', [CareersController::class, 'show'])->where(['company' => $slug, 'vacancy' => $slug])->name('careers.show');
    // Applying: a signed ticket stands for the forgery token, a hidden field catches bots, and each address has its limit.
    Route::post('empleos/{company}/{vacancy}', [CareersController::class, 'apply'])->where(['company' => $slug, 'vacancy' => $slug])
        ->middleware(['throttle:careers-apply', RejectCrossSiteRequests::class, GuardApplication::class])
        ->name('careers.apply');
});
