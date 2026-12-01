<?php

declare(strict_types=1);

use App\Modules\Tenancy\Http\Controllers\AcceptInvitationController;
use App\Modules\Tenancy\Http\Controllers\AuditConsoleController;
use App\Modules\Tenancy\Http\Controllers\CompanyModulesController;
use App\Modules\Tenancy\Http\Controllers\CompanySelectionController;
use App\Modules\Tenancy\Http\Controllers\CompanyStaffController;
use App\Modules\Tenancy\Http\Controllers\ImpersonateOwnerController;
use App\Modules\Tenancy\Http\Controllers\InvitationConsoleController;
use App\Modules\Tenancy\Http\Controllers\PlatformOverviewController;
use App\Modules\Tenancy\Http\Controllers\ReplyToController;
use App\Modules\Tenancy\Http\Controllers\TenantConsoleController;
use App\Modules\Tenancy\Http\Controllers\TenantLogoController;
use App\Modules\Tenancy\Http\Controllers\UserConsoleController;
use Illuminate\Support\Facades\Route;

// The platform in a few figures, for the superadmin.
Route::get('admin/overview', PlatformOverviewController::class)
    ->middleware(['auth', 'verified'])
    ->name('overview.index');

// The platform's audit trail: read only, for the superadmin.
Route::get('admin/audit', [AuditConsoleController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('audit.index');
Route::get('admin/audit/companies', [AuditConsoleController::class, 'companies'])
    ->middleware(['auth', 'verified'])
    ->name('audit.companies');
Route::get('admin/audit/export', [AuditConsoleController::class, 'export'])
    ->middleware(['auth', 'verified'])
    ->name('audit.export');

// The platform's people, for the superadmin: help one back in, give or take away support. Never create a superadmin here.
Route::middleware(['auth', 'verified'])->prefix('admin/platform-users')->name('platform-users.')->where(['user' => '[0-9]{1,9}'])->group(function (): void {
    Route::get('/', [UserConsoleController::class, 'index'])->name('index');
    Route::post('{user}/password-reset', [UserConsoleController::class, 'sendReset'])->name('password-reset');
    Route::delete('{user}/two-factor', [UserConsoleController::class, 'removeTwoFactor'])->name('two-factor.destroy');
    Route::post('{user}/support', [UserConsoleController::class, 'grantSupport'])->name('support.store');
    Route::delete('{user}/support', [UserConsoleController::class, 'revokeSupport'])->name('support.destroy');
});

Route::get('admin/companies', [TenantConsoleController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('companies.index');

// The companies ⌘K finds by name in the console, for all of Humetría's staff.
Route::get('admin/companies/options', [TenantConsoleController::class, 'options'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->name('companies.options');

Route::post('admin/companies', [TenantConsoleController::class, 'store'])
    ->middleware(['auth', 'verified'])
    ->name('companies.store');

// What the superadmin does at once with the companies chosen in the list.
Route::post('admin/companies/account-manager', [CompanySelectionController::class, 'assignManager'])
    ->middleware(['auth', 'verified'])
    ->name('companies.account-manager');

Route::post('admin/companies/trial-extension', [CompanySelectionController::class, 'extendTrials'])
    ->middleware(['auth', 'verified'])
    ->name('companies.trial-extension');

// One company in the console with its modules: the staff reads them, the superadmin changes them.
Route::get('admin/companies/{tenant}', [CompanyModulesController::class, 'show'])
    ->middleware(['auth', 'verified'])
    ->name('companies.show');

Route::post('admin/companies/{tenant}/modules/grant', [CompanyModulesController::class, 'grant'])
    ->middleware(['auth', 'verified'])
    ->name('companies.modules.grant');

Route::post('admin/companies/{tenant}/modules/revoke', [CompanyModulesController::class, 'revoke'])
    ->middleware(['auth', 'verified'])
    ->name('companies.modules.revoke');

// The staff's internal notes about a company, and the superadmin's risk zone (suspend or archive, with the name typed).
Route::post('admin/companies/{tenant}/notes', [CompanyStaffController::class, 'storeNote'])
    ->middleware(['auth', 'verified'])
    ->name('companies.notes.store');

Route::post('admin/companies/{tenant}/risk', [CompanyStaffController::class, 'restrict'])
    ->middleware(['auth', 'verified'])
    ->name('companies.risk');

Route::put('admin/companies/{tenant}', [TenantConsoleController::class, 'update'])
    ->middleware(['auth', 'verified'])
    ->name('companies.update');

Route::post('admin/companies/{tenant}/logo', [TenantLogoController::class, 'update'])
    ->middleware(['auth', 'verified'])
    ->name('companies.logo.update');

Route::put('admin/companies/{tenant}/brand', [TenantLogoController::class, 'brand'])
    ->middleware(['auth', 'verified'])
    ->name('companies.brand.update');

Route::delete('admin/companies/{tenant}/logo-dark', [TenantLogoController::class, 'destroyDark'])
    ->middleware(['auth', 'verified'])
    ->name('companies.logo-dark.destroy');

Route::delete('admin/companies/{tenant}/logo', [TenantLogoController::class, 'destroy'])
    ->middleware(['auth', 'verified'])
    ->name('companies.logo.destroy');

Route::post('admin/companies/{tenant}/activate', [TenantConsoleController::class, 'activate'])
    ->middleware(['auth', 'verified'])
    ->name('companies.activate');

Route::post('admin/companies/{tenant}/restriction', [TenantConsoleController::class, 'restrict'])
    ->middleware(['auth', 'verified'])
    ->name('companies.restrict');

Route::post('admin/companies/{tenant}/reactivate', [TenantConsoleController::class, 'reactivate'])
    ->middleware(['auth', 'verified'])
    ->name('companies.reactivate');

Route::post('admin/companies/{tenant}/impersonate', ImpersonateOwnerController::class)
    ->middleware(['auth', 'verified'])
    ->name('companies.impersonate');

Route::post('admin/companies/{tenant}/invitations', [InvitationConsoleController::class, 'store'])
    ->middleware(['auth', 'verified'])
    ->name('companies.invitations.store');

Route::scopeBindings()->group(function (): void {
    Route::post('admin/companies/{tenant}/invitations/{invitation}/resend', [InvitationConsoleController::class, 'resend'])
        ->middleware(['auth', 'verified'])
        ->name('companies.invitations.resend');

    Route::delete('admin/companies/{tenant}/invitations/{invitation}', [InvitationConsoleController::class, 'cancel'])
        ->middleware(['auth', 'verified'])
        ->name('companies.invitations.cancel');
});

// Public: whoever was invited has no session yet; the single-use token in the URL is the credential.
Route::get('admin/invitations/{token}', [AcceptInvitationController::class, 'show'])
    ->middleware('throttle:invitation-views')
    ->name('invitations.show');

Route::post('admin/invitations/{token}', [AcceptInvitationController::class, 'accept'])
    ->middleware('throttle:invitation-attempts')
    ->name('invitations.accept');

// Public: whoever reads the address a company wants its replies at may have no account. The signature (7 days, bound to
// that address) is the credential; opening the link only asks, so a mail scanner that follows it confirms nothing.
Route::get('reply-to/{tenant}/confirm', [ReplyToController::class, 'show'])
    ->whereUuid('tenant')
    ->middleware(['signed', 'throttle:30,1'])
    ->name('reply-to.show');

Route::post('reply-to/{tenant}/confirm', [ReplyToController::class, 'confirm'])
    ->whereUuid('tenant')
    ->middleware(['signed', 'throttle:10,1'])
    ->name('reply-to.confirm');

// Signed in as someone else: Fortify's logout would lose the link, so this one comes back to it.
Route::post('admin/invitations/{token}/switch-account', [AcceptInvitationController::class, 'switchAccount'])
    ->middleware('auth')
    ->name('invitations.switch-account');
