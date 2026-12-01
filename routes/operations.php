<?php

declare(strict_types=1);

use App\Modules\Operations\Http\Controllers\HealthCheckController;
use App\Modules\Operations\Http\Controllers\MessagingConsoleController;
use App\Modules\Operations\Http\Controllers\SystemHealthController;
use Illuminate\Support\Facades\Route;

// How the platform itself is running, for the superadmin: read only.
Route::middleware(['auth', 'verified'])->prefix('admin/operations')->name('operations.')->group(function (): void {
    Route::get('health', SystemHealthController::class)->name('health');
    Route::get('messaging', MessagingConsoleController::class)->name('messaging');
});

// For an outside monitor, without an account: whether the queues process and the scheduler beats. States only.
Route::get('health', HealthCheckController::class)->middleware('throttle:60,1')->name('operations.status');
