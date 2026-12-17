<?php

declare(strict_types=1);

// Required from routes/company.php, inside the company group: these routes live under /admin/{tenant}/attendance.
// Every name starts with tenant.attendance.

use App\Modules\Attendance\Http\Controllers\AttendanceController;
use App\Modules\Attendance\Http\Controllers\BadgeController;
use App\Modules\Attendance\Http\Controllers\CenterModeController;
use App\Modules\Attendance\Http\Controllers\CenterRulesController;
use App\Modules\Attendance\Http\Controllers\CorrectionController;
use App\Modules\Attendance\Http\Controllers\KioskController;
use App\Modules\Attendance\Http\Controllers\MarkAdditionController;
use App\Modules\Attendance\Http\Controllers\MarkCorrectionController;
use App\Modules\Attendance\Http\Controllers\MarkLocationController;
use App\Modules\Attendance\Http\Controllers\OfflineMarkController;
use App\Modules\Attendance\Http\Controllers\OvertimeController;
use App\Modules\Attendance\Http\Controllers\PersonCentersController;
use App\Modules\Attendance\Http\Controllers\PersonController;
use App\Modules\Attendance\Http\Controllers\PlaceController;
use App\Modules\Attendance\Http\Controllers\PolicyController;
use App\Modules\Attendance\Http\Controllers\ReportController;
use App\Modules\Attendance\Http\Controllers\ReportPdfController;
use App\Modules\Attendance\Http\Controllers\ScheduleController;
use App\Modules\Attendance\Http\Controllers\WeekResolutionController;
use App\Modules\Attendance\Http\Controllers\ZoneController;
use Illuminate\Support\Facades\Route;

/** @var string $notReserved */
// RH's overview: one week of the people by state.
Route::get('admin/{tenant:slug}/attendance', [AttendanceController::class, 'index'])->where('tenant', $notReserved)->name('tenant.attendance.index');

// A person's disputed week: owner and hr resolve it with a note, once, and it goes back to the person (criterio 5.2).
Route::post('admin/{tenant:slug}/attendance/weeks/{week}/resolve', WeekResolutionController::class)->where('tenant', $notReserved)->whereUuid('week')->name('tenant.attendance.weeks.resolve');

// The road to the first mark: what each center, schedule, phone and the policy still need before 1 January 2027.
Route::get('admin/{tenant:slug}/attendance/setup', [AttendanceController::class, 'setup'])->where('tenant', $notReserved)->name('tenant.attendance.setup');

// The centers in use, a page at a time: whether their people can mark in them, their zones and their QR screens.
Route::get('admin/{tenant:slug}/attendance/centers', [AttendanceController::class, 'centers'])->where('tenant', $notReserved)->name('tenant.attendance.centers');

// A center of the registro: its zones (where its people may mark) and its QR screens. Zones are added and changed, never
// deleted: the marks taken in one point at it.
Route::get('admin/{tenant:slug}/attendance/centers/{workCenter}', [AttendanceController::class, 'center'])->where('tenant', $notReserved)->whereUuid('workCenter')->name('tenant.attendance.center');
Route::post('admin/{tenant:slug}/attendance/centers/{workCenter}/zones', [ZoneController::class, 'store'])->where('tenant', $notReserved)->whereUuid('workCenter')->name('tenant.attendance.zones.store');
Route::put('admin/{tenant:slug}/attendance/centers/{workCenter}/zones/{zone}', [ZoneController::class, 'update'])->where('tenant', $notReserved)->whereUuid(['workCenter', 'zone'])->name('tenant.attendance.zones.update');
// How a center's people mark: as the company's policy says, or in the field (no zone nor screen needed).
Route::put('admin/{tenant:slug}/attendance/centers/{workCenter}/mode', CenterModeController::class)->where('tenant', $notReserved)->whereUuid('workCenter')->name('tenant.attendance.centers.mode');
// A center's own rules out of zone, of the QR, of the lateness tolerance and of overtime (authorization and internal cap)
// (criterio 4.1): only while the owner lets the centers change them.
Route::put('admin/{tenant:slug}/attendance/centers/{workCenter}/rules', [CenterRulesController::class, 'update'])->where('tenant', $notReserved)->whereUuid('workCenter')->name('tenant.attendance.centers.rules');
// The places that match an address, to drop a zone there from the map; a few a minute, as Nominatim asks.
Route::get('admin/{tenant:slug}/attendance/places', PlaceController::class)->where('tenant', $notReserved)->middleware('throttle:20,1')->name('tenant.attendance.places');

// The QR screens of a center: issued with a link shown once, revoked (the row stays, with when).
Route::post('admin/{tenant:slug}/attendance/kiosks', [KioskController::class, 'store'])->where('tenant', $notReserved)->name('tenant.attendance.kiosks.store');
Route::post('admin/{tenant:slug}/attendance/kiosks/{kiosk}/reissue', [KioskController::class, 'reissue'])->where('tenant', $notReserved)->whereUuid('kiosk')->name('tenant.attendance.kiosks.reissue');
Route::patch('admin/{tenant:slug}/attendance/kiosks/{kiosk}', [KioskController::class, 'update'])->where('tenant', $notReserved)->whereUuid('kiosk')->name('tenant.attendance.kiosks.update');
Route::delete('admin/{tenant:slug}/attendance/kiosks/{kiosk}', [KioskController::class, 'destroy'])->where('tenant', $notReserved)->whereUuid('kiosk')->name('tenant.attendance.kiosks.destroy');

// The people's requests to correct their record: owner, hr and viewer read the queue; owner and hr resolve each request, once, those of a day together.
Route::get('admin/{tenant:slug}/attendance/corrections', [CorrectionController::class, 'index'])->where('tenant', $notReserved)->name('tenant.attendance.corrections.index');
Route::post('admin/{tenant:slug}/attendance/corrections/resolve', [CorrectionController::class, 'resolve'])->where('tenant', $notReserved)->name('tenant.attendance.corrections.resolve');

// The marks made without a connection (criterio 5.4): their tabs are those of the queue above (?status=offline|not_accepted).
// Owner and hr verify one, the selected ones, or say one is incorrect (a correction with the person's note).
Route::post('admin/{tenant:slug}/attendance/offline-marks/verify', [OfflineMarkController::class, 'verifyMany'])->where('tenant', $notReserved)->name('tenant.attendance.offline.verify-many');
Route::post('admin/{tenant:slug}/attendance/offline-marks/{mark}/verify', [OfflineMarkController::class, 'verify'])->where('tenant', $notReserved)->whereUuid('mark')->name('tenant.attendance.offline.verify');
Route::post('admin/{tenant:slug}/attendance/offline-marks/{mark}/reject', [OfflineMarkController::class, 'reject'])->where('tenant', $notReserved)->whereUuid('mark')->name('tenant.attendance.offline.reject');

// «Horas extra» (criterio 2.10): owner, hr and viewer read the days by state (?tab=pending|decided&search=); owner and hr
// authorize, or not, one or several at once, with a reason.
Route::get('admin/{tenant:slug}/attendance/overtime', [OvertimeController::class, 'index'])->where('tenant', $notReserved)->name('tenant.attendance.overtime.index');
Route::post('admin/{tenant:slug}/attendance/overtime/decisions', [OvertimeController::class, 'decide'])->where('tenant', $notReserved)->name('tenant.attendance.overtime.decide');

// A person of the registro: their week day by day with how each mark was taken, their last eight weeks, their requests and
// their schedule against what they do. Owner, hr and viewer read it; the zone and the meters, only who manages it.
Route::get('admin/{tenant:slug}/attendance/people/{employee}', [PersonController::class, 'show'])->where('tenant', $notReserved)->whereUuid('employee')->name('tenant.attendance.people.show');
// «También marca en»: the centers a person may also mark in besides their base one, up to 3 (criterio 4.2); who manages it only.
Route::put('admin/{tenant:slug}/attendance/people/{employee}/centers', PersonCentersController::class)->where('tenant', $notReserved)->whereUuid('employee')->name('tenant.attendance.people.centers');
// The badge of a person without a phone, for the center's tablet (criterio 5.5): issue or reissue it (its code flashed once, to
// be printed), revoke it, clear its PIN. Who manages attendance only, never on one's own record (criterio 5.4).
Route::post('admin/{tenant:slug}/attendance/people/{employee}/badge', [BadgeController::class, 'issue'])->where('tenant', $notReserved)->whereUuid('employee')->name('tenant.attendance.people.badge.issue');
Route::delete('admin/{tenant:slug}/attendance/people/{employee}/badge', [BadgeController::class, 'revoke'])->where('tenant', $notReserved)->whereUuid('employee')->name('tenant.attendance.people.badge.revoke');
Route::delete('admin/{tenant:slug}/attendance/people/{employee}/badge/pin', [BadgeController::class, 'clearPin'])->where('tenant', $notReserved)->whereUuid('employee')->name('tenant.attendance.people.badge.pin');

// Where one mark was taken, for its map: owner and hr only; each look goes to the audit trail, never the point (criterio 3.4).
Route::get('admin/{tenant:slug}/attendance/marks/{mark}/location', MarkLocationController::class)->where('tenant', $notReserved)->whereUuid('mark')->name('tenant.attendance.marks.location');

// RH corrects a mark with no request first, from the report: to another time or voided, always with a note (criterio 5.4).
Route::post('admin/{tenant:slug}/attendance/marks/{mark}/correct', MarkCorrectionController::class)->where('tenant', $notReserved)->whereUuid('mark')->name('tenant.attendance.marks.correct');
// RH adds a mark a person forgot, with no request first: the end of the last day of a person who left, above all (ASI-M6).
Route::post('admin/{tenant:slug}/attendance/people/{employee}/marks', MarkAdditionController::class)->where('tenant', $notReserved)->whereUuid('employee')->name('tenant.attendance.marks.add');

// The company's policy: what a mark out of zone does, the accuracy asked of a position, the QR on site, the trusted browser
// and how long the records are kept.
Route::get('admin/{tenant:slug}/attendance/policy', [PolicyController::class, 'show'])->where('tenant', $notReserved)->name('tenant.attendance.policy.show');
Route::put('admin/{tenant:slug}/attendance/policy', [PolicyController::class, 'update'])->where('tenant', $notReserved)->name('tenant.attendance.policy.update');
// «Los centros pueden cambiarla» (criterio 4.1): the owner's alone.
Route::put('admin/{tenant:slug}/attendance/policy/centers', [CenterRulesController::class, 'allow'])->where('tenant', $notReserved)->name('tenant.attendance.policy.centers');

// The people's agreed weekly schedules (criterio 2.6). {employee} is a person of the company's roster, by id.
Route::get('admin/{tenant:slug}/attendance/schedules', [ScheduleController::class, 'index'])->where('tenant', $notReserved)->name('tenant.attendance.schedules.index');
// The people who have a schedule, searched by name, each with it: to copy one in RH's form («Igual que …»).
Route::get('admin/{tenant:slug}/attendance/schedules/options', [ScheduleController::class, 'options'])->where('tenant', $notReserved)->name('tenant.attendance.schedules.options');
Route::put('admin/{tenant:slug}/attendance/schedules', [ScheduleController::class, 'bulk'])->where('tenant', $notReserved)->name('tenant.attendance.schedules.bulk');
Route::put('admin/{tenant:slug}/attendance/schedules/{employee}', [ScheduleController::class, 'update'])->where('tenant', $notReserved)->whereUuid('employee')->name('tenant.attendance.schedules.update');

// The report for the authority (LFT art. 132-XXXIV): one center and a period, as a CSV for the inspector. Owner and hr only.
Route::get('admin/{tenant:slug}/attendance/report', [ReportController::class, 'show'])->where('tenant', $notReserved)->name('tenant.attendance.report');
Route::get('admin/{tenant:slug}/attendance/report/print', [ReportController::class, 'print'])->where('tenant', $notReserved)->name('tenant.attendance.report.print');
Route::get('admin/{tenant:slug}/attendance/report/export', [ReportController::class, 'export'])->where('tenant', $notReserved)->name('tenant.attendance.report.export');
Route::get('admin/{tenant:slug}/attendance/report/json', [ReportController::class, 'json'])->where('tenant', $notReserved)->name('tenant.attendance.report.json');
// The PDF (Séptima V): asked here and prepared in the background; downloaded within 24 hours by whoever asked.
Route::post('admin/{tenant:slug}/attendance/report/pdf', [ReportPdfController::class, 'store'])->where('tenant', $notReserved)->name('tenant.attendance.report.pdf');
Route::get('admin/{tenant:slug}/attendance/report/pdf/{pdf}', [ReportPdfController::class, 'download'])->where('tenant', $notReserved)->whereUuid('pdf')->name('tenant.attendance.report.pdf.download');
