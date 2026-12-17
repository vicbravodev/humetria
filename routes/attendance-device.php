<?php

declare(strict_types=1);

// Required from routes/web.php: the routes of the time-clock devices, outside the company group: the QR screen of a center
// under a/{slug}, and what a person does (Marcar, Mi semana, a correction) under me/{slug}, next to the rest of their pages.
// Every name starts with attendance.device.

use App\Http\Middleware\AssignRequestContext;
use App\Http\Middleware\EndRevokedImpersonation;
use App\Http\Middleware\ForbidWhileImpersonating;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RejectCrossSiteRequests;
use App\Modules\Attendance\Http\Controllers\AgreementController;
use App\Modules\Attendance\Http\Controllers\CorrectionRequestController;
use App\Modules\Attendance\Http\Controllers\KioskBadgeController;
use App\Modules\Attendance\Http\Controllers\KioskController;
use App\Modules\Attendance\Http\Controllers\MarkController;
use App\Modules\Attendance\Http\Controllers\MyRecordController;
use App\Modules\Attendance\Http\Controllers\OfflineController;
use App\Modules\Attendance\Http\Controllers\WeekController;
use App\Modules\Attendance\Http\Middleware\AttachOfflineTickets;
use App\Modules\Attendance\Http\Middleware\ResolveDeviceTenant;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// No account: the device's own credential authorizes it, inside the company of the slug (ResolveDeviceTenant), which an
// unknown or suspended company answers with a 404. Throttled per address before anything is read.
Route::middleware(['throttle:attendance-device', ResolveDeviceTenant::class])->group(function (): void {
    // The QR screen of a center: its link (shown once to RH) opens once, swapping its token for a secret kept only in an
    // httpOnly cookie; the link dies.
    Route::get('a/{tenant:slug}/kiosk/{token}', [KioskController::class, 'activate'])->name('attendance.device.kiosk.activate');
    // A tablet without a camera opens its new screen by typing a code of six digits instead: here it types it.
    Route::get('a/{tenant:slug}/screen', [KioskController::class, 'code'])->name('attendance.device.kiosk.code');
    Route::get('a/{tenant:slug}/kiosk', [KioskController::class, 'show'])->name('attendance.device.kiosk.show');
    Route::get('a/{tenant:slug}/qr', [KioskController::class, 'qr'])->name('attendance.device.kiosk.qr');
});

// The code typed: one use, 10 minutes and 5 tries in its company (ActivateKioskByCode); on top of that, its own strict
// limiter, per address and per company, read before anything else. Whatever fails gets the same answer.
Route::middleware(['throttle:attendance-kiosk-code', ResolveDeviceTenant::class])->group(function (): void {
    Route::post('a/{tenant:slug}/screen', [KioskController::class, 'redeem'])->name('attendance.device.kiosk.redeem');
});

// The center's tablet with a badge and a PIN (criterio 4.2, enmienda C): JSON steps of a screen RH allowed to take marks, authorized
// by its httpOnly cookie (any other cause, the same 404). The badge and the PIN name the person; after them each step spends a ticket
// of one use bound to the screen and the badge (KioskTicket): the screen remembers nobody. Its own limiter: per screen, per address
// and per badge typed.
Route::middleware(['throttle:attendance-kiosk-badge', ResolveDeviceTenant::class])->group(function (): void {
    Route::post('a/{tenant:slug}/kiosk/identify', [KioskBadgeController::class, 'identify'])->name('attendance.device.kiosk.badge.identify');
    Route::post('a/{tenant:slug}/kiosk/first', [KioskBadgeController::class, 'first'])->name('attendance.device.kiosk.badge.first');
    Route::post('a/{tenant:slug}/kiosk/mark', [KioskBadgeController::class, 'mark'])->name('attendance.device.kiosk.badge.mark');
    Route::post('a/{tenant:slug}/kiosk/week', [KioskBadgeController::class, 'week'])->name('attendance.device.kiosk.badge.week');
    Route::post('a/{tenant:slug}/kiosk/week/confirm', [KioskBadgeController::class, 'confirm'])->name('attendance.device.kiosk.badge.confirm');
    Route::post('a/{tenant:slug}/kiosk/week/dispute', [KioskBadgeController::class, 'dispute'])->name('attendance.device.kiosk.badge.dispute');
});

// A person marks with their key (no account): the key it signs with names the person, inside the company of the
// slug. The page opens from the person's start (`me/{slug}`) or from the QR of the center's screen (`me/{slug}/punch?q=`).
// Its own limiter: generous per address (a whole shift behind one router) and strict per key.
// AttachOfflineTickets hands the phone a new batch of tickets and its context with each answer after a verified signature.
Route::middleware(['throttle:attendance-punch', ResolveDeviceTenant::class, AttachOfflineTickets::class])->group(function (): void {
    Route::get('me/{tenant:slug}/punch', [MarkController::class, 'show'])->name('attendance.device.punch.show');
    Route::post('me/{tenant:slug}/punch/options', [MarkController::class, 'options'])->name('attendance.device.punch.options');
    Route::post('me/{tenant:slug}/punch', [MarkController::class, 'store'])->name('attendance.device.punch.store');
    Route::post('me/{tenant:slug}/punch/forget', [MarkController::class, 'forget'])->name('attendance.device.punch.forget');
    // The agreement, signed apart from Marcar before the first mark (and again when its text changes): its own acta, with the
    // stroke and the key of the person Marcar remembers or whose portal is open.
    Route::post('me/{tenant:slug}/agreement/options', [AgreementController::class, 'options'])->name('attendance.device.agreement.options');
    Route::post('me/{tenant:slug}/agreement', [AgreementController::class, 'accept'])->name('attendance.device.agreement.accept');
});

// «Mi semana»: a person sees one of their weeks and confirms or disputes it (no account). With a session opened with their key
// the page brings the week; without one each read takes a signature, and each answer always does; the key alone names the person. Its own limiter, generous per address and per key.
Route::middleware(['throttle:attendance-week', ResolveDeviceTenant::class, AttachOfflineTickets::class])->group(function (): void {
    // «Mi registro»: the person's own record as a PDF, for a session opened with their key.
    Route::get('me/{tenant:slug}/week/record', MyRecordController::class)->name('attendance.device.week.record');
    Route::get('me/{tenant:slug}/week/{start?}', [WeekController::class, 'show'])->where('start', '\d{4}-\d{2}-\d{2}')->name('attendance.device.week.show');
    Route::post('me/{tenant:slug}/week/options', [WeekController::class, 'options'])->name('attendance.device.week.options');
    Route::post('me/{tenant:slug}/week', [WeekController::class, 'read'])->name('attendance.device.week.read');
    Route::post('me/{tenant:slug}/week/{start}/confirm', [WeekController::class, 'confirm'])->where('start', '\d{4}-\d{2}-\d{2}')->name('attendance.device.week.confirm');
    Route::post('me/{tenant:slug}/week/{start}/dispute', [WeekController::class, 'dispute'])->where('start', '\d{4}-\d{2}-\d{2}')->name('attendance.device.week.dispute');
});

// A person asks RH to correct their record (a mark that is wrong, one they forgot), from «Mi semana» or from Marcar. Each
// request takes a signature of its own; the key alone names the person. Its own limiter, generous per address and per key.
Route::middleware(['throttle:attendance-correction', ResolveDeviceTenant::class, AttachOfflineTickets::class])->group(function (): void {
    Route::post('me/{tenant:slug}/correction/options', [CorrectionRequestController::class, 'options'])->name('attendance.device.correction.options');
    Route::post('me/{tenant:slug}/correction', [CorrectionRequestController::class, 'store'])->name('attendance.device.correction.store');
});

// Marking without a connection: with no session, no cookie and no forgery check, as the channel of complaints
// (routes/complaints-public.php): after a blackout there may be none, and a browser without Fetch Metadata (iOS before 16.4)
// sends nothing that could replace the check. What authorizes a request is a ticket, inert without the signature of a mark,
// and the limiters; another site is refused (RejectCrossSiteRequests). Keeping the session out also keeps a row of `sessions`
// from opening on every request without a cookie.
Route::withoutMiddleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
    EndRevokedImpersonation::class,
    AssignRequestContext::class,
    ForbidWhileImpersonating::class,
    HandleAppearance::class,
    HandleInertiaRequests::class,
])->middleware([ResolveDeviceTenant::class, RejectCrossSiteRequests::class, AttachOfflineTickets::class])->group(function (): void {
    // A ticket of the person for a new batch and the context; its own limiter, apart from the screens' (a shift behind a NAT).
    Route::post('me/{tenant:slug}/tickets', [OfflineController::class, 'tickets'])->middleware('throttle:attendance-tickets')->name('attendance.device.tickets');
    // The delivery of the marks made without a connection: each one is authorized by its own signature and its ticket, of one use.
    // Its own limiter, per address, that counts requests and not marks.
    Route::post('me/{tenant:slug}/punch/offline', [OfflineController::class, 'store'])->middleware('throttle:attendance-offline')->name('attendance.device.punch.offline');
});
