<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Attendance\Support\OfflineChallenge;
use App\Modules\Attendance\Support\OfflineTicket;
use App\Modules\Attendance\Support\QrToken;
use App\Modules\Attendance\Support\WeekDigest;
use App\Modules\Attendance\Support\WeekPeriod;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Models\WorkerDeviceKey;
use App\Modules\WorkerAccess\Notifications\WorkerInvitation;
use App\Modules\WorkerAccess\Support\OfflinePasses;
use App\Modules\WorkerAccess\Support\WebAuthnCeremony;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\Support\OfflineDeliveries;
use Tests\Support\PortalSigning;
use Tests\Support\SoftAuthenticator;
use Tests\Support\SoftDeviceKey;

beforeEach(function (): void {
    $this->logPath = storage_path('logs/attendance-privacy-'.getmypid().'.log');
    File::delete($this->logPath);
    config(['logging.default' => 'single', 'logging.channels.single.path' => $this->logPath, 'logging.channels.single.level' => 'debug']);
    Log::forgetChannel('single');
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    Notification::fake();
});

afterEach(function (): void {
    File::delete($this->logPath);
});

/**
 * A request of the phone in the session `$session`, signed with a challenge of `$optionsRoute`.
 *
 * @param  array<string, mixed>  $body
 */
function privacySigned(SoftAuthenticator $phone, string $userHandle, string $session, string $optionsRoute, string $url, array $body): TestResponse
{
    $cookie = config()->string('session.cookie');
    $options = test()->withCredentials()->withCookie($cookie, $session)->postJson(route($optionsRoute, 'acme'))->assertOk()->json();

    return test()->withCredentials()->withCookie($cookie, $session)->postJson($url, ['credential' => $phone->get($options, $userHandle), ...$body]);
}

it('logs no position, credential, screen code, access link or kiosk token along a whole marking flow, rejections included', function (): void {
    // Monday 2 November 2026, 08:00 in Mexico City.
    $this->travelTo(CarbonImmutable::parse('2026-11-02 14:00:00', 'UTC'));
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    workIn($tenant);
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    AttendanceZone::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'latitude' => 19.432712, 'longitude' => -99.133298, 'radius_m' => 50]);
    $ana = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Ana López', 'email' => 'ana@acme.test']);
    $hr = memberOf($tenant, TenantRole::Hr);
    $cookie = config()->string('session.cookie');
    $phone = new SoftAuthenticator;

    // RH puts a screen at the plant and invites Ana.
    $this->actingAs($hr)->post(route('tenant.attendance.kiosks.store', 'acme'), ['work_center_id' => $plant->id, 'name' => 'Entrada'])->assertRedirect();
    $kioskLink = (string) session('inertia.flash_data.kioskLink');
    $this->from(route('tenant.worker-access.index', 'acme'))->post(route('tenant.worker-access.invite', 'acme'), ['employee_id' => $ana->id])->assertRedirect();
    $accessUrl = '';
    Notification::assertSentOnDemand(WorkerInvitation::class, function (WorkerInvitation $notification, array $channels, AnonymousNotifiable $notifiable) use (&$accessUrl): bool {
        $accessUrl = (string) $notification->toMail($notifiable)->actionUrl;

        return true;
    });
    $accessToken = basename($accessUrl);
    auth()->logout();

    // The screen opens its link and shows its code.
    $activated = $this->get($kioskLink)->assertRedirect();
    $kioskSecret = (string) $activated->getCookie('attendance_kiosk')?->getValue();
    $qr = (string) $this->withCredentials()->withCookie('attendance_kiosk', $kioskSecret)->getJson(route('attendance.device.kiosk.qr', 'acme'))->assertOk()->json('token');

    // Ana opens her link and creates her key on her phone.
    $this->post(route('worker.link.open', ['acme', $accessToken]))->assertRedirect(route('worker.key.show', 'acme'));
    $options = $this->postJson(route('worker.key.options', 'acme'))->assertOk()->json();
    $this->postJson(route('worker.key.store', 'acme'), ['label' => 'iPhone', 'credential' => $phone->create($options)])->assertOk();
    $device = WorkerCredential::query()->sole();

    // She accepts the agreement and marks her start at the door and her end in the afternoon.
    $session = $this->get(route('attendance.device.punch.show', ['acme', 'q' => $qr]))->assertOk()->getCookie($cookie)?->getValue() ?? '';
    // The agreement is signed apart, with a stroke and her key, before her first mark.
    $begun = $this->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.agreement.options', 'acme'), ['stroke' => PortalSigning::STROKE, 'version' => 1])->assertOk()->json();
    $this->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.agreement.accept', 'acme'), ['pending' => $begun['pending'], 'credential' => $phone->get($begun['options'], $ana->id)])->assertOk();
    $position = ['lat' => 19.4327, 'lng' => -99.1332, 'accuracy' => 12];
    // First she is turned away: outside every zone (about 111 m north), then with a code that is not the screen's.
    $badQr = str_repeat('f', 64);
    privacySigned($phone, $ana->id, $session, 'attendance.device.punch.options', route('attendance.device.punch.store', 'acme'), ['mark_type' => 'start', 'q' => $qr, 'lat' => 19.4336, 'lng' => -99.1332, 'accuracy' => 12])->assertUnprocessable();
    privacySigned($phone, $ana->id, $session, 'attendance.device.punch.options', route('attendance.device.punch.store', 'acme'), ['mark_type' => 'start', 'q' => $badQr, ...$position])->assertUnprocessable();
    privacySigned($phone, $ana->id, $session, 'attendance.device.punch.options', route('attendance.device.punch.store', 'acme'), ['mark_type' => 'start', 'q' => $qr, ...$position])->assertOk();
    $this->travel(9)->hours();
    $qrLater = (string) $this->withCredentials()->withCookie('attendance_kiosk', $kioskSecret)->getJson(route('attendance.device.kiosk.qr', 'acme'))->assertOk()->json('token');
    privacySigned($phone, $ana->id, $session, 'attendance.device.punch.options', route('attendance.device.punch.store', 'acme'), ['mark_type' => 'end', 'q' => $qrLater, ...$position])->assertOk();

    // A week later she reads and confirms her week, then asks to correct her start.
    $this->travelTo(CarbonImmutable::parse('2026-11-09 18:00:00', 'UTC'));
    $week = WeekPeriod::ofDate(CarbonImmutable::parse('2026-11-02'), 'America/Mexico_City');
    $session = $this->get(route('attendance.device.week.show', 'acme'))->assertOk()->getCookie($cookie)?->getValue() ?? '';
    // Reading with her key opens her session with a new id: the phone follows it, as the browser does.
    $session = privacySigned($phone, $ana->id, $session, 'attendance.device.week.options', route('attendance.device.week.read', 'acme'), ['start' => '2026-11-02'])->assertOk()->getCookie($cookie)?->getValue() ?? $session;
    // Her answer leaves its acta: begun for who read the week here, signed with her key.
    $begun = $this->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.week.confirm', ['acme', '2026-11-02']), ['digest' => WeekDigest::of($ana->id, $week)])->assertOk()->json();
    $this->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.week.confirm', ['acme', '2026-11-02']), ['pending' => $begun['pending'], 'credential' => $phone->get($begun['options'], $ana->id)])->assertOk();
    $start = AttendanceMark::query()->orderBy('marked_at')->firstOrFail();
    privacySigned($phone, $ana->id, $session, 'attendance.device.correction.options', route('attendance.device.correction.store', 'acme'), [
        'changes' => [['mark_id' => $start->id, 'mark_type' => 'start', 'proposed_at' => '2026-11-02 07:55']], 'reason' => 'Llegué antes, el QR no cargaba.', 'start' => '2026-11-02',
    ])->assertOk();

    // RH approves it and downloads the report.
    $this->actingAs($hr)->from(route('tenant.attendance.corrections.index', 'acme'))
        ->post(route('tenant.attendance.corrections.resolve', 'acme'), ['decisions' => [['id' => CorrectionRequest::query()->sole()->id, 'approve' => true]]])->assertRedirect();
    $this->get(route('tenant.attendance.report.export', ['acme', 'center' => $plant->id, 'from' => '2026-11-02', 'to' => '2026-11-08']))->assertOk()->streamedContent();

    $log = File::get($this->logPath);
    expect(substr_count($log, '"attendance.mark_rejected"'))->toBe(2);
    foreach (['attendance.kiosk_issued', 'worker_access.link_issued', 'attendance.kiosk_activated', 'worker_access.key_registered', 'attendance.agreement_accepted', 'attendance.mark_recorded', 'attendance.week_confirmed', 'attendance.correction_requested', 'attendance.correction_resolved', 'attendance.report_exported'] as $event) {
        expect($log)->toContain("\"{$event}\"");
    }
    expect($log)
        // The whole coordinates: a short prefix like '19.43' matches a log timestamp such as `…:19.4312`, with nothing leaked.
        ->not->toContain('19.4327')->not->toContain('19.4336')->not->toContain('-99.1332')
        ->not->toContain($device->credential_id)->not->toContain($device->public_key)
        ->not->toContain($qr)->not->toContain($qrLater)->not->toContain($badQr)
        ->not->toContain($accessToken)
        ->not->toContain(basename($kioskLink))->not->toContain($kioskSecret);
});

it('logs no code of a new screen nor its hash, typed right or wrong, from issuing it to opening the screen', function (): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    workIn($tenant);
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);

    $this->actingAs(memberOf($tenant, TenantRole::Hr))->post(route('tenant.attendance.kiosks.store', 'acme'), ['work_center_id' => $plant->id, 'name' => 'Entrada'])->assertRedirect();
    $code = (string) session('inertia.flash_data.kioskHandoff.code');
    $hash = (string) KioskDevice::query()->sole()->code_hash;
    $wrong = sprintf('%06d', ((int) $code + 1) % 1_000_000);
    auth()->logout();
    $this->post(route('attendance.device.kiosk.redeem', 'acme'), ['activation_code' => $wrong])->assertRedirect();
    $this->post(route('attendance.device.kiosk.redeem', 'acme'), ['activation_code' => $code])->assertRedirect(route('attendance.device.kiosk.show', 'acme'));

    $log = File::get($this->logPath);
    foreach (['attendance.kiosk_code_issued', 'attendance.kiosk_code_refused', 'attendance.kiosk_activated'] as $event) {
        expect($log)->toContain("\"{$event}\"");
    }
    expect($code)->toMatch('/^\d{6}$/')
        ->and($log)->not->toContain($code)->not->toContain($wrong)->not->toContain($hash)
        ->and(AuditEntry::query()->get()->toJson())->not->toContain($code)->not->toContain($hash);
});

it('logs and audits no badge code, PIN, ticket nor screen secret along the tablet\'s flow, from issuing the badge to answering the week, refusals and a lock included', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($tenant);
    $plant = WorkCenter::factory()->for($tenant)->create();
    $ana = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);
    $secret = 'the-secret-of-the-screen-in-its-cookie';
    KioskDevice::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'token_hash' => KioskDevice::hashToken($secret), 'activated_at' => now(), 'may_punch' => true]);
    memberOf($tenant, TenantRole::Owner);
    $this->actingAs(memberOf($tenant, TenantRole::Hr))->post(route('tenant.attendance.people.badge.issue', ['acme', $ana->id]))->assertRedirect();
    $code = (string) session('inertia.flash_data.badge.code');
    auth()->logout();
    $tablet = fn (string $step, array $body): TestResponse => $this->withCredentials()->withCookie('attendance_kiosk', $secret)->postJson("/a/acme/kiosk/{$step}", $body);

    $sign = fn (string $step, array $body): TestResponse => $this->withCredentials()->withCookie('attendance_kiosk', $secret)->postJson("/a/acme/sign/{$step}", $body);

    $first = $tablet('first', ['badge' => $code, 'pin' => '482913', 'pin_confirmation' => '482913'])->assertOk();
    // The agreement is signed at «Documentos por firmar» of the same screen, then she identifies again to mark.
    $listed = $sign('identify', ['badge' => $code, 'pin' => '482913'])->assertOk();
    $opened = $sign('open', ['ticket' => $listed->json('ticket'), 'kind' => 'attendance.agreement', 'reference' => (string) $first->json('agreement.version')])->assertOk();
    $sign('sign', ['ticket' => $opened->json('ticket'), 'badge' => $code, 'pin' => '482913', 'stroke' => PortalSigning::STROKE])->assertOk();
    $accepted = $tablet('identify', ['badge' => $code, 'pin' => '482913'])->assertOk();
    $refused = $tablet('mark', ['ticket' => $accepted->json('ticket'), 'type' => 'end'])->assertStatus(422);
    $marked = $tablet('mark', ['ticket' => $refused->json('ticket'), 'type' => 'start', 'lat' => 19.4327, 'lng' => -99.1332, 'accuracy' => 20])->assertOk();
    $week = $tablet('week', ['ticket' => $marked->json('ticket')])->assertOk();
    $tablet('week/dispute', ['ticket' => $week->json('ticket'), 'which' => 'previous', 'digest' => $week->json('digest'), 'reason' => 'No vine el lunes y dice que sí.'])->assertOk();
    foreach (range(1, 5) as $try) {
        $tablet('identify', ['badge' => $code, 'pin' => '111111'])->assertStatus(422);
    }

    $log = File::get($this->logPath);
    foreach (['worker_access.badge_issued', 'attendance.badge_issued', 'attendance.agreement_accepted', 'attendance.kiosk_mark_rejected', 'attendance.mark_recorded', 'attendance.week_disputed', 'attendance.kiosk_badge_refused', 'worker_access.badge_locked'] as $event) {
        expect($log)->toContain("\"{$event}\"");
    }
    $tickets = [$first->json('ticket'), $listed->json('ticket'), $opened->json('ticket'), $accepted->json('ticket'), $refused->json('ticket'), $marked->json('ticket'), $week->json('ticket')];
    // A PIN as a value of its own (quoted): six digits alone could turn up inside an id or a time by chance.
    expect($code)->toMatch('/^[0-9A-Z]{12}$/')
        ->and($log)->not->toContain($code)->not->toContain('"482913"')->not->toContain('"111111"')->not->toContain($secret)->not->toContain(KioskDevice::hashToken($secret));
    expect(AuditEntry::query()->get()->toJson())->not->toContain($code);
    foreach ($tickets as $ticket) {
        expect($ticket)->toBeString()->and($log)->not->toContain((string) $ticket);
    }
});

it('logs no ticket, screen code, position, note, pass, signature or credential along a delivery of offline marks, refusals included', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-02 12:00:00', 'UTC'));
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($tenant);
    $plant = WorkCenter::factory()->for($tenant)->create();
    $other = WorkCenter::factory()->for($tenant)->create();
    $ana = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);
    $phone = new SoftAuthenticator;
    $ceremony = resolve(WebAuthnCeremony::class);
    $registered = $ceremony->verifyRegistration($ana->id, $phone->create($ceremony->registrationOptions($ana->id, 'Ana')));
    $credential = WorkerCredential::factory()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'credential_id' => $registered->credentialId, 'public_key' => $registered->publicKey,
        'sign_count' => $registered->signCount, 'backup_eligible' => $registered->backupEligible, 'backup_state' => $registered->backupState,
    ]);
    $deviceKey = new SoftDeviceKey;
    $key = WorkerDeviceKey::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'public_key' => $deviceKey->publicKey()]);
    agreementAccepted($ana->id);
    $this->travelTo(CarbonImmutable::parse('2026-11-09 15:00:00', 'UTC'));
    $pass = OfflinePasses::issue($key);
    $ticket = function () use ($ana): string {
        $now = CarbonImmutable::now();
        test()->travelTo(CarbonImmutable::parse('2026-11-09 13:00:00', 'UTC'));
        $ticket = resolve(OfflineTicket::class)->batch($ana->id)[0]['ticket'];
        test()->travelTo($now);

        return $ticket;
    };
    $qr = QrToken::issue($tenant->id, $plant->id, CarbonImmutable::parse('2026-11-09 13:50:00', 'UTC'));

    // Five marks of one delivery: accepted with a QR, a note and a position; rejected for the center; by the key of the device
    // with its pass; one signed wrong; and one with a ticket that is not ours.
    $mark = function (MarkType $type, int $seq, string $declared, string $center, string $ticket, ?string $qr, string $signer, bool $tamper = false) use ($tenant, $ana, $phone, $deviceKey, $key, $pass): array {
        $at = CarbonImmutable::parse("2026-11-09 {$declared}", 'UTC')->getTimestamp();
        $challenge = OfflineChallenge::hash(OfflineChallenge::canonical($tenant->id, $ana->id, $center, $type, $qr, $at, 1943271, -9913320, 10, 1, $seq, $signer === 'device_key' ? $pass['passId'] : null, $ticket));

        return [
            'seq' => $seq, 'type' => $type->value, 'ticket' => $ticket, 'center_id' => $center, 'declared_at' => $at,
            ...($qr === null ? [] : ['qr' => $qr]), 'lat_e5' => 1943271, 'lng_e5' => -9913320, 'accuracy_m' => 10, 'justification' => 'Me sentí mal y fui al médico.', 'agreement_version' => 1, 'signer' => $signer,
            ...($signer === 'passkey'
                ? ['credential' => $phone->get(['challenge' => Base64UrlSafe::encodeUnpadded($challenge)], $ana->id, tamper: $tamper)]
                : ['device_key_id' => $key->id, 'signature' => $deviceKey->sign($challenge), 'pass' => $pass['pass']]),
        ];
    };
    $accepted = $mark(MarkType::Start, 0, '14:00:00', $plant->id, $ticket(), $qr, 'passkey');
    $wrongCenter = $mark(MarkType::End, 1, '14:10:00', $other->id, $ticket(), null, 'passkey');
    $byKey = $mark(MarkType::End, 2, '14:20:00', $plant->id, $ticket(), null, 'device_key');
    $forged = $mark(MarkType::BreakStart, 3, '14:30:00', $plant->id, $ticket(), null, 'passkey', tamper: true);
    $foreign = [...$accepted, 'seq' => 4, 'ticket' => 'v1.'.str_repeat('a', 200).'.'.str_repeat('b', 30)];

    $response = $this->postJson(route('attendance.device.punch.offline', 'acme'), ['items' => [$accepted, $wrongCenter, $byKey, $forged, $foreign]])->assertOk();
    $this->postJson(route('attendance.device.tickets', 'acme'), ['ticket' => $accepted['ticket'], 'queue' => ['count' => 4, 'oldest_age_minutes' => 190]])->assertOk();

    expect(array_column($response->json('results'), 'status'))->toBe(['received', 'rejected', 'received', 'rejected', 'rejected']);

    $log = File::get($this->logPath);
    foreach (['attendance.offline_mark_received', 'attendance.offline_mark_rejected', 'attendance.offline_queue_reported'] as $event) {
        expect($log)->toContain("\"{$event}\"");
    }
    expect($log)->toContain('"queue_age_minutes"')->toContain('"interval_minutes"')
        ->not->toContain($accepted['ticket'])->not->toContain($byKey['ticket'])->not->toContain($wrongCenter['ticket'])->not->toContain($forged['ticket'])
        ->not->toContain($qr)->not->toContain('Me sentí mal')
        ->not->toContain('19.43271')->not->toContain('-99.1332')->not->toContain('1943271')->not->toContain('-9913320')
        ->not->toContain($pass['pass'])->not->toContain($byKey['signature'])->not->toContain($forged['credential']['response']['signature'])
        ->not->toContain($accepted['credential']['response']['signature'])->not->toContain($credential->credential_id)->not->toContain($key->id);
});

it('logs and audits nothing of what RH writes when it reviews the marks made without a connection', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($tenant);
    $plant = WorkCenter::factory()->for($tenant)->create();
    $ana = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Ana López']);
    $hr = memberOf($tenant, TenantRole::Hr);
    $verified = OfflineDeliveries::accepted($ana, '2026-11-02 08:13', justification: 'Estuve en urgencias con mi hijo');
    $many = [OfflineDeliveries::accepted($ana, '2026-11-03 08:13')->mark_id, OfflineDeliveries::accepted($ana, '2026-11-04 08:13')->mark_id];
    $incorrect = OfflineDeliveries::accepted(EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Beatriz Soto']), '2026-11-05 08:13');
    $this->actingAs($hr)->from(route('tenant.attendance.corrections.index', 'acme'));

    $this->post(route('tenant.attendance.offline.verify', ['acme', $verified->mark_id]), ['note' => 'Confirmado con su jefa Marisol'])->assertSessionHasNoErrors();
    $this->post(route('tenant.attendance.offline.verify-many', 'acme'), ['ids' => $many])->assertSessionHasNoErrors();
    $this->post(route('tenant.attendance.offline.reject', ['acme', $incorrect->mark_id]), ['note' => 'La cámara la muestra entrando tarde', 'corrected_at' => '2026-11-05 07:41'])->assertSessionHasNoErrors();

    $log = File::get($this->logPath);
    $audit = json_encode(AuditEntry::query()->get(), JSON_THROW_ON_ERROR);
    expect(substr_count($log, '"attendance.offline_mark_reviewed"'))->toBe(4)
        ->and(AuditEntry::query()->where('event', 'attendance.offline_mark_reviewed')->count())->toBe(4);
    foreach ([$log, $audit] as $text) {
        expect($text)->not->toContain('urgencias')->not->toContain('Marisol')->not->toContain('cámara')->not->toContain('07:41')->not->toContain('08:13')
            ->not->toContain('13:41')->not->toContain('14:13');
    }
});

it('logs and audits who looked at where a person marked with ids only, never the point', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($tenant);
    $plant = WorkCenter::factory()->for($tenant)->create();
    $zone = AttendanceZone::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'latitude' => 19.432712, 'longitude' => -99.133298]);
    $ana = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);
    $mark = AttendanceMark::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'work_center_id' => $plant->id, 'zone_id' => $zone->id, 'latitude' => '19.432791', 'longitude' => '-99.133377', 'accuracy_m' => 7.6, 'distance_m' => 11.25]);

    $this->actingAs(memberOf($tenant, TenantRole::Hr))->getJson(route('tenant.attendance.marks.location', ['acme', $mark->id]))->assertOk();

    $log = File::get($this->logPath);
    $audit = json_encode(AuditEntry::query()->get(), JSON_THROW_ON_ERROR);
    expect($log)->toContain('"attendance.location_viewed"')->toContain($mark->id);
    foreach ([$log, $audit] as $text) {
        expect($text)->not->toContain('19.43')->not->toContain('99.13')->not->toContain('latitude')->not->toContain('longitude')->not->toContain('11.25');
    }
});

it('logs and audits nothing of what a person wrote on returning to work, as RH reads, corrects and reports it (criterio 5.2)', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($tenant);
    $plant = WorkCenter::factory()->for($tenant)->create();
    $ana = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);
    $reason = 'Volví a cerrar el inventario del almacén.';
    $mark = fn (MarkType $type, string $local, ?string $why = null): AttendanceMark => AttendanceMark::factory()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'work_center_id' => $plant->id, 'type' => $type,
        'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(), 'return_reason' => $why,
    ]);
    $mark(MarkType::Start, '2026-11-02 08:00');
    $mark(MarkType::End, '2026-11-02 16:00');
    $back = $mark(MarkType::Start, '2026-11-02 19:00', $reason);
    $mark(MarkType::End, '2026-11-02 21:00');
    $period = ['center' => $plant->id, 'from' => '2026-11-02', 'to' => '2026-11-08'];
    $this->actingAs(memberOf($tenant, TenantRole::Hr));

    $this->get(route('tenant.attendance.people.show', ['acme', $ana->id, 'week' => '2026-11-02']))->assertOk();
    $this->post(route('tenant.attendance.marks.correct', ['acme', $back->id]), ['at' => '2026-11-02 19:10', 'note' => 'Llegó a las 19:10, el lector falló.'])->assertSessionHasNoErrors();
    $this->get(route('tenant.attendance.people.show', ['acme', $ana->id, 'week' => '2026-11-02']))->assertOk();
    $this->get(route('tenant.attendance.report', ['acme', ...$period]))->assertOk();
    $this->get(route('tenant.attendance.report.print', ['acme', ...$period]))->assertOk();
    $this->get(route('tenant.attendance.report.export', ['acme', ...$period]))->assertOk()->streamedContent();

    expect(File::get($this->logPath))->toContain('"attendance.mark_corrected_directly"')->toContain('"attendance.report_exported"')
        ->not->toContain('cerrar el inventario')
        ->and(AuditEntry::query()->pluck('event')->all())->toContain('attendance.mark_corrected')->toContain('attendance.report_exported')
        ->and(AuditEntry::query()->get()->toJson())->not->toContain('cerrar el inventario');
});
