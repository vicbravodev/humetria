<?php

declare(strict_types=1);

// Required from routes/web.php: the sign-in with a company's own identity provider. Public by nature (nobody is signed in yet),
// throttled per address, and the same refusal for everything that cannot go on.

use App\Modules\Sso\Http\Controllers\CompanySignInController;
use App\Modules\Sso\Http\Controllers\SsoSignInController;
use App\Modules\Sso\Http\Controllers\StaffSsoSignInController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:sso')->prefix('admin/sso')->group(function (): void {
    Route::get('callback', [SsoSignInController::class, 'callback'])->name('sso.callback');
    Route::post('discover', [SsoSignInController::class, 'discover'])->name('sso.discover');
    Route::get('{tenant}', [SsoSignInController::class, 'start'])->where('tenant', '[a-z0-9-]+')->name('sso.start');
});

// Humetría's own staff, with the platform's provider (config/sso.php): 404 when there is none.
Route::middleware('throttle:sso')->prefix('admin/sso-staff')->group(function (): void {
    Route::get('callback', [StaffSsoSignInController::class, 'callback'])->name('sso.staff.callback');
    Route::get('/', [StaffSsoSignInController::class, 'start'])->name('sso.staff.start');
});

// The sign-in of one company, with its brand (M4): Fortify's own form, which posts to the general sign-in; lands in the company.
Route::get('admin/{tenant}/login', CompanySignInController::class)->where('tenant', '[a-z0-9-]+')->name('company.login');
