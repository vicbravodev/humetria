<?php

declare(strict_types=1);

// Required from routes/web.php: «Contratación» in the person's pages (`/me/{slug}/hiring`), for a boss RH marked as hiring
// manager (design §6.4), every name starting with portal.hiring; and «Vacantes internas» (`/me/{slug}/jobs`, design §5.1), for
// everyone, every name starting with portal.internal-jobs.

use App\Http\Middleware\RequirePortalTool;
use App\Modules\Recruitment\Http\Controllers\Portal\HiringController;
use App\Modules\Recruitment\Http\Controllers\Portal\InternalVacanciesController;
use App\Modules\Recruitment\Http\Middleware\RequireHiringManager;
use App\Modules\WorkerAccess\Http\Middleware\RequireWorkerSession;
use App\Modules\WorkerAccess\Http\Middleware\ResolveWorkerTenant;
use Illuminate\Support\Facades\Route;

// The company of the slug (one without Reclutamiento answers 404), the person's session (a visitor goes to enter, and comes
// back here), then the mark of hiring manager (without it, 404). Their start of «Contratación» shows counts only; whatever
// shows a candidate, and whatever is sent, takes a recent proof that it is the person (worker.proof). There is no route to
// move, reject or offer: that is RH's, in the panel.
Route::middleware([ResolveWorkerTenant::class, RequirePortalTool::class.':recruitment', RequireWorkerSession::class, RequireHiringManager::class])->prefix('me/{tenant:slug}/hiring')->group(function (): void {
    Route::get('/', [HiringController::class, 'show'])->middleware('throttle:portal-views')->name('portal.hiring.show');

    // Their requisitions: ask for one, send one again after RH asked for a change, take one back while it waits.
    Route::post('requisitions', [HiringController::class, 'storeRequisition'])->middleware(['throttle:portal-actions', 'worker.proof'])->name('portal.hiring.requisitions.store');
    Route::put('requisitions/{requisition}', [HiringController::class, 'updateRequisition'])->whereUuid('requisition')->middleware(['throttle:portal-actions', 'worker.proof'])->name('portal.hiring.requisitions.update');
    Route::post('requisitions/{requisition}/withdraw', [HiringController::class, 'withdrawRequisition'])->whereUuid('requisition')->middleware(['throttle:portal-actions', 'worker.proof'])->name('portal.hiring.requisitions.withdraw');

    // The candidates of their vacancies (hiring manager or interviewer): the list, one candidate, their CV, their scorecard.
    Route::get('vacancies/{vacancy}', [HiringController::class, 'vacancy'])->whereUuid('vacancy')->middleware(['throttle:portal-views', 'worker.proof'])->name('portal.hiring.vacancies.show');
    Route::get('applications/{application}', [HiringController::class, 'application'])->whereUuid('application')->middleware(['throttle:portal-views', 'worker.proof'])->name('portal.hiring.applications.show');
    Route::get('applications/{application}/cv', [HiringController::class, 'cv'])->whereUuid('application')->middleware(['throttle:portal-views', 'worker.proof'])->name('portal.hiring.applications.cv');
    Route::post('interviews/{interview}/scorecard', [HiringController::class, 'scorecard'])->whereUuid('interview')->middleware(['throttle:portal-actions', 'worker.proof'])->name('portal.hiring.scorecards.store');
});

// The open vacancies for the company's own people take no proof; the person's applications and how each stands, and
// applying, do (worker.proof).
Route::middleware([ResolveWorkerTenant::class, RequirePortalTool::class.':recruitment', RequireWorkerSession::class])->prefix('me/{tenant:slug}/jobs')->group(function (): void {
    Route::get('/', [InternalVacanciesController::class, 'index'])->middleware('throttle:portal-views')->name('portal.internal-jobs.index');
    Route::get('mine', [InternalVacanciesController::class, 'mine'])->middleware(['throttle:portal-views', 'worker.proof'])->name('portal.internal-jobs.mine');
    Route::post('{vacancy}/apply', [InternalVacanciesController::class, 'apply'])->whereUuid('vacancy')->middleware(['throttle:portal-actions', 'worker.proof'])->name('portal.internal-jobs.apply');
});
