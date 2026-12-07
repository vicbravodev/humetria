<?php

declare(strict_types=1);

// Required from bootstrap/app.php with the API of the app (routes/worker-api.php), outside the `web` group: Marcar from the
// app and its agreement (contract docs/api/marcar.md), Mi semana and the corrections (docs/api/jornada.md). No session, cookies nor forgery token: the company from the slug (ResolveDeviceTenant,
// which also asks for the registro de jornada), the person from the phone's session (`worker.app`) and each mark signed by
// the phone. Every name starts with attendance.app.

use App\Http\Middleware\AssignRequestId;
use App\Modules\Attendance\Http\Controllers\AppAgreementController;
use App\Modules\Attendance\Http\Controllers\AppCorrectionController;
use App\Modules\Attendance\Http\Controllers\AppMarkController;
use App\Modules\Attendance\Http\Controllers\AppWeekController;
use App\Modules\Attendance\Http\Middleware\ResolveDeviceTenant;
use Illuminate\Support\Facades\Route;

Route::prefix('api/worker/v1/companies/{tenant:slug}')->name('attendance.app.')
    ->middleware([AssignRequestId::class, 'worker.app.version', 'throttle:attendance-app', ResolveDeviceTenant::class, 'worker.app'])
    ->group(function (): void {
        Route::get('punch', [AppMarkController::class, 'show'])->name('punch.show');
        Route::post('punch/challenge', [AppMarkController::class, 'challenge'])->name('punch.challenge');
        Route::post('punch', [AppMarkController::class, 'store'])->name('punch.store');
        Route::post('agreement/challenge', [AppAgreementController::class, 'challenge'])->name('agreement.challenge');
        Route::post('agreement', [AppAgreementController::class, 'accept'])->name('agreement.accept');
        Route::get('week', [AppWeekController::class, 'show'])->name('week.show');
        Route::post('week/{start}/answer/challenge', [AppWeekController::class, 'challenge'])->where('start', '\d{4}-\d{2}-\d{2}')->name('week.challenge');
        Route::post('week/{start}/answer', [AppWeekController::class, 'answer'])->where('start', '\d{4}-\d{2}-\d{2}')->name('week.answer');
        Route::post('corrections/challenge', [AppCorrectionController::class, 'challenge'])->name('corrections.challenge');
        Route::post('corrections', [AppCorrectionController::class, 'store'])->name('corrections.store');
    });
