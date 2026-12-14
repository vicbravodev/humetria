<?php

declare(strict_types=1);

use App\Http\Middleware\AssignRequestContext;
use App\Http\Middleware\EndRevokedImpersonation;
use App\Http\Middleware\ForbidWhileImpersonating;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RejectCrossSiteRequests;
use App\Modules\Organization\Http\Controllers\Public\SignupFormController;
use App\Modules\Organization\Http\Middleware\GuardSignup;
use App\Modules\Organization\Http\Middleware\HandleSignupRequests;
use App\Modules\Organization\Http\Middleware\PrivateSignupResponse;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// The signup form of a work center (/alta/{token}): a person asks to be registered from the link or the QR RH shared,
// without an account and, like the complaints channel, without a session or a cookie. The token is the credential of the
// link (32 letters and digits, no other address of here); a signed ticket stands for the forgery token.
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
])->middleware([HandleSignupRequests::class, PrivateSignupResponse::class])->group(function (): void {
    Route::get('alta/{token}', [SignupFormController::class, 'show'])->where('token', '[A-Za-z0-9]{32}')
        ->middleware('throttle:signup-view')->name('signup.show');
    Route::post('alta/{token}', [SignupFormController::class, 'store'])->where('token', '[A-Za-z0-9]{32}')
        ->middleware(['throttle:signup-submit', RejectCrossSiteRequests::class, GuardSignup::class])->name('signup.store');
});
