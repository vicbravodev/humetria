<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Providers;

use App\Contracts\PendingWork;
use App\Modules\Attendance\Contracts\AttendanceActivity;
use App\Modules\Attendance\Contracts\AttendanceStanding;
use App\Modules\Attendance\Contracts\AttendanceUsage;
use App\Modules\Attendance\Contracts\CurpDeadline;
use App\Modules\Attendance\Contracts\OvertimeAuthorization;
use App\Modules\Attendance\Contracts\PairedScreens;
use App\Modules\Attendance\Contracts\PlaceSearch;
use App\Modules\Attendance\Events\CorrectionResolved;
use App\Modules\Attendance\Events\DayClosed;
use App\Modules\Attendance\Events\MarkCorrected;
use App\Modules\Attendance\Events\OfflineMarkAccepted;
use App\Modules\Attendance\Events\OvertimeNotAuthorized;
use App\Modules\Attendance\Events\WeekDisputed;
use App\Modules\Attendance\Http\Controllers\KioskController;
use App\Modules\Attendance\Listeners\AlertDispute;
use App\Modules\Attendance\Listeners\AuditBadgeLock;
use App\Modules\Attendance\Listeners\DropBaseFromVisits;
use App\Modules\Attendance\Listeners\ForgetReaders;
use App\Modules\Attendance\Listeners\ReopenOnAbsence;
use App\Modules\Attendance\Listeners\ReopenOnCorrection;
use App\Modules\Attendance\Listeners\ReopenOnOfflineMark;
use App\Modules\Attendance\Listeners\SyncOnCorrection;
use App\Modules\Attendance\Listeners\SyncOnMove;
use App\Modules\Attendance\Listeners\SyncOnOfflineMark;
use App\Modules\Attendance\Listeners\TellCorrectionAnswer;
use App\Modules\Attendance\Listeners\TellOvertimeAnswer;
use App\Modules\Attendance\Listeners\WarnMissingExit;
use App\Modules\Attendance\Support\AgreementSignableSource;
use App\Modules\Attendance\Support\AgreementWorkerSection;
use App\Modules\Attendance\Support\AttendancePendingWork;
use App\Modules\Attendance\Support\CompanyAttendanceActivity;
use App\Modules\Attendance\Support\CompanyAttendanceStanding;
use App\Modules\Attendance\Support\CompanyAttendanceUsage;
use App\Modules\Attendance\Support\CompanyCurpDeadline;
use App\Modules\Attendance\Support\CookiePairedScreens;
use App\Modules\Attendance\Support\NominatimPlaceSearch;
use App\Modules\Attendance\Support\OvertimeRules;
use App\Modules\Attendance\Support\PunchWorkerDay;
use App\Modules\Attendance\Support\PunchWorkerSection;
use App\Modules\Attendance\Support\WeekSignableSource;
use App\Modules\Leave\Events\AbsenceChanged;
use App\Modules\Organization\Events\EmployeeMoved;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\WorkerAccess\Contracts\WorkerDays;
use App\Modules\WorkerAccess\Events\BadgeLocked;
use App\Modules\WorkerAccess\Events\WorkerSessionClosed;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Registro de jornada. Its panel routes live in routes/attendance.php, required from the company group in
 * routes/company.php, and the device routes in routes/attendance-device.php, required from routes/web.php. Contracts and
 * listeners are bound here as they appear.
 */
final class AttendanceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AttendanceStanding::class, CompanyAttendanceStanding::class);
        $this->app->bind(AttendanceActivity::class, CompanyAttendanceActivity::class);
        $this->app->bind(AttendanceUsage::class, CompanyAttendanceUsage::class);
        $this->app->bind(CurpDeadline::class, CompanyCurpDeadline::class);
        $this->app->bind(OvertimeAuthorization::class, OvertimeRules::class);
        $this->app->bind(PlaceSearch::class, NominatimPlaceSearch::class);
        $this->app->bind(PairedScreens::class, CookiePairedScreens::class);
        $this->app->bind(WorkerDays::class, PunchWorkerDay::class);
        // In the person's start and Pendientes: the agreement to sign and the weeks to confirm.
        $this->app->tag([PunchWorkerSection::class], 'worker.sections');
        // The app signs the agreement in its own flow: the item is the web portal's only.
        $this->app->tag([AgreementWorkerSection::class], 'worker.web-sections');
        $this->app->tag([AttendancePendingWork::class], PendingWork::TAG);
        $this->app->tag([AgreementSignableSource::class, WeekSignableSource::class], SignableSource::TAG);
    }

    public function boot(): void
    {
        Event::listen(MarkCorrected::class, ReopenOnCorrection::class);
        Event::listen(MarkCorrected::class, SyncOnCorrection::class);
        Event::listen(OfflineMarkAccepted::class, ReopenOnOfflineMark::class);
        Event::listen(OfflineMarkAccepted::class, SyncOnOfflineMark::class);
        Event::listen(WeekDisputed::class, AlertDispute::class);
        Event::listen(AbsenceChanged::class, ReopenOnAbsence::class);
        Event::listen(CorrectionResolved::class, TellCorrectionAnswer::class);
        Event::listen(OvertimeNotAuthorized::class, TellOvertimeAnswer::class);
        Event::listen(DayClosed::class, WarnMissingExit::class);
        Event::listen(EmployeeMoved::class, DropBaseFromVisits::class);
        Event::listen(EmployeeMoved::class, SyncOnMove::class);
        Event::listen(BadgeLocked::class, AuditBadgeLock::class);
        Event::listen(WorkerSessionClosed::class, ForgetReaders::class);

        // A screen asks for a code about twice a minute: per address, so a center with several screens behind one router fits,
        // and guessing a token is slowed down before any is read.
        RateLimiter::for('attendance-device', fn (Request $request): Limit => Limit::perMinute(120)->by('attendance-device:'.$request->ip()));

        // Marcar from the app (docs/api/marcar.md §4): per address, so a center behind one router fits, and per session, read
        // before anything else; only the hash of the token names its counter.
        RateLimiter::for('attendance-app', fn (Request $request): array => [
            Limit::perMinute(600)->by('attendance-app-ip:'.$request->ip()),
            Limit::perMinute(30)->by('attendance-app-session:'.hash('sha256', (string) $request->bearerToken())),
        ]);

        // Typing the code of a new screen: six digits, so guessing is what to slow. Each code dies after 5 tries in its company
        // whatever the address (ActivateKioskByCode); these only slow whoever keeps trying: 5 a minute and 20 an hour per
        // address, and 10 every 10 minutes per company, which a tablet that mistypes a couple of times never reaches.
        RateLimiter::for('attendance-kiosk-code', function (Request $request): array {
            $company = $request->route('tenant');

            return [
                Limit::perMinute(5)->by('attendance-kiosk-code-ip:'.$request->ip()),
                Limit::perHour(20)->by('attendance-kiosk-code-ip-hour:'.$request->ip()),
                Limit::perMinutes(10, 10)->by('attendance-kiosk-code-company:'.(is_string($company) ? $company : '')),
            ];
        });

        // The phone asks for tickets on opening, on coming back to the front and on reconnecting: per address 300 a minute, a
        // shift behind one NAT. Its own counter, not the screens'.
        RateLimiter::for('attendance-tickets', fn (Request $request): Limit => Limit::perMinute(300)->by('attendance-tickets:'.$request->ip()));

        // A phone delivers its queue of marks in a request of up to 20: per address 600 a minute counts requests and not marks, a
        // whole shift behind one NAT. There is none per person: each mark spends a ticket of one use and asks for a new signature.
        RateLimiter::for('attendance-offline', fn (Request $request): Limit => Limit::perMinute(600)->by('attendance-offline:'.$request->ip()));

        // The center's tablet with a badge and a PIN: a person takes two or three requests (the badge and PIN, the mark, maybe
        // the week). Per screen 240 a minute (a shift of a hundred people at one tablet in a few minutes); per address 600 (several
        // screens behind one router); per badge typed 10 a minute, read crudely (letters and numbers, upper case) and kept by its
        // hash, on top of the lock of five wrong PINs (criterio 5.5).
        RateLimiter::for('attendance-kiosk-badge', function (Request $request): array {
            $screen = $request->cookie(KioskController::COOKIE);
            $badge = $request->input('badge');

            return [
                Limit::perMinute(240)->by('attendance-kiosk-badge-screen:'.hash('sha256', is_string($screen) ? $screen : '')),
                Limit::perMinute(600)->by('attendance-kiosk-badge-ip:'.$request->ip()),
                ...(is_string($badge) ? [Limit::perMinute(10)->by('attendance-kiosk-badge:'.hash('sha256', strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $badge))))] : []),
            ];
        });

        // Marking takes three requests (the page, the options, the signature). Per address 300 a minute: a shift of a hundred
        // people behind one router marking in the same minute fits. Per key 12 a minute: a person marks a few times a day,
        // so a key hammering the endpoint is stopped whatever the address. Only the key id's hash names its counter.
        RateLimiter::for('attendance-punch', function (Request $request): array {
            $key = $request->input('credential.id');

            return [
                Limit::perMinute(300)->by('attendance-punch-ip:'.$request->ip()),
                ...(is_string($key) ? [Limit::perMinute(12)->by('attendance-punch-key:'.hash('sha256', $key))] : []),
            ];
        });

        // Reading the week and answering it take two requests each (the options, the signature). Per address 300 a minute, as
        // for marking (a shift behind one router); per key 30 a minute: a person reads a few weeks and answers one.
        RateLimiter::for('attendance-week', function (Request $request): array {
            $key = $request->input('credential.id');

            return [
                Limit::perMinute(300)->by('attendance-week-ip:'.$request->ip()),
                ...(is_string($key) ? [Limit::perMinute(30)->by('attendance-week-key:'.hash('sha256', $key))] : []),
            ];
        });

        // Asking for a correction takes two requests (the options, the signature), as reading the week: per address 300 a
        // minute (a shift behind one router), per key 30 (a person fixes a few marks at once).
        RateLimiter::for('attendance-correction', function (Request $request): array {
            $key = $request->input('credential.id');

            return [
                Limit::perMinute(300)->by('attendance-correction-ip:'.$request->ip()),
                ...(is_string($key) ? [Limit::perMinute(30)->by('attendance-correction-key:'.hash('sha256', $key))] : []),
            ];
        });
    }
}
