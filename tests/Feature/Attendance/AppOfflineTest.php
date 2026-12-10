<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\SignerType;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceOfflineMark;
use App\Modules\Attendance\Support\OfflineChallenge;
use App\Modules\Attendance\Support\OfflineTicket;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use App\Modules\WorkerAccess\Support\KeyAppPhoneSignatures;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\SoftDeviceKey;

mutates(KeyAppPhoneSignatures::class);

/*
 * Marks the app makes without a connection (contract docs/api/jornada.md §4): the session hands out tickets, the phone signs each
 * mark with its key (`offline:` and the challenge of the mark), and the delivery goes with no session at all.
 */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-02 12:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    agreementAccepted($this->ana->id);
    $this->phone = new SoftDeviceKey;
    $this->deviceKeyId = Str::uuid()->toString();
    $this->key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'public_key' => $this->phone->publicKey(), 'credential_id' => "device:{$this->deviceKeyId}"]);
    $this->travelTo(CarbonImmutable::parse('2026-11-09 15:00:00', 'UTC'));
});

/**
 * One mark of the delivery as the app sends it, signed by `$phone` (the session's by default) with `$prefix`.
 *
 * @param  array<string, mixed>  $o
 * @return array<string, mixed>
 */
function appOfflineItem(array $o = []): array
{
    $person = $o['person'] ?? test()->ana;
    $declared = CarbonImmutable::parse('2026-11-09 14:00:00', 'UTC')->getTimestamp();
    $now = CarbonImmutable::now();
    test()->travelTo(CarbonImmutable::parse('2026-11-09 13:00:00', 'UTC'));
    $ticket = resolve(OfflineTicket::class)->batch($person->id)[0]['ticket'];
    test()->travelTo($now);
    $challenge = OfflineChallenge::hash(OfflineChallenge::canonical(test()->tenant->id, $person->id, test()->plant->id, MarkType::Start, null, $declared, 1943271, -9913320, 10, 1, 0, null, $ticket));

    return [
        'seq' => 0,
        'type' => 'start',
        'ticket' => $ticket,
        'center_id' => test()->plant->id,
        'declared_at' => $declared,
        // A position, as the app always sends one: none is a rejection (Victor, 2026-12-10).
        'lat_e5' => 1943271,
        'lng_e5' => -9913320,
        'accuracy_m' => 10,
        'agreement_version' => 1,
        'signer' => 'app_key',
        'device_key_id' => $o['deviceKeyId'] ?? test()->deviceKeyId,
        'signature' => ($o['phone'] ?? test()->phone)->sign(($o['prefix'] ?? 'offline:').$challenge),
    ];
}

/** @param  array<string, mixed>  $body */
function appOfflineDeliver(array $body): TestResponse
{
    return test()->postJson('/api/worker/v1/companies/acme/punch/offline', $body, ['X-App-Version' => '1.0.0']);
}

it('hands the session a batch of tickets and what the phone needs to mark without a connection', function (): void {
    $token = AppSessions::open($this->key)['token'];

    $given = $this->postJson('/api/worker/v1/companies/acme/punch/offline/tickets', [], ['X-App-Version' => '1.0.0', 'Authorization' => "Bearer {$token}"])
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    expect($given->json('tickets'))->toHaveCount(config()->integer('attendance.offline.ticket_batch'))
        ->and(resolve(OfflineTicket::class)->verify($given->json('tickets.0.ticket'))['employee_id'] ?? null)->toBe($this->ana->id)
        ->and($given->json('context.employeeId'))->toBe($this->ana->id)
        ->and($given->json('context.centerId'))->toBe($this->plant->id);
});

it('takes a mark signed by the phone of the app with no session, keeps who signed it and gives new tickets', function (): void {
    config(['session.driver' => 'database']);

    $delivered = appOfflineDeliver(['items' => [appOfflineItem()]])->assertOk()->assertHeaderMissing('Set-Cookie');

    $kept = AttendanceOfflineMark::query()->sole();
    expect($delivered->json('results'))->toBe([['seq' => 0, 'status' => 'received']])
        ->and($delivered->json('tickets'))->not->toBeEmpty()
        ->and($kept->signer_type)->toBe(SignerType::AppKey)
        ->and($kept->signer_id)->toBe($this->key->id)
        ->and(AttendanceMark::query()->sole()->employee_id)->toBe($this->ana->id)
        ->and(DB::table('sessions')->count())->toBe(0);
});

it('takes nothing signed by another phone, for another purpose or naming another key', function (array $o): void {
    $delivered = appOfflineDeliver(['items' => [appOfflineItem($o)]])->assertOk();

    expect($delivered->json('results.0.status'))->not->toBe('received')
        ->and($delivered->json())->not->toHaveKey('tickets')
        ->and(AttendanceMark::query()->count())->toBe(0);
})->with([
    'another phone' => [fn () => ['phone' => new SoftDeviceKey]],
    'a signature made to mark online' => [['prefix' => 'mark:']],
    'a key that does not exist' => [fn () => ['deviceKeyId' => Str::uuid()->toString()]],
]);

it('takes nothing signed by the phone of somebody else on the person\'s ticket', function (): void {
    $bruno = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $brunoPhone = new SoftDeviceKey;
    $brunoKey = Str::uuid()->toString();
    WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $bruno->id, 'public_key' => $brunoPhone->publicKey(), 'credential_id' => "device:{$brunoKey}"]);

    $delivered = appOfflineDeliver(['items' => [appOfflineItem(['phone' => $brunoPhone, 'deviceKeyId' => $brunoKey])]])->assertOk();

    expect($delivered->json('results.0.status'))->not->toBe('received')
        ->and(AttendanceMark::query()->count())->toBe(0);
});

it('takes a mark of a phone removed after its ticket, and none of a phone removed before', function (string $removed, bool $taken): void {
    $this->key->update(['revoked_at' => CarbonImmutable::parse($removed, 'UTC')]);

    appOfflineDeliver(['items' => [appOfflineItem()]])->assertOk();

    expect(AttendanceMark::query()->count())->toBe($taken ? 1 : 0);
})->with([
    'after the mark' => ['2026-11-09 14:30:00', true],
    'at the ticket' => ['2026-11-09 13:00:00', false],
]);

it('refuses an app mark without the id of its key or its signature', function (string $field): void {
    $item = appOfflineItem();
    unset($item[$field]);

    appOfflineDeliver(['items' => [$item]])->assertUnprocessable();
})->with(['device_key_id', 'signature']);

it('asks a session for tickets, and the delivery for the version of the app', function (): void {
    $this->postJson('/api/worker/v1/companies/acme/punch/offline/tickets', [], ['X-App-Version' => '1.0.0'])->assertUnauthorized();
    $this->postJson('/api/worker/v1/companies/acme/punch/offline', ['items' => [appOfflineItem()]])->assertStatus(426);
});
