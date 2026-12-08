<?php

declare(strict_types=1);

// Required from bootstrap/app.php with the API of the app (routes/worker-api.php), outside the `web` group: the person signs a
// document in the app with the phone of the session (contract docs/api/jornada.md §5.3). The document goes in the query or the
// body, never in the path. Reading it takes a recent proof (it holds their data, as the contract does); signing takes none, the
// phone's signature is the proof. Every name starts with signatures.app.

use App\Http\Middleware\AssignRequestId;
use App\Modules\Signatures\Http\Controllers\AppActasController;
use App\Modules\Signatures\Http\Controllers\AppSignController;
use App\Modules\WorkerAccess\Http\Middleware\RequireAppProof;
use App\Modules\WorkerAccess\Http\Middleware\ResolveWorkerTenant;
use Illuminate\Support\Facades\Route;

Route::prefix('api/worker/v1/companies/{tenant:slug}/sign')->name('signatures.app.')
    ->middleware([AssignRequestId::class, 'worker.app.version', 'throttle:worker-api-session', ResolveWorkerTenant::class, 'worker.app'])
    ->group(function (): void {
        Route::get('/', [AppSignController::class, 'show'])->middleware(RequireAppProof::class)->name('show');
        Route::post('challenge', [AppSignController::class, 'challenge'])->name('challenge');
        Route::post('/', [AppSignController::class, 'store'])->name('store');
    });

// «Mis firmas» (contract docs/api/firmas.md §2): the person's actas; the printed one, with its text, takes a recent proof, as the
// portal's does where the module asks it.
Route::prefix('api/worker/v1/companies/{tenant:slug}/signatures')->name('signatures.app.actas.')
    ->middleware([AssignRequestId::class, 'worker.app.version', 'throttle:worker-api-session', ResolveWorkerTenant::class, 'worker.app'])
    ->group(function (): void {
        Route::get('/', [AppActasController::class, 'index'])->name('index');
        Route::get('{acta}/print', [AppActasController::class, 'print'])->whereUuid('acta')->middleware(RequireAppProof::class)->name('print');
    });
