<?php

declare(strict_types=1);

use App\Http\Middleware\AssignRequestId;
use App\Modules\WorkerAccess\Http\Controllers\Api\AppLinksController;
use App\Modules\WorkerAccess\Http\Controllers\Api\DeviceController;
use App\Modules\WorkerAccess\Http\Controllers\Api\HomeController;
use App\Modules\WorkerAccess\Http\Controllers\Api\InvitationController;
use App\Modules\WorkerAccess\Http\Controllers\Api\NoticesController;
use App\Modules\WorkerAccess\Http\Controllers\Api\RegistrationController;
use App\Modules\WorkerAccess\Http\Controllers\Api\SessionController;
use App\Modules\WorkerAccess\Http\Middleware\RequireAppProof;
use App\Modules\WorkerAccess\Http\Middleware\RequireAppSession;
use App\Modules\WorkerAccess\Http\Middleware\RequireAppVersion;
use App\Modules\WorkerAccess\Http\Middleware\ResolveWorkerTenant;
use Illuminate\Support\Facades\Route;

/*
| The API of the app of the person who works (contract docs/api/registro-e-inicio.md). No `web` group: no session, no cookies,
| no forgery token. The invitation and the keys travel in the body; the session, in the Authorization header.
*/
Route::prefix('api/worker/v1')->name('worker.api.')->middleware([AssignRequestId::class, RequireAppVersion::class])->group(function (): void {
    Route::post('invitations/preview', [InvitationController::class, 'preview'])->middleware('throttle:worker-api-invitation')->name('invitations.preview');
    Route::post('registrations', [RegistrationController::class, 'store'])->middleware('throttle:worker-api-invitation')->name('registrations.store');

    Route::prefix('companies/{tenant:slug}')->group(function (): void {
        Route::middleware(['throttle:worker-api-enter', ResolveWorkerTenant::class])->group(function (): void {
            Route::post('sessions/challenge', [SessionController::class, 'challenge'])->name('sessions.challenge');
            Route::post('sessions', [SessionController::class, 'store'])->name('sessions.store');
        });

        Route::middleware(['throttle:worker-api-session', ResolveWorkerTenant::class, RequireAppSession::class])->group(function (): void {
            Route::get('home', HomeController::class)->name('home');
            Route::delete('session', [SessionController::class, 'destroy'])->name('session.destroy');
            Route::delete('device', [DeviceController::class, 'destroy'])->middleware(RequireAppProof::class)->name('device.destroy');
            Route::get('notices', [NoticesController::class, 'show'])->name('notices.show');
            Route::put('notices', [NoticesController::class, 'update'])->middleware(RequireAppProof::class)->name('notices.update');
        });
    });
});

// Which installed app opens the invitation's links instead of the browser (iOS and Android read them at the site's root).
Route::get('.well-known/apple-app-site-association', [AppLinksController::class, 'apple'])->name('worker.app-links.apple');
Route::get('.well-known/assetlinks.json', [AppLinksController::class, 'android'])->name('worker.app-links.android');
