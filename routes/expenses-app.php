<?php

declare(strict_types=1);

// Required from bootstrap/app.php with the API of the app (routes/worker-api.php), outside the `web` group: «Gastos» in the
// app (contract docs/api/gastos.md). No session, cookies nor forgery token: the company from the slug (a company without
// Gastos answers 404), the person from the phone's session (`worker.app`). Every name starts with expenses.app.

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\RequirePortalTool;
use App\Modules\Expenses\Http\Controllers\AppAdvancesController;
use App\Modules\Expenses\Http\Controllers\AppDraftsController;
use App\Modules\Expenses\Http\Controllers\AppExpensesController;
use App\Modules\WorkerAccess\Http\Middleware\RequireAppProof;
use App\Modules\WorkerAccess\Http\Middleware\ResolveWorkerTenant;
use Illuminate\Support\Facades\Route;

Route::prefix('api/worker/v1/companies/{tenant:slug}/expenses')->name('expenses.app.')
    ->middleware([AssignRequestId::class, 'worker.app.version', 'throttle:worker-api-session', ResolveWorkerTenant::class, RequirePortalTool::class.':expenses', 'worker.app'])
    ->group(function (): void {
        Route::get('/', [AppExpensesController::class, 'show'])->name('show');
        // One of their requests; one that is not theirs does not exist.
        Route::get('requests/{request}', [AppExpensesController::class, 'request'])->whereUuid('request')->name('requests.show');
        // What the person keeps to ask for later («Por enviar»): only the session, the phone asked for the face before; an
        // expense that waited without signal may come hours after it.
        Route::post('pending', [AppDraftsController::class, 'store'])->name('pending.store');
        Route::post('invoices/read', [AppDraftsController::class, 'read'])->name('invoices.read');
        Route::post('pending/{draft}', [AppDraftsController::class, 'update'])->whereUuid('draft')->name('pending.update');
        Route::post('pending/{draft}/receipt', [AppDraftsController::class, 'receipt'])->whereUuid('draft')->name('pending.receipt');
        Route::get('pending/{draft}/file', [AppDraftsController::class, 'file'])->whereUuid('draft')->name('pending.file');
        Route::post('pending/{draft}/delete', [AppDraftsController::class, 'destroy'])->whereUuid('draft')->name('pending.destroy');
        // What was spent of an advance, as it is spent: the same as what the person keeps, with or without its receipt.
        Route::post('requests/{request}/lines', [AppAdvancesController::class, 'storeLine'])->whereUuid('request')->name('requests.lines.store');
        Route::get('requests/{request}/lines/{line}/file', [AppExpensesController::class, 'lineFile'])->whereUuid(['request', 'line'])->name('requests.lines.file');
        // What asks for money, or moves it, takes a recent proof that it is the person (RequireAppProof), as in the portal.
        Route::post('requests', [AppExpensesController::class, 'store'])->middleware(RequireAppProof::class)->name('requests.store');
        Route::post('advances', [AppAdvancesController::class, 'store'])->middleware(RequireAppProof::class)->name('advances.store');
        Route::post('requests/{request}/proof', [AppAdvancesController::class, 'submitProof'])->whereUuid('request')->middleware(RequireAppProof::class)->name('requests.proof');
        Route::post('requests/{request}/nothing-spent', [AppAdvancesController::class, 'nothingSpent'])->whereUuid('request')->middleware(RequireAppProof::class)->name('requests.nothing');
        Route::post('requests/{request}/cancel', [AppExpensesController::class, 'cancel'])->whereUuid('request')->middleware(RequireAppProof::class)->name('requests.cancel');
        Route::post('requests/{request}/lines/{line}/receipt', [AppExpensesController::class, 'lineReceipt'])->whereUuid(['request', 'line'])->middleware(RequireAppProof::class)->name('requests.lines.receipt');
        Route::post('requests/{request}/lines/{line}/remove', [AppExpensesController::class, 'removeLine'])->whereUuid(['request', 'line'])->middleware(RequireAppProof::class)->name('requests.lines.remove');
        Route::post('pending/{draft}/move', [AppDraftsController::class, 'move'])->whereUuid('draft')->middleware(RequireAppProof::class)->name('pending.move');
    });
