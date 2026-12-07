<?php

declare(strict_types=1);

use App\Http\Middleware\AssignRequestContext;
use App\Http\Middleware\EndRevokedImpersonation;
use App\Http\Middleware\ForbidWhileImpersonating;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Modules\Signatures\Http\Controllers\VerificationController;
use App\Modules\Signatures\Http\Middleware\HandleVerificationRequests;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// The public page of an acta (/v/{code}), opened from the QR printed on it: no account and no session (no session row, no
// cookie), like the complaints channel. It only reads, so there is nothing to forge. The acta's random code is the key;
// throttled per address by `signatures-verify` (SignaturesServiceProvider).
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
])->middleware(['throttle:signatures-verify', HandleVerificationRequests::class])->group(function (): void {
    // The shape every code has (Signing: 24 lowercase letters and digits): any other is the plain 404 before the database.
    Route::get('v/{code}', [VerificationController::class, 'show'])->where('code', '[a-z0-9]{24}')->name('signatures.verify');
});
