<?php

declare(strict_types=1);

// Required from bootstrap/app.php with the API of the app (routes/worker-api.php), outside the `web` group: the notices of the
// installed app (contract docs/api/avisos.md). No session, cookies nor forgery token: the company from the slug, the person and
// the phone from the app's session (`worker.app`). Every name starts with notifications.app.

use App\Http\Middleware\AssignRequestId;
use App\Modules\Notifications\Http\Controllers\AppPushController;
use App\Modules\WorkerAccess\Http\Middleware\ResolveWorkerTenant;
use Illuminate\Support\Facades\Route;

Route::prefix('api/worker/v1/companies/{tenant:slug}/push')->name('notifications.app.push.')
    ->middleware([AssignRequestId::class, 'worker.app.version', 'throttle:worker-api-session', ResolveWorkerTenant::class, 'worker.app'])
    ->group(function (): void {
        Route::put('/', [AppPushController::class, 'store'])->name('store');
        Route::delete('/', [AppPushController::class, 'destroy'])->name('destroy');
    });
