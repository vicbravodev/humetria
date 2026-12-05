<?php

declare(strict_types=1);

use App\Modules\Signatures\Http\Controllers\PortalSignController;
use App\Modules\Signatures\Http\Middleware\RequireProofWhereModuleDoes;
use App\Modules\WorkerAccess\Http\Middleware\RequireWorkerSession;
use App\Modules\WorkerAccess\Http\Middleware\ResolveWorkerTenant;
use Illuminate\Support\Facades\Route;

// Required from routes/web.php: the person's signatures in their pages (`/me/{slug}/...`). The company of the slug, then their
// session (a visitor goes to enter, and comes back here). The document goes in the query (`?kind=…&reference=…`), never in the
// path: an address of the person carries no free value (RouteSecurityTest). An acta is the person's own: anybody else's is a 404.
// Reading a document, or its acta, takes the recent proof its module's own page takes (RequireProofWhereModuleDoes: Ley Silla's
// result, the contract); signing takes none, the key is the proof.
Route::middleware([ResolveWorkerTenant::class, RequireWorkerSession::class])->prefix('me/{tenant:slug}')->group(function (): void {
    Route::get('sign', [PortalSignController::class, 'show'])->middleware(['throttle:portal-views', RequireProofWhereModuleDoes::class])->name('signatures.portal.show');
    Route::post('sign/options', [PortalSignController::class, 'options'])->middleware('throttle:portal-actions')->name('signatures.portal.options');
    Route::post('sign', [PortalSignController::class, 'store'])->middleware('throttle:portal-actions')->name('signatures.portal.store');
    Route::get('actas/{acta}/print', [PortalSignController::class, 'print'])->whereUuid('acta')->middleware(['throttle:portal-views', RequireProofWhereModuleDoes::class])->name('signatures.portal.print');
});
