<?php

declare(strict_types=1);

// Required from routes/web.php: «Mi ingreso» in the person's pages (`/me/{slug}/onboarding`, design §7), every name starting
// with portal.onboarding.

use App\Http\Middleware\RequirePortalTool;
use App\Modules\Onboarding\Http\Controllers\Portal\ContractAcknowledgementController;
use App\Modules\Onboarding\Http\Controllers\Portal\MyOnboardingController;
use App\Modules\WorkerAccess\Http\Middleware\RequireWorkerSession;
use App\Modules\WorkerAccess\Http\Middleware\ResolveWorkerTenant;
use Illuminate\Support\Facades\Route;

// The company of the slug (one without Ingreso answers 404), the person's session (a visitor goes to enter, and comes back
// here), and a recent proof that it is them (worker.proof): every page and form here holds their documents and their data.
Route::middleware([ResolveWorkerTenant::class, RequirePortalTool::class.':onboarding', RequireWorkerSession::class, 'worker.proof'])->prefix('me/{tenant:slug}/onboarding')->group(function (): void {
    Route::get('/', [MyOnboardingController::class, 'show'])->middleware('throttle:portal-views')->name('portal.onboarding.show');
    Route::post('documents/{document}', [MyOnboardingController::class, 'upload'])->whereUuid('document')->middleware('throttle:portal-actions')->name('portal.onboarding.documents.store');
    Route::put('data', [MyOnboardingController::class, 'update'])->middleware('throttle:portal-actions')->name('portal.onboarding.data.update');
});

// The acknowledgement of the contract, in JSON: a challenge for the person's file and its signature with their key. The
// signature is of a key of theirs, so it is itself the proof that it is them (no worker.proof: reading a contract may take
// longer than a proof lasts).
Route::middleware([ResolveWorkerTenant::class, RequirePortalTool::class.':onboarding', RequireWorkerSession::class])->prefix('me/{tenant:slug}/onboarding')->group(function (): void {
    Route::post('contract/options', [ContractAcknowledgementController::class, 'options'])->middleware('throttle:portal-actions')->name('portal.onboarding.contract.options');
    Route::post('contract', [ContractAcknowledgementController::class, 'store'])->middleware('throttle:portal-actions')->name('portal.onboarding.contract.acknowledge');
});
