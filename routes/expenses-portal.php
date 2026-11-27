<?php

declare(strict_types=1);

// Required from routes/web.php: the expenses of a person in their pages (`/me/{slug}`), outside the company group. Every
// name starts with portal.expenses.

use App\Http\Middleware\RequirePortalTool;
use App\Modules\Expenses\Http\Controllers\PortalExpensesController;
use App\Modules\WorkerAccess\Http\Middleware\RequireWorkerSession;
use App\Modules\WorkerAccess\Http\Middleware\ResolveWorkerTenant;
use Illuminate\Support\Facades\Route;

// The company of the slug (a company without Gastos answers 404), then the person's session (a visitor goes to enter, and
// comes back here); a person whose center has Gastos off is a 404 too (PortalVisitor). Throttled per session and per address
// (portal-views and portal-actions). Asking for an advance takes a recent proof that it is the person (worker.proof).
Route::middleware([ResolveWorkerTenant::class, RequirePortalTool::class.':expenses', RequireWorkerSession::class])->prefix('me/{tenant:slug}/expenses')->group(function (): void {
    Route::get('/', [PortalExpensesController::class, 'show'])->middleware('throttle:portal-views')->name('portal.expenses.show');
    Route::post('requests', [PortalExpensesController::class, 'store'])->middleware(['throttle:portal-actions', 'worker.proof'])->name('portal.expenses.requests.store');
    // One of their requests; one that is not theirs is a 404.
    Route::get('requests/{request}', [PortalExpensesController::class, 'request'])->whereUuid('request')->middleware('throttle:portal-views')->name('portal.expenses.requests.show');
});
