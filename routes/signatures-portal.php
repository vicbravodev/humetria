<?php

declare(strict_types=1);

use App\Modules\Signatures\Http\Controllers\PortalSignController;
use App\Modules\WorkerAccess\Http\Middleware\RequireWorkerSession;
use App\Modules\WorkerAccess\Http\Middleware\ResolveWorkerTenant;
use Illuminate\Support\Facades\Route;

// Required from routes/web.php: the person's signatures in their pages (`/me/{slug}/...`). The company of the slug, then their
// session (a visitor goes to enter, and comes back here). An acta is the person's own: anybody else's is a 404.
Route::middleware([ResolveWorkerTenant::class, RequireWorkerSession::class])->prefix('me/{tenant:slug}')->group(function (): void {
    Route::get('actas/{acta}/print', [PortalSignController::class, 'print'])->whereUuid('acta')->middleware('throttle:portal-views')->name('signatures.portal.print');
});
