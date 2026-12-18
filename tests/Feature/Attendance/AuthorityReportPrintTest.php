<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Attendance\Actions\BuildAuthorityReport;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Http\Controllers\ReportController;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Support\PrintableReport;
use App\Modules\Tenancy\Data\BrandPalette;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerBadge;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\OvertimeDecisionFactory;
use Database\Factories\Organization\EmployeeFactory;

mutates(ReportController::class, PrintableReport::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López', 'job_title' => 'Operadora']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);

    foreach ([[MarkType::Start, '2027-01-25 08:00'], [MarkType::End, '2027-01-25 19:00']] as [$type, $local]) {
        AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => $type, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(), 'latitude' => '19.432712', 'longitude' => '-99.133298']);
    }
});

function printUrl(object $test, array $query = []): string
{
    return route('tenant.attendance.report.print', ['acme', 'center' => $test->plant->id, 'from' => '2027-01-25', 'to' => '2027-01-31', ...$query]);
}

it('gives RH a sheet to print with the whole period of a center, person by person', function (): void {
    $this->actingAs($this->hr)->get(printUrl($this))
        ->assertOk()
        ->assertSee('Registro electrónico de jornada')
        ->assertSee('Planta Norte')
        ->assertSee('Ana López')
        ->assertSee('Operadora')
        ->assertSee('lun 25 ene')
        ->assertSee('08:00')
        ->assertSee('19:00')
        ->assertSee('11 h')
        ->assertSee('Sin confirmar')
        ->assertSee('Página', false)
        ->assertSee('size: letter landscape', false)
        ->assertSee('<style nonce=', false)
        ->assertDontSee('19.432712')
        ->assertDontSee('-99.133298');
});

it('prints every person of the center, not only the first page of the screen', function (): void {
    foreach (range(1, 30) as $n) {
        $person = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => sprintf('Persona %02d', $n)]);
        AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $person->id, 'work_center_id' => $this->plant->id, 'type' => MarkType::Start, 'marked_at' => CarbonImmutable::parse('2027-01-26 08:00', 'America/Mexico_City')->utc()]);
    }

    $this->actingAs($this->hr)->get(printUrl($this))
        ->assertSee('Persona 30')
        ->assertSee('31 personas');
});

it('says on the sheet which center a day was visited (criterio 6.1)', function (): void {
    $offices = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas Tijuana']);
    foreach ([[MarkType::Start, '2027-01-26 08:00'], [MarkType::End, '2027-01-26 16:00']] as [$type, $local]) {
        AttendanceMark::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => $type,
            'visit_center_id' => $offices->id, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(),
        ]);
    }

    $this->actingAs($this->hr)->get(printUrl($this))->assertOk()->assertSee('De visita en Oficinas Tijuana');
});

it('says on the sheet that a day was marked at the center\'s tablet and the week confirmed with a badge and a PIN, never the badge (criterios 5.3 and 6.1)', function (): void {
    $badge = WorkerBadge::factory()->withCode('K7M2Q9XR4T8P')->withPin()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $kiosk = KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    foreach ([[MarkType::Start, '2027-01-26 08:00'], [MarkType::End, '2027-01-26 16:00']] as [$type, $local]) {
        AttendanceMark::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => $type,
            'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(), 'method' => MarkMethod::KioskBadge, 'badge_id' => $badge->id, 'kiosk_id' => $kiosk->id,
        ]);
    }
    WeeklyConfirmation::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2027-01-25', 'status' => WeekStatus::Confirmed, 'confirmed_at' => now(), 'credential_id' => null, 'badge_id' => $badge->id, 'digest' => str_repeat('a', 64)]);

    $this->actingAs($this->hr)->get(printUrl($this))->assertOk()
        ->assertSee(BuildAuthorityReport::KIOSK)
        ->assertSee(BuildAuthorityReport::CONFIRMED_WITH_BADGE)
        ->assertDontSee('K7M2Q9XR4T8P')
        ->assertDontSee($badge->id);
});

it('says on the sheet that the person accepted the agreement with a badge and a PIN, never the badge (criterio 6.1)', function (): void {
    $badge = agreementAcceptedWithBadge($this->ana->id);
    foreach ([[MarkType::Start, '2027-01-26 08:00'], [MarkType::End, '2027-01-26 16:00']] as [$type, $local]) {
        AttendanceMark::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => $type,
            'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(),
        ]);
    }

    $this->actingAs($this->hr)->get(printUrl($this))->assertOk()
        ->assertSee('Acuerdo aceptado con gafete y PIN en la tableta del centro')
        ->assertDontSee('K7M2Q9XR4T8P')
        ->assertDontSee($badge->id);
});

it('writes who took the sheet to the audit trail', function (): void {
    $this->actingAs($this->hr)->get(printUrl($this))->assertOk();

    $this->assertDatabaseHas('audit_entries', ['event' => 'attendance.report_exported', 'metadata->format' => 'print', 'metadata->work_center_id' => $this->plant->id]);
});

it('refuses a viewer, another company\'s center and a period too long for a sheet', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get(printUrl($this))->assertForbidden();

    $other = Tenant::factory()->create();
    $foreign = WorkCenter::factory()->for($other)->create();
    $this->actingAs($this->hr)->get(printUrl($this, ['center' => $foreign->id]))->assertNotFound();

    $this->actingAs($this->hr)->get(printUrl($this, ['from' => '2026-10-01']))->assertStatus(422);
});

it('links the sheet from the report page, only when the period fits on screen', function (): void {
    $this->actingAs($this->hr)->get(route('tenant.attendance.report', ['acme', 'center' => $this->plant->id, 'from' => '2027-01-25', 'to' => '2027-01-31']))
        ->assertInertia(fn ($page) => $page->where('printUrl', printUrl($this)));

    $this->actingAs($this->hr)->get(route('tenant.attendance.report', ['acme', 'center' => $this->plant->id, 'from' => '2026-06-01', 'to' => '2027-01-31']))
        ->assertInertia(fn ($page) => $page->where('printUrl', null));
});

it('draws the line of each day, with a folio traceable in the audit trail', function (): void {
    $html = $this->actingAs($this->hr)->get(printUrl($this))
        ->assertSee('Línea del día')
        ->assertSee('aria-label="lun 25 ene: Entrada 08:00, salida 19:00"', false)
        ->assertSee('Folio')
        ->assertSee('Representante de la empresa')
        ->getContent();

    $entry = AuditEntry::query()->where('event', 'attendance.report_exported')->sole();
    expect($html)->toContain('AST-2027-'.strtoupper(substr(str_replace('-', '', $entry->id), -8)))
        ->not->toContain('style="');
});

it('says on the key of the sheet that the hatching is a missing mark, the start as well as the end', function (): void {
    $this->actingAs($this->hr)->get(printUrl($this))
        ->assertSee('Falta una marca: sin entrada o sin salida')
        ->assertDontSee('Sin marca de fin</span>', false);
});

it('gives one person their own sheet, with the hours of each mark on the line', function (): void {
    $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Bob Díaz']);
    AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $bob->id, 'work_center_id' => $this->plant->id, 'type' => MarkType::Start, 'marked_at' => CarbonImmutable::parse('2027-01-26 09:00', 'America/Mexico_City')->utc()]);

    $this->actingAs($this->hr)->get(printUrl($this, ['person' => $this->ana->id]))
        ->assertOk()
        ->assertSee('Registro de jornada de Ana López')
        ->assertSee('data-mark-label="08:00"', false)
        ->assertDontSee('Bob Díaz');

    expect(AuditEntry::query()->where('event', 'attendance.report_exported')->sole()->metadata)->toMatchArray(['format' => 'print', 'employee_id' => $this->ana->id]);
});

it('keeps the figures of one person\'s sheet in one height: the post goes under the title, not in a card', function (): void {
    $this->ana->update(['job_title' => 'Supervisora de producción y control de calidad del turno nocturno']);

    $this->actingAs($this->hr)->get(printUrl($this, ['person' => $this->ana->id]))
        ->assertSee('Registro electrónico de jornada · LFT art. 132, fr. XXXIV · Supervisora de producción y control de calidad del turno nocturno')
        ->assertDontSee('<span class="muted">Puesto</span>', false)
        ->assertSee('<span class="muted">Días con registro</span><b>1 día</b>', false);
});

it('writes each kind of overtime of a day whole, on its own line', function (): void {
    $this->actingAs($this->hr)->get(printUrl($this))
        ->assertSee('.extra div { white-space: nowrap; }', false)
        ->assertSee('<td class="extra">', false);
});

it('knows nothing of a person who has no day in that center and period', function (): void {
    $stranger = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);

    $this->actingAs($this->hr)->get(printUrl($this, ['person' => $stranger->id]))->assertNotFound();
});

it('links each person of the report page to their own sheet', function (): void {
    $this->actingAs($this->hr)->get(route('tenant.attendance.report', ['acme', 'center' => $this->plant->id, 'from' => '2027-01-25', 'to' => '2027-01-31']))
        ->assertInertia(fn ($page) => $page->where('people.data.0.printUrl', printUrl($this, ['person' => $this->ana->id])));
});

it('keeps a company name from breaking out of the page header of the sheet', function (): void {
    $this->tenant->update(['trade_name' => 'La "Mejor" </style> SA']);

    $this->actingAs($this->hr)->get(printUrl($this))->assertDontSee('</style> SA', false);
});

it('draws a mark made without a connection and a correction with their own shapes', function (): void {
    AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => MarkType::Start, 'method' => MarkMethod::Remote, 'marked_at' => CarbonImmutable::parse('2027-01-27 08:00', 'America/Mexico_City')->utc()]);

    $this->actingAs($this->hr)->get(printUrl($this))->assertSee('data-mark="online"', false)->assertDontSee('data-mark="offline"', false);

    expect(resolve(BuildAuthorityReport::class)->markKinds([]))->toBe([]);
});

it('carries the company\'s logo and accent on the sheet, keeping the Humetría seal at the foot', function (): void {
    $this->tenant->update(['logo_path' => 'logos/x/a.png', 'logo_width' => 100, 'logo_height' => 40, 'brand_color' => '#6a1b9a']);

    $html = $this->actingAs($this->hr)->get(printUrl($this))->assertOk()->getContent();

    expect($html)->toMatch('/<img class="logo" src="[^"]*logos\/x\/a\.png" alt="[^"]+" width="100" height="40">/')
        ->toContain(':root{--primary:'.BrandPalette::from('#6a1b9a')->light.';')
        ->toContain('Hecho con Humetría');
});

it('keeps Humetría\'s accent and shows no logo while the company has none', function (): void {
    $html = $this->actingAs($this->hr)->get(printUrl($this))->assertOk()->getContent();

    expect($html)->toContain(':root { color-scheme: light; --primary: #0b7a6f; }')
        ->not->toContain('<img class="logo"')
        ->not->toContain('--primary-foreground');
});

it('prints each day away as Vacaciones or Permiso, with no times, hours nor evidence, and counts them apart (criterio 6.1)', function (): void {
    $maternity = App\Modules\Leave\Models\LeaveType::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Maternidad']);
    App\Modules\Leave\Models\LeaveRequest::factory()->approved()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'starts_on' => '2027-01-26', 'ends_on' => '2027-01-27', 'working_days' => 2]);
    App\Modules\Leave\Models\LeaveRequest::factory()->ofType($maternity)->approved()->create(['employee_id' => $this->ana->id, 'starts_on' => '2027-01-28', 'ends_on' => '2027-01-28', 'working_days' => 1]);

    $sheet = $this->actingAs($this->hr)->get(printUrl($this))->assertOk()
        ->assertSee('mar 26 ene')
        ->assertSee('jue 28 ene')
        ->assertSeeInOrder(['mar 26 ene', 'Vacaciones', 'mié 27 ene', 'Vacaciones', 'jue 28 ene', 'Permiso'])
        ->assertSee('Aparte: 2 días de vacaciones y 1 de permiso')
        ->assertDontSee('0 días de')
        ->assertDontSee('Maternidad')
        ->assertDontSee('— – —')
        ->getContent();

    // One day worked, unanswered: the days away are no days of the period nor wait for an answer.
    expect($sheet)->toContain('0 de 1')->not->toContain('0 de 4')->not->toContain('>vacation<');
});

it('says in plain words that a person away the whole period has no day with a record, instead of a dash in zero days (criterio 6.1)', function (): void {
    $beto = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Beto Ruiz', 'job_title' => 'Almacenista']);
    App\Modules\Leave\Models\LeaveRequest::factory()->approved()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $beto->id, 'starts_on' => '2027-01-25', 'ends_on' => '2027-01-29', 'working_days' => 5]);

    $this->actingAs($this->hr)->get(printUrl($this))->assertOk()
        ->assertSeeInOrder(['Beto Ruiz', 'Sin días con registro', '5 días de vacaciones', 'lun 25 ene'], false)
        ->assertDontSee('en 0 días')
        ->assertDontSee('confirmados 0 de 0');
});

it('gives a person away the whole period their own sheet with a dash in each figure, never 0 days nor 0 %', function (): void {
    $beto = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Beto Ruiz', 'job_title' => 'Almacenista']);
    App\Modules\Leave\Models\LeaveRequest::factory()->approved()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $beto->id, 'starts_on' => '2027-01-25', 'ends_on' => '2027-01-29', 'working_days' => 5]);

    $this->actingAs($this->hr)->get(printUrl($this, ['person' => $beto->id]))->assertOk()
        ->assertSee('Registro de jornada de Beto Ruiz')
        ->assertSeeInOrder(['Días con registro', '<b>—</b>', 'Horas trabajadas', '<b>—</b>', 'De ellas, extra', '<b>—</b>', 'Días confirmados', '<b>—</b>', 'Nada que confirmar', 'Aparte: 5 días de vacaciones'], false)
        ->assertDontSee('<b>0 días</b>', false)
        ->assertDontSee('0 %')
        ->assertDontSee('0 de 0');
});

it('says on each day with overtime where its authorization stands, day by day and never above the table nor with the reason (criterio 2.10)', function (): void {
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'overtime_requires_authorization' => true]);
    AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    foreach (['2027-01-26', '2027-01-27', '2027-01-28'] as $date) {
        foreach ([[MarkType::Start, "{$date} 08:00"], [MarkType::End, "{$date} 17:00"]] as [$type, $local]) {
            AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => $type, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc()]);
        }
    }
    OvertimeDecisionFactory::new()->notAuthorized()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'date' => '2027-01-26', 'minutes' => 60, 'reason' => 'Motivo reservado de RH']);

    $html = $this->actingAs($this->hr)->get(printUrl($this))->assertOk()->assertDontSee('Motivo reservado')->getContent();

    expect(substr_count((string) $html, '<li>Extra por autorizar</li>'))->toBe(3)
        ->and(substr_count((string) $html, '<li>Extra no autorizado</li>'))->toBe(1)
        ->and((string) $html)->not->toContain('Extra por autorizar:');
});

it('explains «Regresó a trabajar» in how to read the sheet: it informs, and never says why (criterio 5.2)', function (): void {
    $this->actingAs($this->hr)->get(printUrl($this))
        ->assertOk()
        ->assertSee('«Regresó a trabajar» es un día con otra entrada después de una jornada cerrada con su salida: informa, no es un aviso, y el reporte nunca dice el motivo.');
});

it('names the employer and each person as the Disposiciones ask: razón social, RFC, registro patronal and CURP (Cuarta II y III)', function (): void {
    $this->tenant->update(['legal_name' => 'Autopartes Acme, S.A. de C.V.', 'rfc' => 'AAC010101AB1', 'employer_registration' => 'Y5412345101']);
    resolve(App\Modules\Organization\Contracts\IdentityDocuments::class)->record($this->ana->id, new App\Modules\Organization\Data\IdentityDocumentsData('HEGG560427MVZRRL04', null, null));
    $bruno = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Bruno Salas', 'job_title' => 'Montacarguista']);
    AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $bruno->id, 'work_center_id' => $this->plant->id, 'type' => MarkType::Start, 'marked_at' => CarbonImmutable::parse('2027-01-26 08:00', 'America/Mexico_City')->utc()]);

    $this->actingAs($this->hr)->get(printUrl($this))->assertOk()
        ->assertSeeInOrder(['Patrón · razón social', 'Autopartes Acme, S.A. de C.V.', 'RFC · registro patronal del IMSS', 'AAC010101AB1 · Y54-12345-10-1'])
        ->assertSeeInOrder(['Ana López', 'CURP HEGG560427MVZRRL04'])
        ->assertSeeInOrder(['Bruno Salas', 'CURP', 'Sin registrar']);
});

it('says «Sin registro patronal» on the sheet while neither the center nor the company has one', function (): void {
    $this->tenant->update(['rfc' => 'AAC010101AB1', 'employer_registration' => null]);

    $this->actingAs($this->hr)->get(printUrl($this))->assertOk()->assertSee('AAC010101AB1 · Sin registro patronal');
});

it('puts the CURP of one person under the title of their own sheet, or says it is not registered', function (): void {
    $this->actingAs($this->hr)->get(printUrl($this, ['person' => $this->ana->id]))->assertOk()->assertSee('Operadora · CURP sin registrar');

    resolve(App\Modules\Organization\Contracts\IdentityDocuments::class)->record($this->ana->id, new App\Modules\Organization\Data\IdentityDocumentsData('HEGG560427MVZRRL04', null, null));

    $this->get(printUrl($this, ['person' => $this->ana->id]))->assertOk()->assertSee('Operadora · CURP HEGG560427MVZRRL04');
});
