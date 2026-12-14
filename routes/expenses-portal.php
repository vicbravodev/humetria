<?php

declare(strict_types=1);

// Required from routes/web.php: the expenses of a person in their pages (`/me/{slug}`), outside the company group. Every
// name starts with portal.expenses.

use App\Http\Middleware\RequirePortalTool;
use App\Modules\Expenses\Http\Controllers\PortalDraftsController;
use App\Modules\Expenses\Http\Controllers\PortalExpensesController;
use App\Modules\Expenses\Http\Controllers\PortalProofController;
use App\Modules\Expenses\Http\Controllers\PortalTeamController;
use App\Modules\Expenses\Http\Controllers\ReceiptsController;
use App\Modules\WorkerAccess\Http\Middleware\RequireWorkerSession;
use App\Modules\WorkerAccess\Http\Middleware\ResolveWorkerTenant;
use Illuminate\Support\Facades\Route;

// The company of the slug (a company without Gastos answers 404), then the person's session (a visitor goes to enter, and
// comes back here). A person whose center has Gastos off keeps what they asked for; only asking for something new is a 404
// (PortalVisitor, final ruling #1). Throttled per session and per address
// (portal-views and portal-actions). Asking for an advance takes a recent proof that it is the person (worker.proof).
Route::middleware([ResolveWorkerTenant::class, RequirePortalTool::class.':expenses', RequireWorkerSession::class])->prefix('me/{tenant:slug}/expenses')->group(function (): void {
    Route::get('/', [PortalExpensesController::class, 'show'])->middleware('throttle:portal-views')->name('portal.expenses.show');
    Route::post('requests', [PortalExpensesController::class, 'store'])->middleware(['throttle:portal-actions', 'worker.proof'])->name('portal.expenses.requests.store');
    // One of their requests; one that is not theirs is a 404.
    Route::get('requests/{request}', [PortalExpensesController::class, 'request'])->whereUuid('request')->middleware('throttle:portal-views')->name('portal.expenses.requests.show');
    // A receipt of one of their requests, to keep (ReceiptsController). Which one goes in the query (`?kind=pdf`): every
    // part of a person's address is a record's uuid (RouteSecurityTest).
    Route::get('requests/{request}/lines/{line}/file', [ReceiptsController::class, 'own'])->whereUuid(['request', 'line'])->middleware('throttle:portal-views')->name('portal.expenses.lines.file');
    // Proving an advance whose money was given (or saying nothing of it was spent), replacing or taking out a receipt accounting rejected, and cancelling: of
    // their own requests only (a 404 otherwise), each after a recent proof.
    Route::middleware(['throttle:portal-actions', 'worker.proof'])->whereUuid(['request', 'line'])->group(function (): void {
        Route::post('requests/{request}/lines', [PortalProofController::class, 'storeLine'])->name('portal.expenses.lines.store');
        Route::post('requests/{request}/lines/{line}/receipt', [PortalProofController::class, 'replaceReceipt'])->name('portal.expenses.lines.receipt');
        Route::post('requests/{request}/lines/{line}/remove', [PortalProofController::class, 'removeLine'])->name('portal.expenses.lines.remove');
        Route::post('requests/{request}/proof', [PortalProofController::class, 'submitProof'])->name('portal.expenses.requests.proof');
        Route::post('requests/{request}/nothing-spent', [PortalProofController::class, 'nothingSpent'])->name('portal.expenses.requests.nothing');
        Route::post('requests/{request}/cancel', [PortalProofController::class, 'cancel'])->name('portal.expenses.requests.cancel');
    });

    // What the person keeps to ask for later («Por enviar»): keeping, changing, its receipt, moving it to an advance whose
    // money was given, dropping it and asking for its reimbursement, each after a recent proof; only theirs (a 404
    // otherwise). Its photo or PDF opens from its row.
    Route::middleware(['throttle:portal-actions', 'worker.proof'])->whereUuid('pending')->group(function (): void {
        Route::post('pending', [PortalDraftsController::class, 'store'])->name('portal.expenses.pending.store');
        Route::post('pending/{pending}', [PortalDraftsController::class, 'update'])->name('portal.expenses.pending.update');
        Route::post('pending/{pending}/receipt', [PortalDraftsController::class, 'receipt'])->name('portal.expenses.pending.receipt');
        Route::post('pending/{pending}/move', [PortalDraftsController::class, 'move'])->name('portal.expenses.pending.move');
        Route::post('pending/{pending}/remove', [PortalDraftsController::class, 'remove'])->name('portal.expenses.pending.remove');
        Route::post('reimbursements', [PortalDraftsController::class, 'send'])->name('portal.expenses.reimbursements.store');
    });
    Route::get('pending/{pending}/file', [PortalDraftsController::class, 'file'])->whereUuid('pending')->middleware('throttle:portal-views')->name('portal.expenses.pending.file');

    // A manager answers the requests of their team that wait for them, whatever their own center, and downloads their
    // receipts: one that is not theirs to answer is a 404. Answering takes a recent proof.
    Route::get('team', [PortalTeamController::class, 'show'])->middleware('throttle:portal-views')->name('portal.expenses.team.show');
    Route::get('team/{request}/lines/{line}/file', [ReceiptsController::class, 'team'])->whereUuid(['request', 'line'])->middleware('throttle:portal-views')->name('portal.expenses.team.file');
    Route::post('team/{request}/approve', [PortalTeamController::class, 'approve'])->whereUuid('request')->middleware(['throttle:portal-actions', 'worker.proof'])->name('portal.expenses.team.approve');
    Route::post('team/{request}/reject', [PortalTeamController::class, 'reject'])->whereUuid('request')->middleware(['throttle:portal-actions', 'worker.proof'])->name('portal.expenses.team.reject');
});
