<?php

declare(strict_types=1);

// Required from routes/company.php, inside the company group: these routes live under /admin/{tenant}/onboarding.
// Every name starts with tenant.onboarding.

use App\Modules\Onboarding\Http\Controllers\ContractController;
use App\Modules\Onboarding\Http\Controllers\DocumentController;
use App\Modules\Onboarding\Http\Controllers\FileController;
use App\Modules\Onboarding\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

/** @var string $notReserved */
// «Ingresos»: the files, for whoever sees onboarding; opening one by hand (a person who joined without a center) for whoever
// reviews the documents.
Route::get('admin/{tenant:slug}/onboarding', [FileController::class, 'index'])->where('tenant', $notReserved)->name('tenant.onboarding.index');
Route::get('admin/{tenant:slug}/onboarding/employees', [FileController::class, 'employees'])->where('tenant', $notReserved)->name('tenant.onboarding.employees');
Route::post('admin/{tenant:slug}/onboarding/files', [FileController::class, 'store'])->where('tenant', $notReserved)->name('tenant.onboarding.files.store');
Route::get('admin/{tenant:slug}/onboarding/files/{file}', [FileController::class, 'show'])->where('tenant', $notReserved)->whereUuid('file')->name('tenant.onboarding.files.show');

// A document of a file: opening it (audited) and reviewing it, for whoever reviews the documents.
Route::get('admin/{tenant:slug}/onboarding/documents/{document}/file', [DocumentController::class, 'file'])->where('tenant', $notReserved)->whereUuid('document')->name('tenant.onboarding.documents.file');
Route::post('admin/{tenant:slug}/onboarding/documents/{document}/accept', [DocumentController::class, 'accept'])->where('tenant', $notReserved)->whereUuid('document')->name('tenant.onboarding.documents.accept');
Route::post('admin/{tenant:slug}/onboarding/documents/{document}/reject', [DocumentController::class, 'reject'])->where('tenant', $notReserved)->whereUuid('document')->name('tenant.onboarding.documents.reject');
// The CURP read from the PDF of the «CURP» document, saved as the person's.
Route::post('admin/{tenant:slug}/onboarding/documents/{document}/curp', [DocumentController::class, 'useCurp'])->where('tenant', $notReserved)->whereUuid('document')->name('tenant.onboarding.documents.curp');

// A file's contract of art. 25 LFT: to print once it has its ten fractions, and what RH writes on it, for whoever reviews the
// documents (it holds the person's CURP, RFC and address).
Route::get('admin/{tenant:slug}/onboarding/files/{file}/contract', [ContractController::class, 'show'])->where('tenant', $notReserved)->whereUuid('file')->name('tenant.onboarding.contract.show');
Route::get('admin/{tenant:slug}/onboarding/files/{file}/contract/print', [ContractController::class, 'print'])->where('tenant', $notReserved)->whereUuid('file')->name('tenant.onboarding.contract.print');
Route::put('admin/{tenant:slug}/onboarding/files/{file}/contract', [ContractController::class, 'update'])->where('tenant', $notReserved)->whereUuid('file')->name('tenant.onboarding.contract.update');
Route::post('admin/{tenant:slug}/onboarding/files/{file}/contract/request', [ContractController::class, 'request'])->where('tenant', $notReserved)->whereUuid('file')->name('tenant.onboarding.contract.request');

// The catalog of documents: read by whoever sees onboarding, changed by whoever configures it.
Route::get('admin/{tenant:slug}/onboarding/settings', [SettingsController::class, 'show'])->where('tenant', $notReserved)->name('tenant.onboarding.settings.show');
Route::post('admin/{tenant:slug}/onboarding/settings/requirements', [SettingsController::class, 'store'])->where('tenant', $notReserved)->name('tenant.onboarding.settings.requirements.store');
Route::put('admin/{tenant:slug}/onboarding/settings/requirements/{requirement}', [SettingsController::class, 'update'])->where('tenant', $notReserved)->whereUuid('requirement')->name('tenant.onboarding.settings.requirements.update');
