<?php

declare(strict_types=1);

// Required from routes/company.php, inside the company group: the panel of Encuestas, under /admin/{tenant}/surveys. Every
// name starts with tenant.surveys. Only a company with the custom_surveys module (ModuleRoutes).

use App\Modules\Surveys\Http\Controllers\BuilderController;
use App\Modules\Surveys\Http\Controllers\ShareController;
use App\Modules\Surveys\Http\Controllers\SurveyController;
use Illuminate\Support\Facades\Route;

/** @var string $notReserved */
Route::get('admin/{tenant:slug}/surveys', [SurveyController::class, 'index'])->where('tenant', $notReserved)->name('tenant.surveys.index');
Route::get('admin/{tenant:slug}/surveys/{survey}', [SurveyController::class, 'show'])->where('tenant', $notReserved)->whereUuid('survey')->name('tenant.surveys.show');
Route::post('admin/{tenant:slug}/surveys', [SurveyController::class, 'store'])->where('tenant', $notReserved)->name('tenant.surveys.store');
Route::get('admin/{tenant:slug}/surveys/{survey}/builder/{version}', [BuilderController::class, 'show'])->where('tenant', $notReserved)->whereUuid(['survey', 'version'])->name('tenant.surveys.builder');
Route::put('admin/{tenant:slug}/surveys/{survey}/builder/{version}', [BuilderController::class, 'save'])->where('tenant', $notReserved)->whereUuid(['survey', 'version'])->name('tenant.surveys.builder.save');
Route::post('admin/{tenant:slug}/surveys/{survey}/versions', [BuilderController::class, 'startVersion'])->where('tenant', $notReserved)->whereUuid('survey')->name('tenant.surveys.versions.store');
Route::post('admin/{tenant:slug}/surveys/{survey}/duplicate', [SurveyController::class, 'duplicate'])->where('tenant', $notReserved)->whereUuid('survey')->name('tenant.surveys.duplicate');
Route::put('admin/{tenant:slug}/surveys/{survey}/mode', [SurveyController::class, 'mode'])->where('tenant', $notReserved)->whereUuid('survey')->name('tenant.surveys.mode');
Route::get('admin/{tenant:slug}/surveys/{survey}/shares/options', [ShareController::class, 'options'])->where('tenant', $notReserved)->whereUuid('survey')->name('tenant.surveys.shares.options');
Route::post('admin/{tenant:slug}/surveys/{survey}/shares', [ShareController::class, 'store'])->where('tenant', $notReserved)->whereUuid('survey')->name('tenant.surveys.shares.store');
Route::delete('admin/{tenant:slug}/surveys/{survey}/shares/{user}', [ShareController::class, 'destroy'])->where('tenant', $notReserved)->whereUuid('survey')->whereNumber('user')->name('tenant.surveys.shares.destroy');
