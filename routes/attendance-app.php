<?php

declare(strict_types=1);

// Required from bootstrap/app.php with the API of the app (routes/worker-api.php), outside the `web` group: Marcar from the
// app and its agreement (contract docs/api/marcar.md), Mi semana, the corrections and the next days (docs/api/jornada.md). No session, cookies nor forgery token: the company from the slug (ResolveDeviceTenant,
// which also asks for the registro de jornada), the person from the phone's session (`worker.app`) and each mark signed by
// the phone. Every name starts with attendance.app.

use App\Http\Middleware\AssignRequestId;
use App\Modules\Attendance\Http\Controllers\AppAgreementController;
use App\Modules\Attendance\Http\Controllers\AppCorrectionController;
use App\Modules\Attendance\Http\Controllers\AppMarkController;
use App\Modules\Attendance\Http\Controllers\AppScheduleController;
use App\Modules\Attendance\Http\Controllers\AppSignedController;
use App\Modules\Attendance\Http\Controllers\AppWeekController;
use App\Modules\Attendance\Http\Controllers\OfflineController;
use App\Modules\Attendance\Http\Middleware\AttachOfflineTickets;
use App\Modules\Attendance\Http\Middleware\ResolveDeviceTenant;
use Illuminate\Support\Facades\Route;

Route::prefix('api/worker/v1/companies/{tenant:slug}')->name('attendance.app.')
    ->middleware([AssignRequestId::class, 'worker.app.version', 'throttle:attendance-app', ResolveDeviceTenant::class, 'worker.app'])
    ->group(function (): void {
        Route::get('punch', [AppMarkController::class, 'show'])->name('punch.show');
        Route::post('punch/challenge', [AppMarkController::class, 'challenge'])->name('punch.challenge');
        Route::post('punch', [AppMarkController::class, 'store'])->name('punch.store');
        Route::post('punch/offline/tickets', [AppMarkController::class, 'tickets'])->name('punch.tickets');
        Route::post('agreement/challenge', [AppAgreementController::class, 'challenge'])->name('agreement.challenge');
        Route::post('agreement', [AppAgreementController::class, 'accept'])->name('agreement.accept');
        Route::get('week', [AppWeekController::class, 'show'])->name('week.show');
        // The next days of the person, for the reminders to mark (docs/api/jornada.md §6).
        Route::get('schedule', [AppScheduleController::class, 'show'])->name('schedule.show');
        Route::post('week/{start}/answer/challenge', [AppWeekController::class, 'challenge'])->where('start', '\d{4}-\d{2}-\d{2}')->name('week.challenge');
        Route::post('week/{start}/answer', [AppWeekController::class, 'answer'])->where('start', '\d{4}-\d{2}-\d{2}')->name('week.answer');
        Route::post('corrections/challenge', [AppCorrectionController::class, 'challenge'])->name('corrections.challenge');
        Route::post('corrections', [AppCorrectionController::class, 'store'])->name('corrections.store');
        // «Mis firmas» (docs/api/firmas.md §4): the marks the person signed and the corrections they asked for.
        Route::get('marks/signed', [AppSignedController::class, 'marks'])->name('marks.signed');
        Route::get('corrections', [AppSignedController::class, 'corrections'])->name('corrections.index');
    });

// The delivery of the marks the app made without a connection (contract docs/api/jornada.md §4): with no session, since it may
// happen in the background when the phone's key cannot open one. Each mark is authorized by its own signature and its ticket, of
// one use, as the portal's; whoever signed gets new tickets with the answer. Its own limiter, per address.
Route::post('api/worker/v1/companies/{tenant:slug}/punch/offline', [OfflineController::class, 'store'])
    ->middleware([AssignRequestId::class, 'worker.app.version', 'throttle:attendance-offline', ResolveDeviceTenant::class, AttachOfflineTickets::class])
    ->name('attendance.app.punch.offline');
