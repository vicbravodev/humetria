<?php

declare(strict_types=1);

// Required from bootstrap/app.php with the API of the app (routes/worker-api.php), outside the `web` group: «Vacaciones» in the
// app (contract docs/api/jornada.md §3). No session, cookies nor forgery token: the company from the slug (a company without
// Vacaciones answers 404), the person from the phone's session (`worker.app`). Asking for days and cancelling take a recent
// proof (RequireAppProof), as in the portal. Every name starts with leave.app.

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\RequirePortalTool;
use App\Modules\Leave\Http\Controllers\AppVacationsController;
use App\Modules\WorkerAccess\Http\Middleware\RequireAppProof;
use App\Modules\WorkerAccess\Http\Middleware\ResolveWorkerTenant;
use Illuminate\Support\Facades\Route;

Route::prefix('api/worker/v1/companies/{tenant:slug}/vacations')->name('leave.app.')
    ->middleware([AssignRequestId::class, 'worker.app.version', 'throttle:worker-api-session', ResolveWorkerTenant::class, RequirePortalTool::class.':vacations', 'worker.app'])
    ->group(function (): void {
        Route::get('/', [AppVacationsController::class, 'show'])->name('show');
        Route::post('preview', [AppVacationsController::class, 'preview'])->name('preview');
        Route::post('requests', [AppVacationsController::class, 'store'])->middleware(RequireAppProof::class)->name('requests.store');
        Route::post('requests/{request}/cancel', [AppVacationsController::class, 'cancel'])->whereUuid('request')->middleware(RequireAppProof::class)->name('requests.cancel');
    });
