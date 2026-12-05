<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\AuditEntry;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Http\Controllers\AttendanceController;
use App\Modules\Attendance\Http\Controllers\KioskController;
use App\Modules\Attendance\Http\Controllers\ZoneController;
use App\Modules\Attendance\Http\Requests\ZoneRequest;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePersonCenter;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Attendance\Support\AttendancePages;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia;

mutates(AttendanceController::class, ZoneController::class, ZoneRequest::class, KioskController::class, AttendancePages::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte', 'main_activity' => 'Manufactura']);
    EmployeeFactory::new()->count(2)->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    EmployeeFactory::new()->deactivated()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

function attendanceCenterUrl(WorkCenter $center): string
{
    return route('tenant.attendance.center', ['acme', $center->id]);
}

function zoneOf(WorkCenter $center, array $attributes = []): AttendanceZone
{
    return AttendanceZone::factory()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'name' => 'Nave 1', 'latitude' => 19.432712, 'longitude' => -99.133298, 'radius_m' => 80, ...$attributes]);
}

/** The headers of a visit the app makes inside a page already loaded, on the current assets. */
function inertiaVisit(): array
{
    return ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request())];
}

/** A zone as the form sends it. */
function zoneInput(array $overrides = []): array
{
    return ['name' => 'Patio de carga', 'latitude' => '19.4401', 'longitude' => '-99.2011', 'radius_m' => '120', ...$overrides];
}

describe('the center', function (): void {
    it('names the zone its days and lateness are measured in, and shows its screens at that hour', function (): void {
        $this->actingAs($this->hr);
        $this->plant->update(['timezone' => 'America/Tijuana']);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 18:00', 'UTC'));
        KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'created_at' => now()]);

        $this->get(attendanceCenterUrl($this->plant))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('timezone', ['value' => 'America/Tijuana', 'label' => 'Hora del Noroeste, UTC−8 · Tijuana'])
            ->where('kiosks.data.0.issuedAt', '2026-12-01 10:00'));
    });

    it('tells RH how often the screen code changes, from config/attendance.php', function (): void {
        $this->actingAs($this->hr);

        $this->get(attendanceCenterUrl($this->plant))->assertInertia(fn (AssertableInertia $page) => $page->where('qrSeconds', 30));
        config(['attendance.qr.window_seconds' => 45]);
        $this->get(attendanceCenterUrl($this->plant))->assertInertia(fn (AssertableInertia $page) => $page->where('qrSeconds', 45));
    });

    it('tells RH whether the policy asks for the QR on site, how many screens show the code, and the accuracy it accepts', function (): void {
        $this->actingAs($this->hr);

        $this->get(attendanceCenterUrl($this->plant))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('requiresQr', true)->where('screens', 0)->where('tolerance', 100));

        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'require_qr_onsite' => false, 'max_accuracy_m' => 60]);
        KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'activated_at' => now(), 'last_seen_at' => now()]);
        KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'activated_at' => now(), 'last_seen_at' => now(), 'revoked_at' => now()]);
        KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'activated_at' => now()]);
        KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => WorkCenter::factory()->for($this->tenant)->create()->id, 'activated_at' => now(), 'last_seen_at' => now()]);

        $this->get(attendanceCenterUrl($this->plant))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('requiresQr', false)->where('screens', 1)->where('tolerance', 60));
    });

    it('tells RH whether this center\'s rules ask for the QR, its own over the company\'s (criterio 4.1, v0.13)', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => 'company', 'require_qr_onsite' => false]);
        $this->actingAs($this->hr);

        $this->get(attendanceCenterUrl($this->plant))->assertInertia(fn (AssertableInertia $page) => $page->where('requiresQr', false));
    });

    it('gives each of its three rules: its own, the company\'s, and whether the company lets it change them (criterio 4.1, v0.13)', function (): void {
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => 'company', 'out_of_zone' => 'allow_and_flag']);
        $this->actingAs($this->hr);

        $this->get(attendanceCenterUrl($this->plant))->assertInertia(fn (AssertableInertia $page) => $page->where('rules', [
            'allowed' => false,
            'items' => [
                ['key' => 'out_of_zone', 'own' => 'allow_and_flag', 'company' => 'block'],
                ['key' => 'require_qr_onsite', 'own' => null, 'company' => true],
                ['key' => 'require_qr_breaks', 'own' => null, 'company' => false],
            ],
        ]));

        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true, 'require_qr_breaks' => true]);

        $this->get(attendanceCenterUrl($this->plant))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('rules.allowed', true)->where('rules.items.2.company', true));
    });

    it('gives its tolerance, its authorization of overtime and its internal cap: its own beside the company\'s, and the legal cap of the year', function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00', 'UTC'));
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'late_tolerance_minutes' => 10, 'overtime_requires_authorization' => true, 'internal_overtime_cap_hours' => null]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => 'field', 'late_tolerance_minutes' => 15, 'overtime_requires_authorization' => null, 'internal_overtime_cap_hours' => 0]);
        $this->actingAs($this->hr);

        $this->get(attendanceCenterUrl($this->plant))->assertInertia(fn (AssertableInertia $page) => $page->where('timeRules', [
            'legalOvertimeCapHours' => 9,
            'items' => [
                ['key' => 'late_tolerance_minutes', 'own' => 15, 'company' => 10],
                ['key' => 'overtime_requires_authorization', 'own' => null, 'company' => true],
                ['key' => 'internal_overtime_cap_hours', 'own' => 0, 'company' => null],
            ],
        ]));
    });

    it('gives the company\'s time rules to a center with none of its own', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'internal_overtime_cap_hours' => 6]);
        $this->actingAs($this->hr);

        $this->get(attendanceCenterUrl($this->plant))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('timeRules.items.0.own', null)->where('timeRules.items.1.company', false)->where('timeRules.items.2', ['key' => 'internal_overtime_cap_hours', 'own' => null, 'company' => 6]));
    });

    it('shows RH its zones with where each is, and its active people', function (): void {
        $zone = zoneOf($this->plant);
        $this->actingAs($this->hr);

        $this->get(attendanceCenterUrl($this->plant))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('attendance/center')
            ->where('center', ['id' => $this->plant->id, 'name' => 'Planta Norte', 'mainActivity' => 'Manufactura'])
            ->where('people', 2)
            ->where('canManage', true)
            ->where('zones.total', 1)
            ->where('zones.per_page', 25)
            ->where('zones.data.0', ['id' => $zone->id, 'name' => 'Nave 1', 'radius' => 80, 'latitude' => 19.432712, 'longitude' => -99.133298]));
    });

    it('gives RH the address of the center, written as it is in Mexico, for the map of a new zone to open there; a viewer gets none', function (): void {
        $plant = WorkCenter::factory()->for($this->tenant)->create(['street' => 'Reforma', 'exterior_number' => '222', 'interior_number' => '4', 'neighborhood' => 'Juárez', 'postal_code' => '06600', 'municipality' => 'Cuauhtémoc', 'state' => 'CMX']);
        $this->actingAs($this->hr);

        $this->get(attendanceCenterUrl($plant))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('centerAddress', 'Reforma 222 int. 4, col. Juárez, C.P. 06600, Cuauhtémoc, Ciudad de México'));

        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));
        $this->get(attendanceCenterUrl($plant))->assertInertia(fn (AssertableInertia $page) => $page->where('centerAddress', null));
    });

    it('shows a viewer the zones by name and radius only, never where they are', function (): void {
        zoneOf($this->plant);
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $response = $this->get(attendanceCenterUrl($this->plant))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canManage', false)
            ->where('zones.data.0', fn ($zone): bool => collect($zone)->keys()->all() === ['id', 'name', 'radius']));

        expect($response->getContent())->not->toContain('19.4327')->not->toContain('99.1332')->not->toContain('latitude');
    });

    it('lets its own document read the position, for «Usar mi ubicación actual», the rest of the panel still not', function (): void {
        $this->actingAs($this->hr);

        $this->get(attendanceCenterUrl($this->plant))->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self), payment=(), usb=()');
        $this->get(route('tenant.attendance.index', 'acme'))->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    });

    it('is loaded as a whole document when opened from another page, since a page opened inside the panel keeps its document', function (): void {
        $this->actingAs($this->hr);

        $this->get(attendanceCenterUrl($this->plant), [...inertiaVisit(), 'Referer' => route('tenant.attendance.index', 'acme')])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', attendanceCenterUrl($this->plant));
        $this->get(attendanceCenterUrl($this->plant), inertiaVisit())->assertStatus(409);
    });

    it('stays an Inertia visit within its own document, so what a save flashed reaches it once', function (): void {
        $this->actingAs($this->hr);
        $this->from(attendanceCenterUrl($this->plant))->post(route('tenant.attendance.zones.store', ['acme', $this->plant->id]), zoneInput());
        $within = [...inertiaVisit(), 'Referer' => attendanceCenterUrl($this->plant).'?zones=1'];

        $this->get(attendanceCenterUrl($this->plant), $within)->assertOk()->assertJsonPath('component', 'attendance/center')->assertJsonPath('flash.toast.message', 'Zona guardada.');
        $this->get(attendanceCenterUrl($this->plant), $within)->assertOk()->assertJsonMissingPath('flash.toast');
    });

    it('tells how its people mark: as the company says, or in the field', function (): void {
        $this->actingAs($this->hr);

        $this->get(attendanceCenterUrl($this->plant))->assertInertia(fn (AssertableInertia $page) => $page->where('mode', 'company'));
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        $this->get(attendanceCenterUrl($this->plant))->assertInertia(fn (AssertableInertia $page) => $page->where('mode', 'field'));
    });

    it('shows a center without zones as such', function (): void {
        $this->actingAs($this->hr);

        $this->get(attendanceCenterUrl($this->plant))->assertInertia(fn (AssertableInertia $page) => $page->where('zones.total', 0));
    });

    it('pages the zones 25 at a time, by name', function (): void {
        foreach (range(1, 26) as $number) {
            zoneOf($this->plant, ['name' => sprintf('Zona %02d', $number)]);
        }
        $this->actingAs($this->hr);

        $this->get(attendanceCenterUrl($this->plant).'?zones=2')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('zones.total', 26)->has('zones.data', 1)->where('zones.data.0.name', 'Zona 26'));
    });

    it('answers 404 to a center archived, of another company or unknown', function (): void {
        $archived = WorkCenter::factory()->for($this->tenant)->archived()->create();
        $foreign = WorkCenter::factory()->for(Tenant::factory()->create())->create();
        $this->actingAs($this->hr);

        $this->get(attendanceCenterUrl($archived))->assertNotFound();
        $this->get(attendanceCenterUrl($foreign))->assertNotFound();
        $this->get(route('tenant.attendance.center', ['acme', '0b8a3a4e-0000-4000-8000-000000000000']))->assertNotFound();
    });

    it('keeps the committee out and answers 404 to a union', function (): void {
        $this->actingAs(memberOf($this->tenant, TenantRole::Committee));
        $this->get(attendanceCenterUrl($this->plant))->assertForbidden();

        $union = Tenant::factory()->union()->create();
        $this->actingAs(memberOf($union, TenantRole::Owner));
        $this->get(route('tenant.attendance.center', [$union->slug, $this->plant->id]))->assertNotFound();
    });
});

describe('today\'s visitors (criterio 4.2)', function (): void {
    beforeEach(function (): void {
        $this->plant->update(['timezone' => 'America/Tijuana']);
        $this->offices = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas Centro', 'timezone' => 'America/Mexico_City']);
        // Tuesday 1 December 2026, 12:00 in Tijuana (14:00 in Mexico City).
        $this->travelTo(CarbonImmutable::parse('2026-12-01 20:00', 'UTC'));
    });

    /** Someone based at the offices who may mark at the plant, and their marks there (UTC). */
    function visitorOf(WorkCenter $plant, WorkCenter $base, string $name, array $at = [], bool $active = true): Employee
    {
        $person = ($active ? EmployeeFactory::new() : EmployeeFactory::new()->deactivated())->create(['tenant_id' => $plant->tenant_id, 'work_center_id' => $base->id, 'name' => $name]);
        AttendancePersonCenter::factory()->create(['tenant_id' => $plant->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $plant->id]);
        foreach ($at as $utc) {
            AttendanceMark::factory()->create([
                'tenant_id' => $plant->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $base->id, 'type' => MarkType::Start,
                'marked_at' => CarbonImmutable::parse($utc, 'UTC'), 'timezone' => 'America/Mexico_City', 'visit_center_id' => $plant->id,
            ]);
        }

        return $person;
    }

    it('tells whoever reads who may also mark here and who marked here today on a visit, since when at this center\'s hour, with their own center', function (TenantRole $role): void {
        // Tijuana's today starts at 08:00 UTC. Luis visited at 09:15 and 10:00 Tijuana; Eva at 07:30 Tijuana; Ivo yesterday.
        $luis = visitorOf($this->plant, $this->offices, 'Luis Mena', ['2026-12-01 17:15', '2026-12-01 18:00']);
        $eva = visitorOf($this->plant, $this->offices, 'Eva Cruz', ['2026-12-01 15:30']);
        visitorOf($this->plant, $this->offices, 'Ivo Paz', ['2026-12-01 07:59']);
        visitorOf($this->plant, $this->offices, 'Ex Visitante', [], active: false);
        // Someone of the offices who marked at the plant without it being enabled is away, not visiting.
        AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->offices->id])->id, 'work_center_id' => $this->offices->id, 'away_center_id' => $this->plant->id, 'marked_at' => now()]);
        $this->actingAs(memberOf($this->tenant, $role));

        $this->get(attendanceCenterUrl($this->plant))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('visitors.enabled', 3)
            ->where('visitors.today.total', 2)
            ->where('visitors.today.per_page', 25)
            ->where('visitors.today.data', [
                ['id' => $eva->id, 'name' => 'Eva Cruz', 'center' => 'Oficinas Centro', 'since' => '07:30'],
                ['id' => $luis->id, 'name' => 'Luis Mena', 'center' => 'Oficinas Centro', 'since' => '09:15'],
            ]));
        $this->get(attendanceCenterUrl($this->offices))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('visitors.enabled', 0)->where('visitors.today.total', 0));
    })->with([TenantRole::Hr, TenantRole::Viewer]);
});

describe('a zone', function (): void {
    it('is added by RH to the center, to the audit trail and the log with ids and its radius, never where it is', function (): void {
        Log::spy();
        $this->actingAs($this->hr);

        $this->from(attendanceCenterUrl($this->plant))->post(route('tenant.attendance.zones.store', ['acme', $this->plant->id]), zoneInput())
            ->assertRedirect(attendanceCenterUrl($this->plant))
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Zona guardada.']);

        $zone = AttendanceZone::query()->sole();
        expect($zone)->work_center_id->toBe($this->plant->id)->name->toBe('Patio de carga')->latitude->toBe(19.4401)->longitude->toBe(-99.2011)->radius_m->toBe(120);
        $entry = AuditEntry::query()->where('event', 'attendance.zone_saved')->sole();
        expect($entry)->subject_id->toBe($zone->id)->metadata->toEqual(['work_center_id' => $this->plant->id, 'radius_m' => 120])
            ->and(auditContent($entry))->not->toContain('19.44')->not->toContain('99.20');
        Log::shouldHaveReceived('info')->with('attendance.zone_saved', ['zone_id' => $zone->id, 'work_center_id' => $this->plant->id, 'radius_m' => 120]);
    });

    it('is changed by RH in its own center', function (): void {
        $zone = zoneOf($this->plant);
        $this->actingAs($this->hr);

        $this->from(attendanceCenterUrl($this->plant))->put(route('tenant.attendance.zones.update', ['acme', $this->plant->id, $zone->id]), zoneInput(['name' => 'Nave 1 y patio', 'radius_m' => '150']))
            ->assertRedirect(attendanceCenterUrl($this->plant));

        expect($zone->fresh())->name->toBe('Nave 1 y patio')->radius_m->toBe(150)->work_center_id->toBe($this->plant->id);
    });

    it('is checked as the database checks it, in Spanish', function (array $input, string $field, string $message): void {
        $this->actingAs($this->hr);

        $this->from(attendanceCenterUrl($this->plant))->post(route('tenant.attendance.zones.store', ['acme', $this->plant->id]), zoneInput($input))
            ->assertSessionHasErrors([$field => $message]);
        expect(AttendanceZone::query()->count())->toBe(0);
    })->with([
        'no name' => [['name' => ' '], 'name', 'El campo nombre es obligatorio.'],
        'a long name' => [['name' => str_repeat('a', 61)], 'name', 'El campo nombre no debe tener más de 60 caracteres.'],
        'a latitude past the pole' => [['latitude' => '90.5'], 'latitude', 'El campo latitud debe estar entre -90 y 90.'],
        'a longitude past the antimeridian' => [['longitude' => '-180.1'], 'longitude', 'El campo longitud debe estar entre -180 y 180.'],
        'no latitude' => [['latitude' => ''], 'latitude', 'El campo latitud es obligatorio.'],
        'a radius under 10 m' => [['radius_m' => '9'], 'radius_m', 'El campo radio debe estar entre 10 y 5000.'],
        'a radius over 5 km' => [['radius_m' => '5001'], 'radius_m', 'El campo radio debe estar entre 10 y 5000.'],
        'a radius with decimals' => [['radius_m' => '20.5'], 'radius_m', 'El campo radio debe ser un número entero.'],
    ]);

    it('takes the exact limits of the database', function (): void {
        $this->actingAs($this->hr);

        $this->post(route('tenant.attendance.zones.store', ['acme', $this->plant->id]), zoneInput(['latitude' => '-90', 'longitude' => '180', 'radius_m' => '10']))->assertSessionHasNoErrors();
        $this->post(route('tenant.attendance.zones.store', ['acme', $this->plant->id]), zoneInput(['latitude' => '90', 'longitude' => '-180', 'radius_m' => '5000']))->assertSessionHasNoErrors();

        expect(AttendanceZone::query()->count())->toBe(2);
    });

    it('cannot be added or changed by a viewer', function (): void {
        $zone = zoneOf($this->plant);
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->post(route('tenant.attendance.zones.store', ['acme', $this->plant->id]), zoneInput())->assertForbidden();
        $this->put(route('tenant.attendance.zones.update', ['acme', $this->plant->id, $zone->id]), zoneInput())->assertForbidden();

        expect(AttendanceZone::query()->sole()->name)->toBe('Nave 1');
    });

    it('answers 404 for a center archived or of another company, and for a zone of another center or company', function (): void {
        $archived = WorkCenter::factory()->for($this->tenant)->archived()->create();
        $office = WorkCenter::factory()->for($this->tenant)->create();
        $officeZone = zoneOf($office);
        $globex = Tenant::factory()->create();
        $theirCenter = WorkCenter::factory()->for($globex)->create();
        $theirZone = AttendanceZone::factory()->create(['tenant_id' => $globex->id, 'work_center_id' => $theirCenter->id]);
        workIn($this->tenant);
        $this->actingAs($this->hr);

        $this->post(route('tenant.attendance.zones.store', ['acme', $archived->id]), zoneInput())->assertNotFound();
        $this->post(route('tenant.attendance.zones.store', ['acme', $theirCenter->id]), zoneInput())->assertNotFound();
        $this->put(route('tenant.attendance.zones.update', ['acme', $this->plant->id, $officeZone->id]), zoneInput())->assertNotFound();
        $this->put(route('tenant.attendance.zones.update', ['acme', $this->plant->id, $theirZone->id]), zoneInput())->assertNotFound();
        $this->put(route('tenant.attendance.zones.update', ['acme', $theirCenter->id, $theirZone->id]), zoneInput())->assertNotFound();

        expect(AttendanceZone::query()->where('name', 'Patio de carga')->count())->toBe(0)
            ->and($officeZone->fresh()?->work_center_id)->toBe($office->id);
    });
});

describe('the screens of the QR', function (): void {
    beforeEach(function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    });

    function screenOf(WorkCenter $center, array $attributes = []): KioskDevice
    {
        return KioskDevice::factory()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, ...$attributes]);
    }

    it('lists the center\'s screens, the ones in use first, with their state and when they were last seen, never their token', function (): void {
        $revoked = screenOf($this->plant, ['name' => 'Comedor', 'activated_at' => now()->subDays(9), 'revoked_at' => now()->subDays(2), 'created_at' => now()->subDays(10)]);
        $active = screenOf($this->plant, ['name' => 'Entrada principal', 'activated_at' => now()->subDays(5), 'last_seen_at' => now()->subMinutes(3), 'created_at' => now()->subDays(5), 'may_punch' => true]);
        $issued = screenOf($this->plant, ['name' => 'Andén de carga', 'created_at' => now()->subHour()]);
        screenOf(WorkCenter::factory()->for($this->tenant)->create());
        $this->actingAs($this->hr);

        $response = $this->get(attendanceCenterUrl($this->plant))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('kiosks.total', 3)
            ->where('kiosks.per_page', 25)
            ->where('kiosks.data', [
                ['id' => $issued->id, 'name' => 'Andén de carga', 'state' => 'issued', 'issuedAt' => '2026-11-11 11:00', 'lastSeenAt' => null, 'revokedAt' => null, 'mayPunch' => false],
                ['id' => $active->id, 'name' => 'Entrada principal', 'state' => 'active', 'issuedAt' => '2026-11-06 12:00', 'lastSeenAt' => '2026-11-11 11:57', 'revokedAt' => null, 'mayPunch' => true],
                ['id' => $revoked->id, 'name' => 'Comedor', 'state' => 'revoked', 'issuedAt' => '2026-11-01 12:00', 'lastSeenAt' => null, 'revokedAt' => '2026-11-09 12:00', 'mayPunch' => false],
            ]));

        expect($response->getContent())->not->toContain($active->token_hash)->not->toContain('token');
    });

    it('counts a screen opened but never seen as issued: a link preview may have opened it', function (): void {
        $opened = screenOf($this->plant, ['name' => 'Entrada', 'activated_at' => now()]);
        $this->actingAs($this->hr);

        $this->get(attendanceCenterUrl($this->plant))->assertInertia(fn (AssertableInertia $page) => $page->where('kiosks.data.0', ['id' => $opened->id, 'name' => 'Entrada', 'state' => 'issued', 'issuedAt' => '2026-11-11 12:00', 'lastSeenAt' => null, 'revokedAt' => null, 'mayPunch' => false]));
    });

    it('shows RH the link of a screen just issued once, gone on the next visit', function (): void {
        $this->actingAs($this->hr);
        $within = [...inertiaVisit(), 'Referer' => attendanceCenterUrl($this->plant)];

        $this->from(attendanceCenterUrl($this->plant))->post(route('tenant.attendance.kiosks.store', 'acme'), ['work_center_id' => $this->plant->id, 'name' => 'Entrada'])->assertRedirect(attendanceCenterUrl($this->plant));
        $link = $this->get(attendanceCenterUrl($this->plant), $within)->assertOk()->json('flash.kioskLink');

        expect($link)->toStartWith(url('a/acme/kiosk/'));
        $this->get(attendanceCenterUrl($this->plant), $within)->assertOk()->assertJsonMissingPath('flash.kioskLink');
        $this->get(attendanceCenterUrl($this->plant))->assertInertia(fn (AssertableInertia $page) => $page->missingFlash('kioskLink'));
    });

    it('lets RH issue the link of a screen never seen again, showing the new one once', function (): void {
        $issued = screenOf($this->plant);
        $this->actingAs($this->hr);

        $this->from(attendanceCenterUrl($this->plant))->post(route('tenant.attendance.kiosks.reissue', ['acme', $issued->id]))
            ->assertRedirect(attendanceCenterUrl($this->plant))
            ->assertSessionHas('inertia.flash_data.kioskLink');

        expect($issued->fresh()?->token_hash)->not->toBe($issued->token_hash)
            ->and(session('inertia.flash_data.kioskLink'))->toBe(route('attendance.device.kiosk.activate', ['acme', str(session('inertia.flash_data.kioskLink'))->afterLast('/')->toString()]));
    });

    it('tells RH to revoke a screen in use instead of issuing its link again', function (): void {
        $active = screenOf($this->plant, ['activated_at' => now(), 'last_seen_at' => now()]);
        $this->actingAs($this->hr);

        $this->from(attendanceCenterUrl($this->plant))->post(route('tenant.attendance.kiosks.reissue', ['acme', $active->id]))
            ->assertRedirect(attendanceCenterUrl($this->plant))
            ->assertSessionMissing('inertia.flash_data.kioskLink')
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'error', 'message' => 'Esa pantalla ya muestra el código o está revocada. Para cambiarla, revócala y emite otra.']);

        expect($active->fresh()?->token_hash)->toBe($active->token_hash);
    });

    it('does not let a viewer issue again, and answers 404 for a screen of another company', function (): void {
        $issued = screenOf($this->plant);
        $globex = Tenant::factory()->create();
        $theirs = KioskDevice::factory()->create(['tenant_id' => $globex->id]);
        workIn($this->tenant);

        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->post(route('tenant.attendance.kiosks.reissue', ['acme', $issued->id]))->assertForbidden();
        $this->actingAs($this->hr)->post(route('tenant.attendance.kiosks.reissue', ['acme', $theirs->id]))->assertNotFound();

        expect($issued->fresh()?->token_hash)->toBe($issued->token_hash)
            ->and($theirs->fresh()?->token_hash)->toBe($theirs->token_hash);
    });
});
