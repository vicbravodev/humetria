<?php

declare(strict_types=1);

// Required from routes/web.php, outside the company group: what the person answers of a survey (personal link, open link
// and tablet). The pages keep nothing in the browser (NoStoreResponse); each address is throttled per link and per address
// (SurveysServiceProvider).

use App\Modules\Surveys\Http\Controllers\OpenLinkController;
use App\Modules\Surveys\Http\Controllers\RespondController;
use App\Modules\Surveys\Http\Middleware\NoStoreResponse;
use Illuminate\Support\Facades\Route;

// The personal link of an invitation: the token is the credential and serves once.
Route::middleware(NoStoreResponse::class)->group(function (): void {
    Route::get('s/r/{token}', [RespondController::class, 'show'])->middleware('throttle:surveys-personal-views')->name('surveys.respond.show');
    Route::post('s/r/{token}', [RespondController::class, 'submit'])->middleware('throttle:surveys-personal-answers')->name('surveys.respond.submit');
});

// The open link and its QR: one token for everyone, served many times while the application is open.
Route::middleware(NoStoreResponse::class)->where(['publicToken' => '[A-Za-z0-9]{40}'])->group(function (): void {
    Route::get('s/{publicToken}', [OpenLinkController::class, 'show'])->middleware('throttle:surveys-views')->name('surveys.open.show');
    Route::post('s/{publicToken}', [OpenLinkController::class, 'submit'])->middleware('throttle:surveys-answers')->name('surveys.open.submit');
});
