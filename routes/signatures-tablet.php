<?php

declare(strict_types=1);

use App\Modules\Attendance\Http\Middleware\ResolveDeviceTenant;
use App\Modules\Signatures\Http\Controllers\TabletController;
use Illuminate\Support\Facades\Route;

// Required from routes/web.php: «Documentos por firmar» on the center's tablet (spec «Firma por documento» §10), under a/{slug},
// where the cookie of its screen goes (and nowhere else). No account: the company of the slug, only with the registro de jornada
// (ResolveDeviceTenant), and a screen paired with the center that RH allowed to take marks (Attendance's PairedScreens; any other
// cause, the same 404 before a badge is read). As the steps of the kiosk with a badge, these JSON steps go with the session's
// cookies and its forgery check. The badge and its PIN name the person; every step after them spends a ticket of one use bound to
// the screen and the badge (and the last one to the document shown): the screen remembers nobody. Its own limiter: per screen,
// per address and per badge typed.
Route::middleware(['throttle:signatures-tablet', ResolveDeviceTenant::class])->prefix('a/{tenant:slug}/sign')->group(function (): void {
    Route::get('/', [TabletController::class, 'show'])->name('signatures.tablet.show');
    Route::post('identify', [TabletController::class, 'identify'])->name('signatures.tablet.identify');
    Route::post('open', [TabletController::class, 'open'])->name('signatures.tablet.open');
    Route::post('sign', [TabletController::class, 'sign'])->name('signatures.tablet.sign');
});
