<?php

declare(strict_types=1);

// Required from bootstrap/app.php with the API of the app (routes/worker-api.php), outside the `web` group: «Mi ingreso» in the
// app (contract docs/api/jornada.md §5). No session, cookies nor forgery token: the company from the slug (one without Ingreso
// answers 404), the person from the phone's session (`worker.app`), and a recent proof (RequireAppProof): every route here holds
// their documents and their data, as in the portal. Every name starts with onboarding.app.

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\RequirePortalTool;
use App\Modules\Onboarding\Http\Controllers\AppOnboardingController;
use App\Modules\WorkerAccess\Http\Middleware\RequireAppProof;
use App\Modules\WorkerAccess\Http\Middleware\ResolveWorkerTenant;
use Illuminate\Support\Facades\Route;

Route::prefix('api/worker/v1/companies/{tenant:slug}/onboarding')->name('onboarding.app.')
    ->middleware([AssignRequestId::class, 'worker.app.version', 'throttle:worker-api-session', ResolveWorkerTenant::class, RequirePortalTool::class.':onboarding', 'worker.app', RequireAppProof::class])
    ->group(function (): void {
        Route::get('/', [AppOnboardingController::class, 'show'])->name('show');
        Route::post('documents/{document}', [AppOnboardingController::class, 'upload'])->whereUuid('document')->name('documents.store');
        Route::put('data', [AppOnboardingController::class, 'update'])->name('data.update');
    });
