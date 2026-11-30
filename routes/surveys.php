<?php

declare(strict_types=1);

// Required from routes/company.php, inside the company group: the panel of Encuestas, under /admin/{tenant}/surveys. Every
// name starts with tenant.surveys. Only a company with the custom_surveys module (ModuleRoutes).

use App\Modules\Surveys\Http\Controllers\ApplicationController;
use App\Modules\Surveys\Http\Controllers\BuilderController;
use App\Modules\Surveys\Http\Controllers\KioskController;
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
Route::post('admin/{tenant:slug}/surveys/{survey}/applications', [ApplicationController::class, 'store'])->where('tenant', $notReserved)->whereUuid('survey')->name('tenant.surveys.applications.store');
Route::post('admin/{tenant:slug}/surveys/{survey}/applications/{application}/launch', [ApplicationController::class, 'launch'])->where('tenant', $notReserved)->whereUuid(['survey', 'application'])->name('tenant.surveys.applications.launch');
Route::post('admin/{tenant:slug}/surveys/{survey}/applications/{application}/close', [ApplicationController::class, 'close'])->where('tenant', $notReserved)->whereUuid(['survey', 'application'])->name('tenant.surveys.applications.close');
Route::post('admin/{tenant:slug}/surveys/{survey}/applications/{application}/extend', [ApplicationController::class, 'extend'])->where('tenant', $notReserved)->whereUuid(['survey', 'application'])->name('tenant.surveys.applications.extend');
Route::post('admin/{tenant:slug}/surveys/{survey}/applications/{application}/remind', [ApplicationController::class, 'remind'])->where('tenant', $notReserved)->whereUuid(['survey', 'application'])->name('tenant.surveys.applications.remind');
Route::get('admin/{tenant:slug}/surveys/{survey}/fields/{field}/suggest', [ApplicationController::class, 'suggest'])->where('tenant', $notReserved)->whereUuid('survey')->where('field', 'f_[a-z0-9]{8}')->name('tenant.surveys.fields.suggest');
Route::get('admin/{tenant:slug}/surveys/{survey}/applications/{application}/qr', App\Modules\Surveys\Http\Controllers\ApplicationQrController::class)->where('tenant', $notReserved)->whereUuid(['survey', 'application'])->name('tenant.surveys.applications.qr');
Route::get('admin/{tenant:slug}/surveys/{survey}/applications/create', [ApplicationController::class, 'create'])->where('tenant', $notReserved)->whereUuid('survey')->name('tenant.surveys.applications.create');
Route::get('admin/{tenant:slug}/surveys/{survey}/applications/{application}', [ApplicationController::class, 'show'])->where('tenant', $notReserved)->whereUuid(['survey', 'application'])->name('tenant.surveys.applications.show');
Route::get('admin/{tenant:slug}/surveys/{survey}/audience', [ApplicationController::class, 'audience'])->where('tenant', $notReserved)->whereUuid('survey')->name('tenant.surveys.audience');
Route::get('admin/{tenant:slug}/surveys/{survey}/applications/{application}/edit', [ApplicationController::class, 'edit'])->where('tenant', $notReserved)->whereUuid(['survey', 'application'])->name('tenant.surveys.applications.edit');
Route::put('admin/{tenant:slug}/surveys/{survey}/applications/{application}', [ApplicationController::class, 'update'])->where('tenant', $notReserved)->whereUuid(['survey', 'application'])->name('tenant.surveys.applications.update');
Route::delete('admin/{tenant:slug}/surveys/{survey}/applications/{application}', [ApplicationController::class, 'destroy'])->where('tenant', $notReserved)->whereUuid(['survey', 'application'])->name('tenant.surveys.applications.destroy');
Route::get('admin/{tenant:slug}/surveys/{survey}/applications/{application}/results', [App\Modules\Surveys\Http\Controllers\ResultsController::class, 'application'])->where('tenant', $notReserved)->whereUuid(['survey', 'application'])->name('tenant.surveys.applications.results');
Route::get('admin/{tenant:slug}/surveys/{survey}/applications/{application}/texts', [App\Modules\Surveys\Http\Controllers\ResultsController::class, 'texts'])->where('tenant', $notReserved)->whereUuid(['survey', 'application'])->name('tenant.surveys.applications.texts');
Route::get('admin/{tenant:slug}/surveys/{survey}/results', [App\Modules\Surveys\Http\Controllers\ResultsController::class, 'pool'])->where('tenant', $notReserved)->whereUuid('survey')->name('tenant.surveys.results');
Route::get('admin/{tenant:slug}/surveys/{survey}/fields/{field}/values', [App\Modules\Surveys\Http\Controllers\ResultsController::class, 'values'])->where('tenant', $notReserved)->whereUuid('survey')->where('field', 'f_[a-z0-9]{8}')->name('tenant.surveys.fields.values');
Route::get('admin/{tenant:slug}/surveys/{survey}/applications/{application}/respondents', App\Modules\Surveys\Http\Controllers\RespondentsController::class)->where('tenant', $notReserved)->whereUuid(['survey', 'application'])->name('tenant.surveys.applications.respondents');
Route::get('admin/{tenant:slug}/surveys/{survey}/applications/{application}/export', [App\Modules\Surveys\Http\Controllers\ExportController::class, 'application'])->where('tenant', $notReserved)->whereUuid(['survey', 'application'])->name('tenant.surveys.applications.export');
Route::get('admin/{tenant:slug}/surveys/{survey}/export', [App\Modules\Surveys\Http\Controllers\ExportController::class, 'pool'])->where('tenant', $notReserved)->whereUuid('survey')->name('tenant.surveys.export');
Route::post('admin/{tenant:slug}/surveys/{survey}/applications/{application}/kiosk', [KioskController::class, 'start'])->where('tenant', $notReserved)->whereUuid(['survey', 'application'])->name('tenant.surveys.applications.kiosk');
