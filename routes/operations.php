<?php

declare(strict_types=1);

use App\Http\Middleware\AssignRequestContext;
use App\Http\Middleware\EndRevokedImpersonation;
use App\Http\Middleware\ForbidWhileImpersonating;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Modules\Operations\Http\Controllers\HealthCheckController;
use App\Modules\Operations\Http\Controllers\MessagingConsoleController;
use App\Modules\Operations\Http\Controllers\SystemHealthController;
use App\Modules\Operations\Http\Middleware\AnswerWhenUnreachable;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// How the platform itself is running, for the superadmin: read only.
Route::middleware(['auth', 'verified'])->prefix('admin/operations')->name('operations.')->group(function (): void {
    Route::get('health', SystemHealthController::class)->name('health');
    Route::get('messaging', MessagingConsoleController::class)->name('messaging');
});

// For an outside monitor, without an account: whether the queues process, the scheduler beats and Postgres answers. States only,
// with no session and no cookie: the monitor has neither, and a row of `sessions` would open on every request. The answer for a
// failed throttle goes outside it (AnswerWhenUnreachable).
Route::withoutMiddleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
    // The monitor has no account and no session: nothing to end, and it would sort the throttle outside AnswerWhenUnreachable.
    AuthenticateSession::class,
    EndRevokedImpersonation::class,
    AssignRequestContext::class,
    ForbidWhileImpersonating::class,
    HandleAppearance::class,
    HandleInertiaRequests::class,
    // It takes no model, and Laravel would sort the throttle before it, outside AnswerWhenUnreachable.
    SubstituteBindings::class,
])->get('health', HealthCheckController::class)->middleware([AnswerWhenUnreachable::class, 'throttle:60,1'])->name('operations.status');
