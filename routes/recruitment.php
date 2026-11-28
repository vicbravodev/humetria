<?php

declare(strict_types=1);

// Required from routes/company.php, inside the company group: these routes live under /admin/{tenant}/recruitment.
// Every name starts with tenant.recruitment.

use App\Modules\Recruitment\Enums\Catalog;
use App\Modules\Recruitment\Enums\EmailTemplate;
use App\Modules\Recruitment\Http\Controllers\Panel\SettingsController;
use Illuminate\Support\Facades\Route;

/** @var string $notReserved */
// What the company adjusts: the settings, the catalogs, the emails and the pipeline. Whoever sees recruitment reads it;
// whoever configures it writes.
Route::get('admin/{tenant:slug}/recruitment/settings', [SettingsController::class, 'show'])->where('tenant', $notReserved)->name('tenant.recruitment.settings.show');
Route::patch('admin/{tenant:slug}/recruitment/settings', [SettingsController::class, 'update'])->where('tenant', $notReserved)->name('tenant.recruitment.settings.update');
Route::put('admin/{tenant:slug}/recruitment/settings/emails/{type}', [SettingsController::class, 'updateEmail'])->where('tenant', $notReserved)->whereIn('type', array_column(EmailTemplate::cases(), 'value'))->name('tenant.recruitment.settings.emails.update');
Route::post('admin/{tenant:slug}/recruitment/settings/catalogs/{catalog}', [SettingsController::class, 'storeEntry'])->where('tenant', $notReserved)->whereIn('catalog', array_column(Catalog::cases(), 'value'))->name('tenant.recruitment.settings.catalogs.store');
Route::put('admin/{tenant:slug}/recruitment/settings/catalogs/{catalog}/{entry}', [SettingsController::class, 'updateEntry'])->where('tenant', $notReserved)->whereIn('catalog', array_column(Catalog::cases(), 'value'))->whereUuid('entry')->name('tenant.recruitment.settings.catalogs.update');
Route::post('admin/{tenant:slug}/recruitment/settings/catalogs/{catalog}/{entry}/archive', [SettingsController::class, 'archiveEntry'])->where('tenant', $notReserved)->whereIn('catalog', array_column(Catalog::cases(), 'value'))->whereUuid('entry')->name('tenant.recruitment.settings.catalogs.archive');
Route::put('admin/{tenant:slug}/recruitment/settings/pipelines/{template}', [SettingsController::class, 'updatePipeline'])->where('tenant', $notReserved)->whereUuid('template')->name('tenant.recruitment.settings.pipelines.update');
