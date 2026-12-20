<?php

declare(strict_types=1);

use App\Modules\Sso\Http\Middleware\RequireSsoWhenEnforced;
use App\Modules\Tenancy\Http\Controllers\CompanyBrandController;
use App\Modules\Tenancy\Http\Controllers\CompanyChannelsController;
use App\Modules\Tenancy\Http\Controllers\GroupMinimumController;
use App\Modules\Tenancy\Http\Controllers\LegalDataController;
use App\Modules\Tenancy\Http\Controllers\MemberController;
use App\Modules\Tenancy\Http\Controllers\NoAccessController;
use App\Modules\Tenancy\Http\Controllers\Nom035DossierController;
use App\Modules\Tenancy\Http\Controllers\OnboardingController;
use App\Modules\Tenancy\Http\Controllers\PendingController;
use App\Modules\Tenancy\Http\Controllers\PlanController;
use App\Modules\Tenancy\Http\Controllers\RoleController;
use App\Modules\Tenancy\Http\Controllers\RouteController;
use App\Modules\Tenancy\Http\Controllers\SettingsToolsController;
use App\Modules\Tenancy\Http\Controllers\TenantDashboardController;
use App\Modules\Tenancy\Http\Controllers\ToolSettingsController;
use App\Modules\Tenancy\Http\Controllers\WorkCenterApplicabilityController;
use App\Modules\Tenancy\Http\Controllers\WorkCenterController;
use App\Modules\Tenancy\Http\Controllers\WorkCenterOptionsController;
use App\Modules\Tenancy\Http\Middleware\AnswerPendingCount;
use App\Modules\Tenancy\Http\Middleware\BlockSuspendedTenant;
use App\Modules\Tenancy\Http\Middleware\LimitToEnabledModules;
use App\Modules\Tenancy\Http\Middleware\LimitUnionToCompensation;
use App\Modules\Tenancy\Http\Middleware\RequireRoutePermission;
use App\Modules\Tenancy\Http\Middleware\ResolveTenant;
use App\Modules\Tenancy\Http\Requests\TenantRules;
use App\Modules\Tenancy\Support\ToolSettings;
use Illuminate\Support\Facades\Route;

// Included last from routes/web.php: admin/{tenant} must not shadow the fixed pages under /admin.
// A reserved word can never be a company, so it never matches: /admin/register stays a plain 404 for guests too.
$notReserved = '(?!(?:'.implode('|', array_map(preg_quote(...), TenantRules::RESERVED_SLUGS)).')$)[^/]+';

Route::middleware(['auth', 'verified', ResolveTenant::class, RequireSsoWhenEnforced::class, BlockSuspendedTenant::class, LimitUnionToCompensation::class, LimitToEnabledModules::class, RequireRoutePermission::class, AnswerPendingCount::class])->group(function () use ($notReserved): void {
    Route::get('admin/{tenant:slug}', TenantDashboardController::class)->where('tenant', $notReserved)->name('tenant.dashboard');
    // Where a person who may open nothing in the company lands, with whom to ask (StartRoute); it asks for no permission.
    Route::get('admin/{tenant:slug}/no-access', NoAccessController::class)->where('tenant', $notReserved)->name('tenant.no-access');
    // Pendientes: what waits for the person in every tool (spec 2026-11-29-menu-por-area); it asks each source, not a permission.
    Route::get('admin/{tenant:slug}/pending', PendingController::class)->where('tenant', $notReserved)->name('tenant.pending.index');

    Route::get('admin/{tenant:slug}/work-centers/options', WorkCenterOptionsController::class)->where('tenant', $notReserved)->name('tenant.work-centers.options');
    Route::get('admin/{tenant:slug}/work-centers', [WorkCenterController::class, 'index'])->where('tenant', $notReserved)->name('tenant.work-centers.index');
    Route::post('admin/{tenant:slug}/work-centers', [WorkCenterController::class, 'store'])->where('tenant', $notReserved)->name('tenant.work-centers.store');
    Route::put('admin/{tenant:slug}/work-centers/{workCenter}', [WorkCenterController::class, 'update'])->where('tenant', $notReserved)->whereUuid('workCenter')->name('tenant.work-centers.update');
    Route::post('admin/{tenant:slug}/work-centers/{workCenter}/archive', [WorkCenterController::class, 'archive'])->where('tenant', $notReserved)->whereUuid('workCenter')->name('tenant.work-centers.archive');
    // «¿Te aplica?» (rediseño v2, decisión A2): what NOM-035 and Ley Silla ask of a center, and the answers of one or more.
    Route::get('admin/{tenant:slug}/work-centers/{workCenter}/applies', [WorkCenterApplicabilityController::class, 'show'])->where('tenant', $notReserved)->whereUuid('workCenter')->name('tenant.work-centers.applies');
    // The route of one standard in one center: each goes to its own page (boards V2-Ruta-N035, V2-Ruta-N037 and V2-Ruta-Silla).
    Route::get('admin/{tenant:slug}/work-centers/{workCenter}/routes/{norm}', [RouteController::class, 'show'])->where('tenant', $notReserved)->whereUuid('workCenter')->whereIn('norm', ['nom035', 'nom037', 'seating'])->name('tenant.work-centers.route');
    // The NOM-035 route of a center (board V2-Ruta-N035, V3-AlDia once done) and «Si hoy llegara una inspección» (V3-Inspeccion),
    // under NOM-035 in the menu: NOM-035 spans several modules, so Tenancy puts it together from their contracts.
    Route::get('admin/{tenant:slug}/campaigns/centers/{workCenter}/route', [RouteController::class, 'nom035'])->where('tenant', $notReserved)->whereUuid('workCenter')->name('tenant.nom035.route');
    Route::get('admin/{tenant:slug}/campaigns/centers/{workCenter}/inspection', [RouteController::class, 'inspection'])->where('tenant', $notReserved)->whereUuid('workCenter')->name('tenant.nom035.inspection');
    // Its dossier, on screen and as its printed document: the six rows of the inspection with their evidence.
    Route::get('admin/{tenant:slug}/campaigns/centers/{workCenter}/dossier', Nom035DossierController::class)->where('tenant', $notReserved)->whereUuid('workCenter')->name('tenant.nom035.dossier');
    Route::get('admin/{tenant:slug}/campaigns/centers/{workCenter}/dossier/print', [Nom035DossierController::class, 'print'])->where('tenant', $notReserved)->whereUuid('workCenter')->name('tenant.nom035.dossier.print');
    // The first time of a company (board V3-Onboarding): two questions per center, and its routes.
    Route::get('admin/{tenant:slug}/work-centers/onboarding', [OnboardingController::class, 'show'])->where('tenant', $notReserved)->name('tenant.work-centers.onboarding');
    Route::put('admin/{tenant:slug}/work-centers/onboarding', [OnboardingController::class, 'update'])->where('tenant', $notReserved)->name('tenant.work-centers.onboarding.update');
    Route::put('admin/{tenant:slug}/work-centers/applicability', [WorkCenterApplicabilityController::class, 'update'])->where('tenant', $notReserved)->name('tenant.work-centers.applicability.update');
    Route::post('admin/{tenant:slug}/work-centers/{workCenter}/restore', [WorkCenterController::class, 'restore'])->where('tenant', $notReserved)->whereUuid('workCenter')->name('tenant.work-centers.restore');

    Route::get('admin/{tenant:slug}/members', [MemberController::class, 'index'])->where('tenant', $notReserved)->name('tenant.members.index');
    Route::get('admin/{tenant:slug}/members/invitations/create', [MemberController::class, 'create'])->where('tenant', $notReserved)->name('tenant.members.invitations.create');
    Route::post('admin/{tenant:slug}/members/invitations', [MemberController::class, 'invite'])->where('tenant', $notReserved)->name('tenant.members.invitations.store');
    Route::post('admin/{tenant:slug}/members/invitations/{invitation}/resend', [MemberController::class, 'resend'])->where('tenant', $notReserved)->whereUuid('invitation')->name('tenant.members.invitations.resend');
    Route::delete('admin/{tenant:slug}/members/invitations/{invitation}', [MemberController::class, 'cancel'])->where('tenant', $notReserved)->whereUuid('invitation')->name('tenant.members.invitations.cancel');
    Route::put('admin/{tenant:slug}/members/{member}', [MemberController::class, 'update'])->where('tenant', $notReserved)->where('member', '[0-9]{1,9}')->name('tenant.members.update');
    Route::delete('admin/{tenant:slug}/members/{member}', [MemberController::class, 'destroy'])->where('tenant', $notReserved)->where('member', '[0-9]{1,9}')->name('tenant.members.destroy');
    Route::get('admin/{tenant:slug}/members/{member}/permissions', [MemberController::class, 'permissions'])->where('tenant', $notReserved)->where('member', '[0-9]{1,9}')->name('tenant.members.permissions.edit');
    Route::put('admin/{tenant:slug}/members/{member}/permissions', [MemberController::class, 'updatePermissions'])->where('tenant', $notReserved)->where('member', '[0-9]{1,9}')->name('tenant.members.permissions.update');

    // «Roles y permisos»: the company's own roles, beside the templates. Only the owner; the staff working as one only reads.
    Route::get('admin/{tenant:slug}/roles', [RoleController::class, 'index'])->where('tenant', $notReserved)->name('tenant.roles.index');
    Route::get('admin/{tenant:slug}/roles/create', [RoleController::class, 'create'])->where('tenant', $notReserved)->name('tenant.roles.create');
    Route::post('admin/{tenant:slug}/roles', [RoleController::class, 'store'])->where('tenant', $notReserved)->name('tenant.roles.store');
    // Ids of nine digits at most: a longer one is no row, and answers 404 rather than a database error.
    Route::get('admin/{tenant:slug}/roles/{role}/edit', [RoleController::class, 'edit'])->where('tenant', $notReserved)->where('role', '[0-9]{1,9}')->name('tenant.roles.edit');
    Route::put('admin/{tenant:slug}/roles/{role}', [RoleController::class, 'update'])->where('tenant', $notReserved)->where('role', '[0-9]{1,9}')->name('tenant.roles.update');
    Route::delete('admin/{tenant:slug}/roles/{role}', [RoleController::class, 'destroy'])->where('tenant', $notReserved)->where('role', '[0-9]{1,9}')->name('tenant.roles.destroy');

    // «Plan y uso»: the owner's read-only page about the plan, the limits and the tools of the company.
    Route::get('admin/{tenant:slug}/plan', PlanController::class)->where('tenant', $notReserved)->name('tenant.plan');
    // «Configuración › Por herramienta»: the way into each tool's own settings.
    Route::get('admin/{tenant:slug}/settings/tools', SettingsToolsController::class)->where('tenant', $notReserved)->name('tenant.settings.tools');
    // The «Ajustes» of one tool, the last entry of its submenu: its settings pages, for whoever may see one of them.
    Route::get('admin/{tenant:slug}/settings/tools/{tool}', ToolSettingsController::class)->where('tenant', $notReserved)->whereIn('tool', array_keys(ToolSettings::PERMISSIONS))->name('tenant.tool-settings.show');
    Route::get('admin/{tenant:slug}/channels', [CompanyChannelsController::class, 'edit'])->where('tenant', $notReserved)->name('tenant.channels.edit');
    Route::put('admin/{tenant:slug}/channels', [CompanyChannelsController::class, 'update'])->where('tenant', $notReserved)->name('tenant.channels.update');
    Route::put('admin/{tenant:slug}/channels/notices', [CompanyChannelsController::class, 'updateNotices'])->where('tenant', $notReserved)->name('tenant.channels.notices.update');
    // «Privacidad de los resultados»: the owner's minimum of people per group (criterio C-23), for every anonymous tool.
    Route::get('admin/{tenant:slug}/privacy', [GroupMinimumController::class, 'edit'])->where('tenant', $notReserved)->name('tenant.privacy.edit');
    Route::put('admin/{tenant:slug}/privacy', [GroupMinimumController::class, 'update'])->where('tenant', $notReserved)->name('tenant.privacy.update');
    // «Datos legales»: the legal name, RFC and employer registration the record of the working day names (STPS, Cuarta II).
    Route::get('admin/{tenant:slug}/legal', [LegalDataController::class, 'edit'])->where('tenant', $notReserved)->name('tenant.legal.edit');
    Route::put('admin/{tenant:slug}/legal', [LegalDataController::class, 'update'])->where('tenant', $notReserved)->name('tenant.legal.update');

    // «Marca»: the owner's logo and accent (decision of 2026-11-29), for a company and for a union; basic brand in every plan.
    Route::get('admin/{tenant:slug}/brand', [CompanyBrandController::class, 'edit'])->where('tenant', $notReserved)->name('tenant.brand.edit');
    Route::put('admin/{tenant:slug}/brand/logos', [CompanyBrandController::class, 'logos'])->where('tenant', $notReserved)->name('tenant.brand.logos.update');
    Route::delete('admin/{tenant:slug}/brand/logo', [CompanyBrandController::class, 'destroyLogo'])->where('tenant', $notReserved)->name('tenant.brand.logo.destroy');
    Route::delete('admin/{tenant:slug}/brand/logo-dark', [CompanyBrandController::class, 'destroyDarkLogo'])->where('tenant', $notReserved)->name('tenant.brand.logo-dark.destroy');
    Route::put('admin/{tenant:slug}/brand/color', [CompanyBrandController::class, 'color'])->where('tenant', $notReserved)->name('tenant.brand.color.update');
    Route::put('admin/{tenant:slug}/brand/app', [CompanyBrandController::class, 'app'])->where('tenant', $notReserved)->name('tenant.brand.app.update');
    Route::put('admin/{tenant:slug}/brand/mail', [CompanyBrandController::class, 'mail'])->where('tenant', $notReserved)->name('tenant.brand.mail.update');
    Route::post('admin/{tenant:slug}/brand/reply-to/resend', [CompanyBrandController::class, 'resendReplyTo'])->where('tenant', $notReserved)->middleware('throttle:6,1')->name('tenant.brand.reply-to.resend');
    Route::delete('admin/{tenant:slug}/brand/app-icon', [CompanyBrandController::class, 'destroyAppIcon'])->where('tenant', $notReserved)->name('tenant.brand.app-icon.destroy');

    require __DIR__.'/organization.php';
    require __DIR__.'/campaigns.php';
    require __DIR__.'/telework.php';
    require __DIR__.'/seating.php';
    require __DIR__.'/attendance.php';
    require __DIR__.'/worker-access-panel.php';
    require __DIR__.'/leave.php';
    require __DIR__.'/engagement.php';
    require __DIR__.'/surveys.php';
    require __DIR__.'/compensation.php';
    require __DIR__.'/expenses.php';
    require __DIR__.'/recruitment.php';
    require __DIR__.'/onboarding.php';
    require __DIR__.'/complaints.php';
    require __DIR__.'/results.php';
    require __DIR__.'/interventions.php';
    require __DIR__.'/disclosure.php';
    require __DIR__.'/first_steps.php';
    require __DIR__.'/sso-panel.php';
    require __DIR__.'/assistant.php';
    require __DIR__.'/signatures.php';
});
