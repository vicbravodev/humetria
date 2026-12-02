<?php

declare(strict_types=1);

// Required from routes/web.php: «Mis avisos» in the person's pages (`/me/{slug}`), outside the company group: the notice topics
// the person turns off on WhatsApp. Every name starts with portal.notice-preferences (portal.notices is Telework's).

use App\Modules\WorkerAccess\Http\Controllers\NoticePreferencesController;
use App\Modules\WorkerAccess\Http\Middleware\RequireWorkerSession;
use App\Modules\WorkerAccess\Http\Middleware\ResolveWorkerTenant;
use Illuminate\Support\Facades\Route;

// The company of the slug, then the person's session (a visitor goes to enter, and comes back here). Reading shows only their
// own choices; saving takes a recent proof that it is the person (worker.proof). Throttled per session and per address.
Route::middleware([ResolveWorkerTenant::class, RequireWorkerSession::class])->prefix('me/{tenant:slug}/notices')->group(function (): void {
    Route::get('/', [NoticePreferencesController::class, 'show'])->middleware('throttle:portal-views')->name('portal.notice-preferences.show');
    Route::put('/', [NoticePreferencesController::class, 'update'])->middleware(['throttle:portal-actions', 'worker.proof'])->name('portal.notice-preferences.update');
});
