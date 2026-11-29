<?php

declare(strict_types=1);

// Required from routes/web.php, outside the company group: what the person answers of a survey (personal link, open link
// and tablet). The pages keep nothing in the browser (NoStoreResponse); each address is throttled per link and per address
// (SurveysServiceProvider).

use App\Modules\Surveys\Http\Controllers\OpenLinkController;
use App\Modules\Surveys\Http\Middleware\NoStoreResponse;
use Illuminate\Support\Facades\Route;

// Task 10 replaces this with the page that answers: until then the link of an invitation email has a name to be built from.
Route::get('s/r/{token}', fn () => abort(404))->name('surveys.respond.show');

// The open link and its QR: one token for everyone, served many times while the application is open.
Route::middleware(NoStoreResponse::class)->where(['publicToken' => '[A-Za-z0-9]{40}'])->group(function (): void {
    Route::get('s/{publicToken}', [OpenLinkController::class, 'show'])->middleware('throttle:surveys-views')->name('surveys.open.show');
    Route::post('s/{publicToken}', [OpenLinkController::class, 'submit'])->middleware('throttle:surveys-answers')->name('surveys.open.submit');
});
