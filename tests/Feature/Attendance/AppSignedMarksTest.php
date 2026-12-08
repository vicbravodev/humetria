<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Http\Controllers\AppSignedController;
use App\Modules\Attendance\Http\Requests\AppPageRequest;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Attendance\Models\MarkReview;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerBadge;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\SoftDeviceKey;

mutates(AppSignedController::class, AppPageRequest::class);

/*
 * «Mis firmas» in the app (contract docs/api/firmas.md §4): the marks the person signed, newest first, with how and whether RH
 * reviewed one made without a connection; and the corrections they asked for, with where each stands.
 */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López']);
    $phone = new SoftDeviceKey;
    $this->key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'public_key' => $phone->publicKey()]);
    $this->token = AppSessions::open($this->key)['token'];
});

function signedApi(string $path): TestResponse
{
    return test()->getJson('/api/worker/v1/companies/acme/'.$path, ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token]);
}

/** @param  array<string, mixed>  $attributes */
function anasMark(string $at, array $attributes = []): AttendanceMark
{
    return AttendanceMark::factory()->create(['tenant_id' => test()->tenant->id, 'work_center_id' => test()->plant->id, 'employee_id' => test()->ana->id,
        'credential_id' => test()->key->id, 'marked_at' => CarbonImmutable::parse($at, 'UTC'), ...$attributes]);
}

it('lists the marks the person signed, newest first, at the clock of where each was taken', function (): void {
    $start = anasMark('2026-12-08 15:01:00');
    $back = anasMark('2026-12-05 21:02:00', ['type' => MarkType::BreakEnd, 'method' => MarkMethod::OfflineQr, 'credential_id' => null]);
    MarkReview::factory()->create(['tenant_id' => $this->tenant->id, 'mark_id' => $back->id]);
    $tijuana = anasMark('2026-12-05 02:30:00', ['type' => MarkType::End, 'timezone' => 'America/Tijuana', 'method' => MarkMethod::Geofence]);

    $listed = signedApi('marks/signed')->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    expect($listed->json())->toBe([
        'marks' => [
            ['id' => $start->id, 'type' => 'start', 'day' => '2026-12-08', 'time' => '09:01', 'at' => '2026-12-08T15:01:00Z', 'method' => 'qr_and_geofence', 'review' => null],
            ['id' => $back->id, 'type' => 'break_end', 'day' => '2026-12-05', 'time' => '15:02', 'at' => '2026-12-05T21:02:00Z', 'method' => 'offline_qr', 'review' => 'verified'],
            ['id' => $tijuana->id, 'type' => 'end', 'day' => '2026-12-04', 'time' => '18:30', 'at' => '2026-12-05T02:30:00Z', 'method' => 'geofence', 'review' => null],
        ],
        'nextPage' => null,
    ]);
});

it('lists no mark the person did not sign, nor anybody else\'s', function (): void {
    anasMark('2026-12-08 15:01:00');
    $original = anasMark('2026-12-07 15:01:00');
    AttendanceMark::factory()->correcting($original)->create(['method' => MarkMethod::Correction, 'credential_id' => null, 'marked_at' => now()->subDay()]);
    $badge = WorkerBadge::factory()->withPin()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $kiosk = KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    anasMark('2026-12-06 15:00:00', ['method' => MarkMethod::KioskBadge, 'credential_id' => null, 'badge_id' => $badge->id, 'kiosk_id' => $kiosk->id]);
    $luis = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $luisKey = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $luis->id]);
    AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'employee_id' => $luis->id, 'credential_id' => $luisKey->id]);

    expect(signedApi('marks/signed')->assertOk()->json('marks'))->toHaveCount(2);
});

it('gives 30 marks a page and reads a page in two queries', function (int $count, ?int $next): void {
    foreach (range(1, $count) as $minute) {
        anasMark('2026-12-01 15:00:00', ['marked_at' => CarbonImmutable::parse('2026-12-01 15:00:00', 'UTC')->addMinutes($minute)]);
    }
    DB::enableQueryLog();

    $first = signedApi('marks/signed')->assertOk();

    expect($first->json('marks'))->toHaveCount(min($count, 30))->and($first->json('nextPage'))->toBe($next)
        ->and(collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'attendance_mark'))->count())->toBe(2);

    if ($next !== null) {
        expect(signedApi('marks/signed?page=2')->assertOk()->json('marks'))->toHaveCount($count - 30);
    }
})->with([
    'exactly a page' => [30, null],
    'one more' => [31, 2],
]);

it('lists the corrections the person asked for, newest first, with where each stands', function (): void {
    $first = CorrectionRequest::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'type' => MarkType::End,
        'day' => '2026-11-30', 'status' => CorrectionStatus::Rejected, 'resolved_by' => User::factory()->create()->id, 'resolved_at' => now(), 'note' => 'Ya estaba bien.', 'created_at' => CarbonImmutable::parse('2026-12-01 16:00:00', 'UTC')]);
    $later = CorrectionRequest::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id,
        'day' => '2026-12-07', 'created_at' => CarbonImmutable::parse('2026-12-07 20:00:00', 'UTC')]);
    CorrectionRequest::factory()->create(['tenant_id' => $this->tenant->id]);

    expect(signedApi('corrections')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json())->toBe([
        'corrections' => [
            ['id' => $later->id, 'type' => 'start', 'day' => '2026-12-07', 'status' => 'pending', 'requestedAt' => '2026-12-07T20:00:00Z'],
            ['id' => $first->id, 'type' => 'end', 'day' => '2026-11-30', 'status' => 'rejected', 'requestedAt' => '2026-12-01T16:00:00Z'],
        ],
        'nextPage' => null,
    ]);
});

it('gives the day of the time proposed to a correction kept before its day was', function (): void {
    CorrectionRequest::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'day' => null, 'proposed_at' => CarbonImmutable::parse('2026-12-02 03:00:00', 'UTC')]);

    expect(signedApi('corrections')->json('corrections.0.day'))->toBe('2026-12-01');
});

it('refuses a page that is not one', function (string $path): void {
    signedApi($path)->assertUnprocessable()->assertExactJson(['code' => 'invalid_request']);
})->with(['marks/signed?page=0', 'corrections?page=dos', 'marks/signed?page=1001']);
