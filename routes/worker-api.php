<?php

declare(strict_types=1);

use App\Http\Middleware\AssignRequestId;
use App\Modules\WorkerAccess\Http\Controllers\Api\InvitationController;
use App\Modules\WorkerAccess\Http\Controllers\Api\RegistrationController;
use App\Modules\WorkerAccess\Http\Middleware\RequireAppVersion;
use Illuminate\Support\Facades\Route;

/*
| The API of the app of the person who works (contract docs/api/registro-e-inicio.md). No `web` group: no session, no cookies,
| no forgery token. The invitation and the keys travel in the body; the session, in the Authorization header.
*/
Route::prefix('api/worker/v1')->name('worker.api.')->middleware([AssignRequestId::class, RequireAppVersion::class])->group(function (): void {
    Route::post('invitations/preview', [InvitationController::class, 'preview'])->middleware('throttle:worker-api-invitation')->name('invitations.preview');
    Route::post('registrations', [RegistrationController::class, 'store'])->middleware('throttle:worker-api-invitation')->name('registrations.store');
});
