<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Assistant\Support\Readers\AttendanceReader;
use App\Modules\Assistant\Support\Readers\ClimateReader;
use App\Modules\Assistant\Support\Readers\CompensationReader;
use App\Modules\Assistant\Support\Readers\ComplaintsReader;
use App\Modules\Assistant\Support\Readers\DisclosureReader;
use App\Modules\Assistant\Support\Readers\OrgChartReader;
use App\Modules\Assistant\Support\Readers\PulseReader;
use App\Modules\Assistant\Support\Readers\SeatingReader;
use App\Modules\Assistant\Support\Readers\VacationsReader;
use App\Modules\Assistant\Tools\GetComplianceOverview;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Models\ComplaintAssignment;
use App\Modules\Complaints\Models\ComplaintChannel;
use App\Modules\Engagement\Models\Comment;
use App\Modules\Engagement\Models\Invitation;
use App\Modules\Engagement\Models\Survey;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveStartDateReview;
use App\Modules\Leave\Support\CompanyPendingRequests;
use App\Modules\Organization\Models\Employee;
use App\Modules\Seating\Contracts\SeatingRoute;
use App\Modules\Seating\Models\PositionAssignment;
use App\Modules\Seating\Models\SeatingProfile;
use App\Modules\Seating\Models\StandingPosition;
use App\Modules\Telework\Models\CommitteeAssignment;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Data\RouteProgress;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

mutates(AttendanceReader::class, CompensationReader::class, DisclosureReader::class, OrgChartReader::class, SeatingReader::class, VacationsReader::class, ComplaintsReader::class, PulseReader::class, ClimateReader::class, App\Modules\Assistant\Support\Readers\SurveyLine::class, CompanyPendingRequests::class);

beforeEach(function (): void {
    $this->a = Tenant::factory()->create();
    $this->b = Tenant::factory()->create();
    $this->scope = assistantScopeIn($this->a);
});

/** The line of one module in the compliance overview, or null when Humi does not tell it. */
function overviewLine(object $test, string $key): ?array
{
    return array_values(array_filter(toolCard(GetComplianceOverview::class, $test->scope)['rows'], fn (array $row): bool => $row['key'] === $key))[0] ?? null;
}

/** A center of `$tenant` with a standing position held by one person, its Comisión sitting and nothing else done. */
function standingPlantOf(Tenant $tenant): WorkCenter
{
    $center = WorkCenter::factory()->for($tenant)->create();
    $where = ['tenant_id' => $tenant->id, 'work_center_id' => $center->id];
    SeatingProfile::factory()->create($where);
    $position = StandingPosition::factory()->create($where);
    $person = Employee::factory()->create($where);
    PositionAssignment::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $person->id, 'position_id' => $position->id]);
    CommitteeAssignment::factory()->create($where + ['user_id' => memberOf($tenant, TenantRole::Committee)->id]);

    return $center;
}

/** The Ley Silla route answers `$progress` for the centers of the company, in their order. */
function seatingRouteAnswers(Tenant $tenant, RouteProgress ...$progress): void
{
    $ids = array_map(fn (): string => WorkCenter::factory()->for($tenant)->create()->id, $progress);
    app()->instance(SeatingRoute::class, new readonly class(array_combine($ids, $progress)) implements SeatingRoute
    {
        /** @param array<string, RouteProgress> $answer */
        public function __construct(private array $answer) {}

        public function progress(array $workCenterIds): array
        {
            return array_intersect_key($this->answer, array_flip($workCenterIds));
        }
    });
}

function humiRouteOf(int $done): RouteProgress
{
    return new RouteProgress(true, array_map(fn (int $stage): bool => $stage < $done, range(0, RouteProgress::STAGES - 1)), 'sigue');
}

it('tells Ley Silla does not apply while nobody works standing in the centers of the company', function (): void {
    $offices = WorkCenter::factory()->for($this->a)->create();
    SeatingProfile::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $offices->id, 'no_standing_positions' => true]);

    expect(overviewLine($this, 'seating'))->toBe([
        'key' => 'seating',
        'label' => 'Ley Silla',
        'state' => 'not_applicable',
        'stateLabel' => 'No aplica',
        'summary' => 'Nadie trabaja de pie en tus centros.',
        'link' => "/admin/{$this->a->slug}/seating",
    ]);
});

it('counts the stages of the route done in the centers where someone works standing, never those of another company', function (): void {
    standingPlantOf($this->a);
    standingPlantOf($this->b);
    standingPlantOf($this->b);
    workIn($this->a);

    expect(overviewLine($this, 'seating'))->toMatchArray([
        'state' => 'in_progress',
        'stateLabel' => 'En curso',
        'summary' => 'Cumples 1 de 6 etapas de la ruta en 1 centro con puestos de pie.',
    ]);
});

it('leaves out the archived centers', function (): void {
    standingPlantOf($this->a)->update(['archived_at' => now()]);
    workIn($this->a);

    expect(overviewLine($this, 'seating')['state'])->toBe('not_applicable');
});

it('puts Ley Silla up to date when every center finished its route', function (): void {
    seatingRouteAnswers($this->a, humiRouteOf(6), humiRouteOf(6), RouteProgress::notApplicable('Nadie trabaja de pie'));

    expect(overviewLine($this, 'seating'))->toMatchArray([
        'state' => 'up_to_date',
        'stateLabel' => 'Al día',
        'summary' => 'Cumples 12 de 12 etapas de la ruta en 2 centros con puestos de pie.',
    ]);
});

it('puts Ley Silla pending while a center has not started its route', function (): void {
    seatingRouteAnswers($this->a, humiRouteOf(6), humiRouteOf(0));

    expect(overviewLine($this, 'seating'))->toMatchArray(['state' => 'pending', 'stateLabel' => 'Pendiente']);
});

it('puts Ley Silla pending while a center has not said whether it applies there', function (): void {
    seatingRouteAnswers($this->a, humiRouteOf(6), RouteProgress::unanswered(), RouteProgress::unanswered());

    expect(overviewLine($this, 'seating'))->toMatchArray([
        'state' => 'pending',
        'summary' => 'Cumples 6 de 6 etapas de la ruta en 1 centro con puestos de pie. Falta contestar si aplica en 2 centros.',
    ]);
});

it('puts Ley Silla pending when no center has said yet whether it applies there', function (): void {
    seatingRouteAnswers($this->a, RouteProgress::unanswered());

    expect(overviewLine($this, 'seating'))->toMatchArray(['state' => 'pending', 'summary' => 'Falta contestar si aplica en 1 centro.']);
});

it('does not tell Ley Silla to a company without it, and offers the overview to a company with only Ley Silla', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->a->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone')));

    expect(overviewLine($this, 'seating'))->toBeNull();

    resolve(CompanyModules::class)->syncPlan($this->a->id, ['seating'], CarbonImmutable::now(config('app.display_timezone')));

    expect(array_column(toolCard(GetComplianceOverview::class, $this->scope)['rows'], 'key'))->toBe(['seating', 'signatures', 'access'])
        ->and(array_map(fn ($tool): string => $tool::class, resolve(App\Modules\Assistant\Support\ToolRegistry::class)->for($this->scope)))->toContain(GetComplianceOverview::class);
});

it('tells vacations are up to date while no request waits for RH', function (): void {
    // Still with the manager or already answered: none of them waits for RH.
    LeaveRequest::factory()->create(['tenant_id' => $this->a->id]);
    LeaveRequest::factory()->approved()->escalated()->create(['tenant_id' => $this->a->id]);

    expect(overviewLine($this, 'vacations'))->toBe([
        'key' => 'vacations',
        'label' => 'Vacaciones',
        'state' => 'up_to_date',
        'stateLabel' => 'Al día',
        'summary' => 'No hay solicitudes de vacaciones por atender.',
        'link' => "/admin/{$this->a->slug}/vacations/requests",
    ]);
});

it('counts the vacation requests that wait for RH, never those of another company nor who asked', function (): void {
    LeaveRequest::factory()->escalated()->create(['tenant_id' => $this->a->id]);
    LeaveRequest::factory()->escalated()->count(3)->create(['tenant_id' => $this->b->id]);
    workIn($this->a);

    expect(overviewLine($this, 'vacations'))->toMatchArray(['state' => 'pending', 'stateLabel' => 'Pendiente', 'summary' => 'Hay 1 solicitud de vacaciones por atender.']);

    LeaveRequest::factory()->escalated()->create(['tenant_id' => $this->a->id]);

    expect(overviewLine($this, 'vacations')['summary'])->toBe('Hay 2 solicitudes de vacaciones por atender.');
});

it('tells the corrected hire dates RH has to confirm, alone or with the requests, never whose', function (): void {
    LeaveStartDateReview::factory()->create(['tenant_id' => $this->a->id]);
    LeaveStartDateReview::factory()->create(['tenant_id' => $this->b->id]);
    LeaveStartDateReview::factory()->create(['tenant_id' => $this->a->id, 'confirmed_at' => now(), 'confirmed_by' => User::factory()->create()->id]);
    workIn($this->a);

    expect(overviewLine($this, 'vacations'))->toMatchArray(['state' => 'pending', 'summary' => 'Hay 1 fecha de ingreso corregida por confirmar.']);

    LeaveStartDateReview::factory()->create(['tenant_id' => $this->a->id]);
    LeaveRequest::factory()->escalated()->create(['tenant_id' => $this->a->id]);

    expect(overviewLine($this, 'vacations')['summary'])->toBe('Hay 1 solicitud de vacaciones por atender y 2 fechas de ingreso corregidas por confirmar.');
});

it('does not tell vacations to a company without them, and offers the overview to a company with only vacations', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->a->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone')));

    expect(overviewLine($this, 'vacations'))->toBeNull();

    resolve(CompanyModules::class)->syncPlan($this->a->id, ['vacations'], CarbonImmutable::now(config('app.display_timezone')));

    expect(array_map(fn ($tool): string => $tool::class, resolve(App\Modules\Assistant\Support\ToolRegistry::class)->for($this->scope)))->toContain(GetComplianceOverview::class);
});

/** A complaint of `$tenant` that waits for `$userId` to acknowledge it, received on `$receivedOn`. */
function complaintWaitingFor(Tenant $tenant, ComplaintChannel $channel, int $userId, string $receivedOn): void
{
    $complaint = Complaint::factory()->create(['tenant_id' => $tenant->id, 'channel_id' => $channel->id, 'received_on' => $receivedOn, 'description' => 'Mi jefe Zafiro me grita']);
    ComplaintAssignment::factory()->create(['tenant_id' => $tenant->id, 'complaint_id' => $complaint->id, 'user_id' => $userId]);
}

it('tells whoever handles complaints how many wait for their acknowledgment and when the first falls due, never what they say', function (): void {
    Carbon::setTestNow('2026-11-20 18:00:00');
    $channel = ComplaintChannel::factory()->forTenant($this->a->id)->active()->create(['acknowledge_within_days' => 3]);
    complaintWaitingFor($this->a, $channel, $this->scope->userId, '2026-11-19');
    complaintWaitingFor($this->a, $channel, $this->scope->userId, '2026-11-18');
    // Someone else's, and one of another company held by the same person: neither is theirs here.
    complaintWaitingFor($this->a, $channel, memberOf($this->a, TenantRole::Owner)->id, '2026-11-10');
    complaintWaitingFor($this->b, ComplaintChannel::factory()->forTenant($this->b->id)->active()->create(), $this->scope->userId, '2026-11-10');
    workIn($this->a);

    $line = overviewLine($this, 'complaints');

    expect($line)->toBe([
        'key' => 'complaints',
        'label' => 'Quejas',
        'state' => 'pending',
        'stateLabel' => 'Pendiente',
        'summary' => 'Tienes 2 casos por acusar de recibo; el primero vence el 21 de noviembre.',
        'link' => "/admin/{$this->a->slug}/complaints",
    ])->and(json_encode($line, JSON_THROW_ON_ERROR))->not->toContain('Zafiro');
});

it('tells whoever handles complaints they are up to date with none waiting, and that a channel not open takes nothing', function (): void {
    $channel = ComplaintChannel::factory()->forTenant($this->a->id)->active()->create();

    expect(overviewLine($this, 'complaints'))->toMatchArray(['state' => 'up_to_date', 'stateLabel' => 'Al día', 'summary' => 'No tienes casos por acusar de recibo.']);

    $channel->delete();

    expect(overviewLine($this, 'complaints'))->toMatchArray(['state' => 'pending', 'summary' => 'Tu canal de quejas aún no recibe casos.']);
});

it('tells someone who does not handle complaints only whether the channel takes them, never how many there are', function (): void {
    $channel = ComplaintChannel::factory()->forTenant($this->a->id)->active()->create();
    $viewer = memberOf($this->a, TenantRole::Viewer);
    complaintWaitingFor($this->a, $channel, $viewer->id, now()->toDateString());
    workIn($this->a);
    $this->scope = resolve(App\Modules\Assistant\Support\AssistantScopeFactory::class)->make($viewer);

    expect(overviewLine($this, 'complaints'))->toBe([
        'key' => 'complaints',
        'label' => 'Quejas',
        'state' => 'up_to_date',
        'stateLabel' => 'Al día',
        'summary' => 'Tu canal de quejas recibe casos; cuántos hay solo lo ven quienes los atienden.',
        'link' => "/admin/{$this->a->slug}",
    ]);
});

it('does not tell complaints to a company without them, and offers the overview to a company with only complaints', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->a->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone')));

    expect(overviewLine($this, 'complaints'))->toBeNull();

    resolve(CompanyModules::class)->syncPlan($this->a->id, ['complaints'], CarbonImmutable::now(config('app.display_timezone')));

    expect(array_map(fn ($tool): string => $tool::class, resolve(App\Modules\Assistant\Support\ToolRegistry::class)->for($this->scope)))->toContain(GetComplianceOverview::class);
});

/** `$answered` people of the company of `$survey` answered it, and one more was invited and did not. */
function humiSurveyAnsweredBy(Survey $survey, int $answered): Survey
{
    Invitation::factory()->answered()->count($answered)->create(['survey_id' => $survey->id]);
    Invitation::factory()->create(['survey_id' => $survey->id]);

    return $survey;
}

it('tells no pulse nor climate survey was launched yet', function (): void {
    expect(overviewLine($this, 'pulse'))->toBe([
        'key' => 'pulse',
        'label' => 'Pulso',
        'state' => 'pending',
        'stateLabel' => 'Pendiente',
        'summary' => 'Aún no has lanzado ninguna encuesta de pulso.',
        'link' => "/admin/{$this->a->slug}/pulse",
    ])->and(overviewLine($this, 'climate'))->toBe([
        'key' => 'climate',
        'label' => 'Clima',
        'state' => 'pending',
        'stateLabel' => 'Pendiente',
        'summary' => 'Aún no has lanzado ninguna encuesta de clima.',
        'link' => "/admin/{$this->a->slug}/climate",
    ]);
});

it('tells a draft waits to be launched', function (): void {
    Survey::factory()->pulse()->create(['tenant_id' => $this->a->id]);
    workIn($this->a);

    expect(overviewLine($this, 'pulse'))->toMatchArray(['state' => 'pending', 'summary' => 'Tienes una encuesta de pulso en borrador, sin lanzar.']);
});

it('tells until when the open survey takes answers and how many answered, never of another company nor what they said', function (): void {
    Carbon::setTestNow('2026-11-20 18:00:00');
    $survey = humiSurveyAnsweredBy(Survey::factory()->active('2026-11-30')->create(['tenant_id' => $this->a->id, 'invited' => 80]), 34);
    Comment::factory()->create(['tenant_id' => $this->a->id, 'survey_id' => $survey->id, 'body' => 'Mi jefe Zafiro no escucha']);
    humiSurveyAnsweredBy(Survey::factory()->active('2026-12-15')->create(['tenant_id' => $this->b->id, 'invited' => 9]), 6);
    workIn($this->a);

    $line = overviewLine($this, 'climate');

    expect($line)->toMatchArray([
        'state' => 'in_progress',
        'stateLabel' => 'En curso',
        'summary' => 'La encuesta de clima está abierta hasta el 30 de noviembre: han contestado 34 de 80 personas.',
    ])->and(json_encode($line, JSON_THROW_ON_ERROR))->not->toContain('Zafiro');

    Invitation::query()->where('answered', true)->limit(33)->delete();

    expect(overviewLine($this, 'climate')['summary'])->toBe('La encuesta de clima está abierta hasta el 30 de noviembre: ha contestado 1 de 80 personas.');
});

it('tells the results of the last closed survey are ready, together with the one open', function (): void {
    humiSurveyAnsweredBy(Survey::factory()->pulse()->closed()->create(['tenant_id' => $this->a->id, 'closed_at' => '2026-11-10 18:00:00']), 5);
    humiSurveyAnsweredBy(Survey::factory()->pulse()->active('2026-11-30')->create(['tenant_id' => $this->a->id, 'invited' => 12]), 0);
    workIn($this->a);

    expect(overviewLine($this, 'pulse'))->toMatchArray([
        'state' => 'in_progress',
        'summary' => 'La encuesta de pulso está abierta hasta el 30 de noviembre: han contestado 0 de 12 personas. La última cerró el 10 de noviembre y sus resultados están listos.',
    ]);
});

it('puts the survey up to date once the last one closed, and says its results are not shown below the minimum of respondents', function (): void {
    humiSurveyAnsweredBy(Survey::factory()->closed()->create(['tenant_id' => $this->a->id, 'closed_at' => '2026-11-10 18:00:00']), 4);
    workIn($this->a);

    expect(overviewLine($this, 'climate'))->toMatchArray([
        'state' => 'up_to_date',
        'stateLabel' => 'Al día',
        'summary' => 'La última encuesta de clima cerró el 10 de noviembre con menos de 5 respuestas: sus resultados no se muestran.',
    ]);
});

it('does not tell pulse nor climate to a company without them, and offers the overview to a company with only one of them', function (string $module): void {
    resolve(CompanyModules::class)->syncPlan($this->a->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone')));

    expect(overviewLine($this, $module))->toBeNull();

    resolve(CompanyModules::class)->syncPlan($this->a->id, [$module], CarbonImmutable::now(config('app.display_timezone')));

    expect(array_column(toolCard(GetComplianceOverview::class, $this->scope)['rows'], 'key'))->toBe([$module, 'access'])
        ->and(array_map(fn ($tool): string => $tool::class, resolve(App\Modules\Assistant\Support\ToolRegistry::class)->for($this->scope)))->toContain(GetComplianceOverview::class);
})->with(['pulse', 'climate']);

/** A zone in a center of the company, so the center is ready to mark and Humi has nothing to say of it. */
/**
 * The line of Asistencia once every person of the company has a CURP, so it tells the rest: the CURP leaves attendance
 * pending on its own (Disposiciones de la STPS, Cuarta III), and its own test says so.
 */
function attendanceLine(object $test): ?array
{
    Employee::query()->withoutGlobalScopes()->where('tenant_id', $test->a->id)->whereNull('curp')
        ->each(fn (Employee $person): bool => $person->forceFill(['curp' => 'HEGG560427MVZRRL04'])->save());

    return overviewLine($test, 'attendance');
}

it('leaves attendance pending while people lack the CURP the record for the authority asks, with the date of its size, never who (Cuarta III)', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 12:00', 'America/Mexico_City'));
    App\Modules\Attendance\Models\AttendancePolicy::factory()->create(['tenant_id' => $this->a->id]);
    $center = WorkCenter::factory()->for($this->a)->create();
    attendanceZoneIn($this->a, $center->id);
    $people = Employee::factory()->count(11)->create(['tenant_id' => $this->a->id, 'work_center_id' => $center->id, 'name' => 'Zafiro Luna']);
    Employee::factory()->count(3)->create(['tenant_id' => $this->b->id]);
    workIn($this->a);

    foreach ($people as $person) {
        App\Modules\Attendance\Models\AttendanceSchedule::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $person->id]);
    }

    $line = overviewLine($this, 'attendance');

    expect($line)->toMatchArray([
        'state' => 'pending',
        'stateLabel' => 'Pendiente',
        'summary' => '11 personas no tienen CURP registrada: el registro de la jornada que entregas a la autoridad la pide desde el 1 de enero de 2030 (quedan 1111 días).',
        'link' => "/admin/{$this->a->slug}/attendance/setup",
    ])->and(json_encode($line, JSON_THROW_ON_ERROR))->not->toContain('Zafiro');

    expect(attendanceLine($this))->toMatchArray(['state' => 'up_to_date']);
});

function attendanceZoneIn(Tenant $tenant, string $centerId): void
{
    App\Modules\Attendance\Models\AttendanceZone::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $centerId]);
}

it('tells a company that has not started with attendance to review its policy', function (): void {
    expect(attendanceLine($this))->toBe([
        'key' => 'attendance',
        'label' => 'Asistencia',
        'state' => 'pending',
        'stateLabel' => 'Pendiente',
        'summary' => 'Aún no revisas la política del registro de jornada.',
        'link' => "/admin/{$this->a->slug}/attendance/setup",
    ]);
});

it('counts the people without a schedule and the corrections waiting for RH, never of another company nor whose they are', function (): void {
    App\Modules\Attendance\Models\AttendancePolicy::factory()->create(['tenant_id' => $this->a->id]);
    $center = WorkCenter::factory()->for($this->a)->create();
    attendanceZoneIn($this->a, $center->id);
    $zafiro = Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $center->id, 'name' => 'Zafiro Luna']);
    App\Modules\Attendance\Models\CorrectionRequest::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $zafiro->id, 'reason' => 'Cita médica Zafiro']);
    App\Modules\Attendance\Models\CorrectionRequest::factory()->count(3)->create(['tenant_id' => $this->b->id]);
    workIn($this->a);

    $line = attendanceLine($this);

    expect($line)->toMatchArray([
        'state' => 'pending',
        'summary' => '1 persona no tiene horario. Hay 1 corrección de día por atender.',
        'link' => "/admin/{$this->a->slug}/attendance/corrections",
    ])->and(json_encode($line, JSON_THROW_ON_ERROR))->not->toContain('Zafiro');

    Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $center->id]);
    // Another request of the same day is the same correction; one of another day is a second.
    App\Modules\Attendance\Models\CorrectionRequest::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $zafiro->id]);
    App\Modules\Attendance\Models\CorrectionRequest::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $zafiro->id, 'proposed_at' => now()->subDays(3)]);

    expect(attendanceLine($this)['summary'])->toBe('2 personas no tienen horario. Hay 2 correcciones de día por atender.');
});

it('counts the disputed weeks waiting for RH and sends to them, never whose they are nor why', function (): void {
    App\Modules\Attendance\Models\AttendancePolicy::factory()->create(['tenant_id' => $this->a->id]);
    $zafiro = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Zafiro Luna']);
    attendanceZoneIn($this->a, $zafiro->work_center_id);
    App\Modules\Attendance\Models\AttendanceSchedule::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $zafiro->id]);
    App\Modules\Attendance\Models\WeeklyConfirmation::factory()->disputed()->create(['tenant_id' => $this->a->id, 'employee_id' => $zafiro->id]);
    workIn($this->a);

    $line = attendanceLine($this);

    expect($line)->toMatchArray([
        'state' => 'pending',
        'summary' => 'Hay 1 semana objetada por resolver.',
        'link' => "/admin/{$this->a->slug}/attendance?status=disputed",
    ])->and(json_encode($line, JSON_THROW_ON_ERROR))->not->toContain('Zafiro')->not->toContain('16:00');
});

it('sends to the setup while someone lacks a schedule, and puts attendance up to date once everyone has one and nothing waits', function (): void {
    App\Modules\Attendance\Models\AttendancePolicy::factory()->create(['tenant_id' => $this->a->id]);
    $person = Employee::factory()->create(['tenant_id' => $this->a->id]);
    attendanceZoneIn($this->a, $person->work_center_id);
    workIn($this->a);

    expect(attendanceLine($this))->toMatchArray(['state' => 'pending', 'summary' => '1 persona no tiene horario.', 'link' => "/admin/{$this->a->slug}/attendance/setup"]);

    App\Modules\Attendance\Models\AttendanceSchedule::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $person->id]);

    expect(attendanceLine($this))->toMatchArray([
        'state' => 'up_to_date',
        'stateLabel' => 'Al día',
        'summary' => 'Tu política está revisada, todos los centros tienen zona, todas las personas tienen horario y CURP, la semana pasada nadie rebasó los topes de los arts. 66 y 68 ni quedó sin confirmar, y no hay correcciones ni objeciones por atender ni marcas sin conexión por verificar.',
        'link' => "/admin/{$this->a->slug}/attendance",
    ]);
});

it('tells today and this week\'s overtime against the cap in counts, without making attendance wait on them nor changing where it sends', function (): void {
    // Tuesday 1 December 2026 at 12:00 in Mexico City.
    $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00', 'America/Mexico_City'));
    App\Modules\Attendance\Models\AttendancePolicy::factory()->create(['tenant_id' => $this->a->id]);
    $center = WorkCenter::factory()->for($this->a)->create(['timezone' => 'America/Mexico_City']);
    // A zone to mark in: without one the center keeps attendance pending (criterio v0.12, #240).
    attendanceZoneIn($this->a, $center->id);
    $people = Employee::factory()->count(4)->create(['tenant_id' => $this->a->id, 'work_center_id' => $center->id]);
    $mark = fn (Employee $person, App\Modules\Attendance\Enums\MarkType $type, string $local) => App\Modules\Attendance\Models\AttendanceMark::factory()->create([
        'tenant_id' => $this->a->id, 'employee_id' => $person->id, 'work_center_id' => $center->id, 'type' => $type, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(),
    ]);
    foreach ($people as $person) {
        App\Modules\Attendance\Models\AttendanceSchedule::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $person->id, 'starts_by_weekday' => [1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => null, 7 => null]]);
    }
    // Two have not arrived; one came at 08:40 and forgot to end yesterday; one worked 15 h 15 min on Monday: 7 h 15 min of overtime, near the 9 h of 2026.
    $mark($people[2], App\Modules\Attendance\Enums\MarkType::Start, '2026-11-30 07:00');
    $mark($people[2], App\Modules\Attendance\Enums\MarkType::Start, '2026-12-01 08:40');
    $mark($people[3], App\Modules\Attendance\Enums\MarkType::Start, '2026-11-30 06:00');
    $mark($people[3], App\Modules\Attendance\Enums\MarkType::End, '2026-11-30 21:15');
    $mark($people[3], App\Modules\Attendance\Enums\MarkType::Start, '2026-12-01 08:00');
    workIn($this->a);

    expect(attendanceLine($this))->toMatchArray([
        'state' => 'up_to_date',
        'summary' => 'Tu política está revisada, todos los centros tienen zona, todas las personas tienen horario y CURP, la semana pasada nadie rebasó los topes de los arts. 66 y 68 ni quedó sin confirmar, y no hay correcciones ni objeciones por atender ni marcas sin conexión por verificar. '
            .'Hoy: 2 personas sin llegar, 1 con retardo y 1 jornada de ayer sin salida. Esta semana 1 persona está cerca del tope semanal de horas extra.',
        'link' => "/admin/{$this->a->slug}/attendance",
    ]);

    App\Modules\Attendance\Models\CorrectionRequest::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $people[0]->id]);
    // Two hours more on Monday night: 9 h 15 min of overtime, over the cap.
    $mark($people[3], App\Modules\Attendance\Enums\MarkType::Start, '2026-11-30 21:30');
    $mark($people[3], App\Modules\Attendance\Enums\MarkType::End, '2026-11-30 23:30');

    expect(attendanceLine($this))->toMatchArray([
        'state' => 'pending',
        'summary' => 'Hay 1 corrección de día por atender. Hoy: 2 personas sin llegar, 1 con retardo y 1 jornada de ayer sin salida. 1 persona rebasó el tope semanal de horas extra esta semana. Esta semana hubo 1 regreso a trabajar después de marcar la salida.',
        'link' => "/admin/{$this->a->slug}/attendance/corrections",
    ]);
});

it('tells how many people work far from their schedule, without making attendance wait on it', function (): void {
    // Wednesday 25 November 2026: the last 4 whole weeks run from Monday 26 October to Sunday 22 November.
    $this->travelTo(CarbonImmutable::parse('2026-11-25 12:00', 'America/Mexico_City'));
    App\Modules\Attendance\Models\AttendancePolicy::factory()->create(['tenant_id' => $this->a->id]);
    $person = Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => WorkCenter::factory()->for($this->a)->create()->id]);
    // A zone to mark in: without one the center keeps attendance pending (criterio v0.12, #240).
    attendanceZoneIn($this->a, $person->work_center_id);
    App\Modules\Attendance\Models\AttendanceSchedule::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $person->id]);
    // 7 h a day: an hour short of the schedule, and no limit of arts. 66 or 68 broken last week (9 h 30 min a day broke one, #240).
    foreach (['2026-11-16', '2026-11-17', '2026-11-18', '2026-11-19', '2026-11-20'] as $date) {
        $start = CarbonImmutable::parse("{$date} 08:00", 'America/Mexico_City');
        App\Modules\Attendance\Models\AttendanceMark::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id, 'type' => App\Modules\Attendance\Enums\MarkType::Start, 'marked_at' => $start->utc()]);
        App\Modules\Attendance\Models\AttendanceMark::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id, 'type' => App\Modules\Attendance\Enums\MarkType::End, 'marked_at' => $start->addMinutes(420)->utc()]);
    }
    workIn($this->a);

    expect(attendanceLine($this))->toMatchArray([
        'state' => 'up_to_date',
        'summary' => 'Tu política está revisada, todos los centros tienen zona, todas las personas tienen horario y CURP, la semana pasada nadie rebasó los topes de los arts. 66 y 68 ni quedó sin confirmar, y no hay correcciones ni objeciones por atender ni marcas sin conexión por verificar. '
            .'1 persona trabaja en promedio más de 30 min al día lejos de su horario en las últimas 4 semanas: revisa «Desfasados» en Horarios.',
        'link' => "/admin/{$this->a->slug}/attendance",
    ]);
});

it('tells how many centers mark by rules of their own, without making attendance wait on it (criterio 4.1, v0.13)', function (): void {
    App\Modules\Attendance\Models\AttendancePolicy::factory()->create(['tenant_id' => $this->a->id, 'centers_may_override' => true]);
    foreach (['Planta', 'Bodega'] as $name) {
        $center = WorkCenter::factory()->for($this->a)->create(['name' => $name]);
        attendanceZoneIn($this->a, $center->id);
        App\Modules\Attendance\Models\AttendanceCenterMode::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $center->id, 'mode' => 'company', 'out_of_zone' => 'allow_and_flag']);
    }
    workIn($this->a);

    expect(attendanceLine($this))->toMatchArray([
        'state' => 'up_to_date',
        'summary' => 'Tu política está revisada, todos los centros tienen zona, todas las personas tienen horario y CURP, la semana pasada nadie rebasó los topes de los arts. 66 y 68 ni quedó sin confirmar, y no hay correcciones ni objeciones por atender ni marcas sin conexión por verificar. '
            .'2 centros tienen reglas propias de zona, QR, tolerancia u horas extra.',
    ]);
});

it('tells how many people may also mark in another center, without making attendance wait on it (criterio 4.2)', function (): void {
    App\Modules\Attendance\Models\AttendancePolicy::factory()->create(['tenant_id' => $this->a->id]);
    [$plant, $office] = [WorkCenter::factory()->for($this->a)->create(['name' => 'Planta']), WorkCenter::factory()->for($this->a)->create(['name' => 'Oficinas'])];
    attendanceZoneIn($this->a, $plant->id);
    attendanceZoneIn($this->a, $office->id);
    foreach (['Ana', 'Bob'] as $name) {
        $person = Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $plant->id, 'name' => $name]);
        App\Modules\Attendance\Models\AttendanceSchedule::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $person->id]);
        App\Modules\Attendance\Models\AttendancePersonCenter::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $person->id, 'work_center_id' => $office->id]);
    }
    workIn($this->a);

    expect(attendanceLine($this))->toMatchArray([
        'state' => 'up_to_date',
        'summary' => 'Tu política está revisada, todos los centros tienen zona, todas las personas tienen horario y CURP, la semana pasada nadie rebasó los topes de los arts. 66 y 68 ni quedó sin confirmar, y no hay correcciones ni objeciones por atender ni marcas sin conexión por verificar. '
            .'2 personas pueden marcar también en otro centro además del suyo.',
    ]);
});

it('tells how many people have a badge for the center\'s tablet and how many marks were made there this week, without making attendance wait on it (criterio 4.2)', function (): void {
    App\Modules\Attendance\Models\AttendancePolicy::factory()->create(['tenant_id' => $this->a->id]);
    $plant = WorkCenter::factory()->for($this->a)->create(['name' => 'Planta']);
    attendanceZoneIn($this->a, $plant->id);
    $kiosk = App\Modules\Attendance\Models\KioskDevice::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $plant->id]);
    $person = Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $plant->id, 'name' => 'Ana']);
    App\Modules\Attendance\Models\AttendanceSchedule::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $person->id]);
    $badge = App\Modules\WorkerAccess\Models\WorkerBadge::factory()->withPin()->create(['tenant_id' => $this->a->id, 'employee_id' => $person->id]);
    App\Modules\Attendance\Models\AttendanceMark::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $person->id, 'work_center_id' => $plant->id, 'marked_at' => now(),
        'method' => App\Modules\Attendance\Enums\MarkMethod::KioskBadge, 'badge_id' => $badge->id, 'kiosk_id' => $kiosk->id]);
    workIn($this->a);

    expect(attendanceLine($this)['summary'])->toEndWith('1 persona tiene gafete para la tableta del centro; esta semana se hizo 1 marca en la tableta.');
});

describe('what Humi knew nothing of (M7)', function (): void {
    beforeEach(function (): void {
        // Wednesday 11 November 2026 in Mexico City: the last week that ended is the one of Monday 2 November.
        $this->travelTo(CarbonImmutable::parse('2026-11-11 12:00', 'America/Mexico_City'));
        App\Modules\Attendance\Models\AttendancePolicy::factory()->create(['tenant_id' => $this->a->id]);
        $this->center = WorkCenter::factory()->for($this->a)->create();
        attendanceZoneIn($this->a, $this->center->id);
        $this->scheduled = function (string $name = 'Zafiro Luna'): Employee {
            $person = Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $this->center->id, 'name' => $name]);
            App\Modules\Attendance\Models\AttendanceSchedule::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $person->id]);

            return $person;
        };
        $this->overLimit = function (Employee $person): void {
            // 13 h on Tuesday the 3rd: over the 12 h a day of art. 68.
            foreach ([[App\Modules\Attendance\Enums\MarkType::Start, '07:00'], [App\Modules\Attendance\Enums\MarkType::End, '20:00']] as [$type, $time]) {
                App\Modules\Attendance\Models\AttendanceMark::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $person->id, 'work_center_id' => $this->center->id,
                    'type' => $type, 'marked_at' => CarbonImmutable::parse("2026-11-03 {$time}", 'America/Mexico_City')->utc()]);
            }
        };
        $this->waiting = fn (Employee $person) => App\Modules\Attendance\Models\WeeklyConfirmation::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $person->id, 'week_start' => '2026-11-02']);
    });

    it('tells the centers in use with no zone to mark and sends to the setup', function (): void {
        ($this->scheduled)();
        WorkCenter::factory()->for($this->a)->create();
        workIn($this->a);

        expect(attendanceLine($this))->toMatchArray(['state' => 'pending', 'summary' => '1 centro no tiene zona para marcar.', 'link' => "/admin/{$this->a->slug}/attendance/setup"]);

        WorkCenter::factory()->for($this->a)->create();

        expect(attendanceLine($this)['summary'])->toBe('2 centros no tienen zona para marcar.');
    });

    it('tells the people who broke a limit of arts. 66 or 68 last week and sends to the weeks at risk, never who', function (): void {
        ($this->overLimit)(($this->scheduled)());
        workIn($this->a);

        $line = attendanceLine($this);

        expect($line)->toMatchArray([
            'state' => 'pending',
            'summary' => 'La semana pasada 1 persona rebasó un tope de los arts. 66 y 68.',
            'link' => "/admin/{$this->a->slug}/attendance?status=at_risk",
        ])->and(json_encode($line, JSON_THROW_ON_ERROR))->not->toContain('Zafiro');

        ($this->overLimit)(($this->scheduled)('Ámbar Sol'));

        expect(attendanceLine($this)['summary'])->toBe('La semana pasada 2 personas rebasaron un tope de los arts. 66 y 68.');
    });

    it('tells the people who have not confirmed last week and sends to the weeks waiting, never who', function (): void {
        ($this->waiting)(($this->scheduled)());
        workIn($this->a);

        $line = attendanceLine($this);

        expect($line)->toMatchArray([
            'state' => 'pending',
            'summary' => '1 persona no ha confirmado su semana pasada.',
            'link' => "/admin/{$this->a->slug}/attendance?status=pending",
        ])->and(json_encode($line, JSON_THROW_ON_ERROR))->not->toContain('Zafiro');

        ($this->waiting)(($this->scheduled)('Ámbar Sol'));

        expect(attendanceLine($this)['summary'])->toBe('2 personas no han confirmado su semana pasada.');
    });

    it('sends to the marks to review before the limits, to the limits before the weeks waiting, and those before the setup', function (): void {
        $zafiro = ($this->scheduled)();
        ($this->waiting)($zafiro);
        WorkCenter::factory()->for($this->a)->create();
        workIn($this->a);

        expect(attendanceLine($this)['link'])->toBe("/admin/{$this->a->slug}/attendance?status=pending");

        ($this->overLimit)($zafiro);

        expect(attendanceLine($this))->toMatchArray([
            'link' => "/admin/{$this->a->slug}/attendance?status=at_risk",
            'summary' => '1 centro no tiene zona para marcar. La semana pasada 1 persona rebasó un tope de los arts. 66 y 68. 1 persona no ha confirmado su semana pasada.',
        ]);

        Tests\Support\OfflineDeliveries::accepted($zafiro, '2026-11-04 09:00', flags: [App\Modules\Attendance\Enums\ReviewFlag::NoPosition]);

        expect(attendanceLine($this)['link'])->toBe("/admin/{$this->a->slug}/attendance/corrections?status=offline");
    });
});

describe('marks made without a connection', function (): void {
    /** A company with its policy and one person with a schedule: only what the test adds is left to attend. */
    function attendanceReady(object $test): Employee
    {
        App\Modules\Attendance\Models\AttendancePolicy::factory()->create(['tenant_id' => $test->a->id]);
        $zafiro = Employee::factory()->create(['tenant_id' => $test->a->id, 'name' => 'Zafiro Luna']);
        attendanceZoneIn($test->a, $zafiro->work_center_id);
        App\Modules\Attendance\Models\AttendanceSchedule::factory()->create(['tenant_id' => $test->a->id, 'employee_id' => $zafiro->id]);

        return $zafiro;
    }

    it('counts the ones that need review and sends to them, never whose they are, their note nor their flags', function (): void {
        $zafiro = attendanceReady($this);
        $flag = [App\Modules\Attendance\Enums\ReviewFlag::NoPosition];
        Tests\Support\OfflineDeliveries::accepted($zafiro, '2026-11-02 09:00', flags: $flag, justification: 'Cita médica Zafiro');
        workIn($this->a);

        $line = attendanceLine($this);

        expect($line)->toMatchArray([
            'state' => 'pending',
            'summary' => 'Hay 1 marca sin conexión por verificar con banderas o con más de 7 días.',
            'link' => "/admin/{$this->a->slug}/attendance/corrections?status=offline",
        ])->and(json_encode($line, JSON_THROW_ON_ERROR))->not->toContain('Zafiro')->not->toContain('Cita médica')->not->toContain('no_position');

        Tests\Support\OfflineDeliveries::accepted($zafiro, '2026-11-03 09:00', receivedAt: CarbonImmutable::now()->subDays(9));

        expect(attendanceLine($this)['summary'])->toBe('Hay 2 marcas sin conexión por verificar con banderas o con más de 7 días.');
    });

    it('does not put attendance pending for a recent mark with no flags, a reviewed one, or another company\'s', function (): void {
        $zafiro = attendanceReady($this);
        Tests\Support\OfflineDeliveries::accepted($zafiro, '2026-11-02 09:00', receivedAt: CarbonImmutable::now()->subHour());
        $reviewed = Tests\Support\OfflineDeliveries::accepted($zafiro, '2026-11-03 09:00', flags: [App\Modules\Attendance\Enums\ReviewFlag::WideInterval]);
        Database\Factories\Attendance\MarkReviewFactory::new()->createOne(['tenant_id' => $this->a->id, 'mark_id' => $reviewed->mark_id]);
        workIn($this->b);
        Tests\Support\OfflineDeliveries::accepted(Employee::factory()->create(['tenant_id' => $this->b->id]), '2026-11-02 09:00', flags: [App\Modules\Attendance\Enums\ReviewFlag::NoPosition]);
        workIn($this->a);

        expect(attendanceLine($this))->toMatchArray(['state' => 'up_to_date', 'stateLabel' => 'Al día']);
    });

    it('puts the queue of corrections, then the disputed weeks, before the marks to review', function (): void {
        $zafiro = attendanceReady($this);
        Tests\Support\OfflineDeliveries::accepted($zafiro, '2026-11-02 09:00', flags: [App\Modules\Attendance\Enums\ReviewFlag::NoPosition]);
        App\Modules\Attendance\Models\WeeklyConfirmation::factory()->disputed()->create(['tenant_id' => $this->a->id, 'employee_id' => $zafiro->id]);
        workIn($this->a);

        expect(attendanceLine($this)['link'])->toBe("/admin/{$this->a->slug}/attendance?status=disputed");

        App\Modules\Attendance\Models\CorrectionRequest::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $zafiro->id]);

        expect(attendanceLine($this))->toMatchArray([
            'link' => "/admin/{$this->a->slug}/attendance/corrections",
            'summary' => 'Hay 1 corrección de día por atender. Hay 1 semana objetada por resolver. Hay 1 marca sin conexión por verificar con banderas o con más de 7 días.',
        ]);
    });

    it('sends to the marks before the setup when both are missing', function (): void {
        App\Modules\Attendance\Models\AttendancePolicy::factory()->create(['tenant_id' => $this->a->id]);
        $person = Employee::factory()->create(['tenant_id' => $this->a->id]);
        Tests\Support\OfflineDeliveries::accepted($person, '2026-11-02 09:00', flags: [App\Modules\Attendance\Enums\ReviewFlag::NoPosition]);
        workIn($this->a);

        expect(attendanceLine($this)['link'])->toBe("/admin/{$this->a->slug}/attendance/corrections?status=offline");
    });
});

it('does not tell attendance to a company without it, and offers the overview to a company with only attendance', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->a->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone')));

    expect(attendanceLine($this))->toBeNull();

    resolve(CompanyModules::class)->syncPlan($this->a->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));

    expect(array_map(fn ($tool): string => $tool::class, resolve(App\Modules\Assistant\Support\ToolRegistry::class)->for($this->scope)))->toContain(GetComplianceOverview::class);
});

it('tells a company without people that its org chart is empty', function (): void {
    expect(overviewLine($this, 'org_chart'))->toBe([
        'key' => 'org_chart',
        'label' => 'Organigrama',
        'state' => 'pending',
        'stateLabel' => 'Pendiente',
        'summary' => 'Aún no cargas a tu gente.',
        'link' => "/admin/{$this->a->slug}/org-chart",
    ]);
});

it('counts the active people and those the chart leaves out, never of another company nor who they are', function (): void {
    $top = Employee::factory()->create(['tenant_id' => $this->a->id]);
    Employee::factory()->reportingTo($top)->create();
    Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Zafiro Luna']);
    Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id]);
    Employee::factory()->count(4)->create(['tenant_id' => $this->b->id]);
    workIn($this->a);

    $line = overviewLine($this, 'org_chart');

    expect($line)->toMatchArray([
        'state' => 'pending',
        'summary' => 'Tu organigrama tiene 3 personas activas; 1 no tiene jefe ni personas a cargo y no aparece en el árbol.',
        'link' => "/admin/{$this->a->slug}/org-chart/quality",
    ])->and(json_encode($line, JSON_THROW_ON_ERROR))->not->toContain('Zafiro');

    Employee::factory()->count(2)->create(['tenant_id' => $this->a->id]);

    expect(overviewLine($this, 'org_chart')['summary'])->toBe('Tu organigrama tiene 5 personas activas; 3 no tienen jefe ni personas a cargo y no aparecen en el árbol.');
});

it('puts the org chart up to date when everyone is in the tree', function (): void {
    Employee::factory()->reportingTo(Employee::factory()->create(['tenant_id' => $this->a->id]))->create();
    workIn($this->a);

    expect(overviewLine($this, 'org_chart'))->toMatchArray(['state' => 'up_to_date', 'stateLabel' => 'Al día', 'summary' => 'Las 2 personas activas están en el árbol del organigrama.', 'link' => "/admin/{$this->a->slug}/org-chart"]);
});

it('does not tell the org chart to a company without it, and offers the overview to a company with only the org chart', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->a->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone')));

    expect(overviewLine($this, 'org_chart'))->toBeNull();

    resolve(CompanyModules::class)->syncPlan($this->a->id, ['org_chart'], CarbonImmutable::now(config('app.display_timezone')));

    expect(array_map(fn ($tool): string => $tool::class, resolve(App\Modules\Assistant\Support\ToolRegistry::class)->for($this->scope)))->toContain(GetComplianceOverview::class);
});

it('tells a company that has Compensación where its collective contract stands, without anything loaded yet', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->a->id, ['nom035', 'compensation'], CarbonImmutable::now(config('app.display_timezone')));

    expect(overviewLine($this, 'compensation'))->toBe([
        'key' => 'compensation',
        'label' => 'Compensación',
        'state' => 'pending',
        'stateLabel' => 'Pendiente',
        'summary' => 'Aún no cargas a tu gente para costear el contrato colectivo.',
        'link' => "/admin/{$this->a->slug}/compensation",
    ]);
});

it('does not tell Compensación to a company whose plan does not include it, and tells it once the module is granted', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->a->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone')));

    expect(overviewLine($this, 'compensation'))->toBeNull();

    resolve(App\Modules\Tenancy\Actions\GrantModule::class)->handle($this->a, 'compensation', 'Contratado por separado', null, superadmin());

    expect(overviewLine($this, 'compensation'))->not->toBeNull();
});

it('counts the people the cost covers, the categories without a salary and the scenarios, never a salary nor a person of any company', function (): void {
    Carbon::setTestNow('2026-11-04 10:00:00');
    $grade = App\Modules\Organization\Models\JobGrade::factory()->create(['tenant_id' => $this->a->id]);
    App\Modules\Compensation\Models\GradeSalary::factory()->create(['tenant_id' => $this->a->id, 'job_grade_id' => $grade->id, 'daily_salary_cents' => 98_765, 'effective_from' => '2026-01-01']);
    Employee::factory()->count(2)->create(['tenant_id' => $this->a->id, 'name' => 'Zafiro Luna', 'job_grade_id' => $grade->id, 'hired_on' => '2025-01-01', 'staff_group' => 'unionized', 'state' => 'JAL']);
    Employee::factory()->create(['tenant_id' => $this->a->id, 'job_grade_id' => null]);
    App\Modules\Organization\Models\JobGrade::factory()->create(['tenant_id' => $this->a->id]);
    App\Modules\Compensation\Models\Scenario::factory()->count(2)->create(['tenant_id' => $this->b->id]);
    workIn($this->a);

    $line = overviewLine($this, 'compensation');

    expect($line)->toMatchArray([
        'state' => 'in_progress',
        'stateLabel' => 'En curso',
        'summary' => 'El costo cubre a 2 de 3 personas; 1 categoría no tiene salario. Aún no armas ningún escenario.',
    ])->and(json_encode($line, JSON_THROW_ON_ERROR))->not->toContain('Zafiro');
    // The summary carries no ids, so a salary cannot hide in it by chance.
    expect($line['summary'])->not->toContain('987');

    Employee::query()->whereNull('job_grade_id')->delete();
    App\Modules\Compensation\Models\GradeSalary::factory()->create(['tenant_id' => $this->a->id, 'job_grade_id' => App\Modules\Organization\Models\JobGrade::query()->whereKeyNot($grade->id)->value('id'), 'daily_salary_cents' => 60_000, 'effective_from' => '2026-01-01']);
    App\Modules\Compensation\Models\Scenario::factory()->create(['tenant_id' => $this->a->id]);

    expect(overviewLine($this, 'compensation'))->toMatchArray([
        'state' => 'up_to_date',
        'stateLabel' => 'Al día',
        'summary' => 'El costo cubre a las 2 personas. Tienes 1 escenario activo.',
    ]);

    App\Modules\Compensation\Models\Scenario::factory()->create(['tenant_id' => $this->a->id]);
    App\Modules\Compensation\Models\GradeSalary::query()->delete();
    App\Modules\Organization\Models\JobGrade::factory()->create(['tenant_id' => $this->a->id]);

    expect(overviewLine($this, 'compensation')['summary'])->toBe('El costo cubre a las 2 personas; 3 categorías no tienen salario. Tienes 2 escenarios activos.');
});

it('tells a company that only costs an average payroll that it has started, and where to go to cost it person by person', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->a->id, ['nom035', 'compensation'], CarbonImmutable::now(config('app.display_timezone')));
    App\Modules\Compensation\Models\Scenario::factory()->average()->count(2)->create(['tenant_id' => $this->a->id]);
    App\Modules\Compensation\Models\Scenario::factory()->average()->archived()->create(['tenant_id' => $this->a->id]);
    App\Modules\Compensation\Models\Scenario::factory()->average()->create(['tenant_id' => $this->b->id]);
    workIn($this->a);

    $line = overviewLine($this, 'compensation');

    // Nothing of the average (the headcount, the salary) nor of the other company: only how many.
    expect($line)->toBe([
        'key' => 'compensation',
        'label' => 'Compensación',
        'state' => 'in_progress',
        'stateLabel' => 'En curso',
        'summary' => 'Aún no cargas a tu gente para costear de sueldo en sueldo. Tienes 2 escenarios con una plantilla promedio.',
        'link' => "/admin/{$this->a->slug}/compensation/quick",
    ]);
});

it('adds the scenarios of an average payroll to what it tells of a company that has loaded its people', function (): void {
    $grade = App\Modules\Organization\Models\JobGrade::factory()->create(['tenant_id' => $this->a->id]);
    App\Modules\Compensation\Models\GradeSalary::factory()->create(['tenant_id' => $this->a->id, 'job_grade_id' => $grade->id, 'daily_salary_cents' => 50_000, 'effective_from' => '2026-01-01']);
    Employee::factory()->count(2)->create(['tenant_id' => $this->a->id, 'job_grade_id' => $grade->id, 'hired_on' => '2025-01-01', 'staff_group' => 'unionized', 'state' => 'JAL']);
    App\Modules\Compensation\Models\Scenario::factory()->create(['tenant_id' => $this->a->id]);
    App\Modules\Compensation\Models\Scenario::factory()->average()->create(['tenant_id' => $this->a->id]);
    Carbon::setTestNow('2026-11-04 10:00:00');
    workIn($this->a);

    expect(overviewLine($this, 'compensation')['summary'])->toBe('El costo cubre a las 2 personas. Tienes 1 escenario activo y 1 con una plantilla promedio.');
});

it('tells someone who may not see compensation nothing of it', function (): void {
    App\Modules\Compensation\Models\Scenario::factory()->create(['tenant_id' => $this->a->id]);
    $this->scope = assistantScopeIn($this->a, TenantRole::Viewer);

    expect(overviewLine($this, 'compensation'))->toBe([
        'key' => 'compensation',
        'label' => 'Compensación',
        'state' => 'not_applicable',
        'stateLabel' => 'No aplica',
        'summary' => 'Compensación solo la ven quienes tienen ese permiso.',
        'link' => "/admin/{$this->a->slug}",
    ]);
});

/** A published policy of prevention of `$tenant` that reached `$center`. */
function humiPolicyReaching(Tenant $tenant, WorkCenter $center): App\Modules\Disclosure\Models\Document
{
    $policy = App\Modules\Disclosure\Models\Document::factory()->published()->create(['tenant_id' => $tenant->id]);
    App\Modules\Disclosure\Models\DocumentCenter::factory()->create(['tenant_id' => $tenant->id, 'document_id' => $policy->id, 'work_center_id' => $center->id]);

    return $policy;
}

it('tells a company that has not published its policy of prevention', function (): void {
    expect(overviewLine($this, 'disclosure'))->toBe([
        'key' => 'disclosure',
        'label' => 'Difusión',
        'state' => 'pending',
        'stateLabel' => 'Pendiente',
        'summary' => 'Aún no publicas tu política de prevención de riesgos psicosociales.',
        'link' => "/admin/{$this->a->slug}/disclosure/policy",
    ]);
});

it('counts the centers in use the policy reached, never those of another company', function (): void {
    $plant = WorkCenter::factory()->for($this->a)->create();
    $offices = WorkCenter::factory()->for($this->a)->create();
    WorkCenter::factory()->for($this->a)->create(['archived_at' => now()]);
    $policy = humiPolicyReaching($this->a, $plant);
    humiPolicyReaching($this->b, WorkCenter::factory()->for($this->b)->create());
    workIn($this->a);

    expect(overviewLine($this, 'disclosure'))->toMatchArray(['state' => 'pending', 'summary' => 'Tu política de prevención está publicada en 1 de 2 centros de trabajo.']);

    App\Modules\Disclosure\Models\DocumentCenter::factory()->create(['tenant_id' => $this->a->id, 'document_id' => $policy->id, 'work_center_id' => $offices->id]);

    expect(overviewLine($this, 'disclosure'))->toMatchArray([
        'state' => 'up_to_date',
        'stateLabel' => 'Al día',
        'summary' => 'Tu política de prevención está publicada en tus 2 centros de trabajo.',
    ]);
});

it('does not tell the disclosure to a company without NOM-035', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->a->id, ['nom037'], CarbonImmutable::now(config('app.display_timezone')));

    expect(overviewLine($this, 'disclosure'))->toBeNull();
});

it('says the results are not shown under the minimum the last survey froze, not the platform’s', function (): void {
    $this->a->update(['min_group' => 5]);
    humiSurveyAnsweredBy(Survey::factory()->closed()->create(['tenant_id' => $this->a->id, 'closed_at' => '2026-11-10 18:00:00', 'min_group' => 8]), 7);
    workIn($this->a);

    expect(overviewLine($this, 'climate')['summary'])->toBe('La última encuesta de clima cerró el 10 de noviembre con menos de 8 respuestas: sus resultados no se muestran.');
});

it('says the last survey closed with no answers when it froze no minimum', function (): void {
    humiSurveyAnsweredBy(Survey::factory()->closed()->create(['tenant_id' => $this->a->id, 'closed_at' => '2026-11-10 18:00:00', 'min_group' => 1]), 0);
    workIn($this->a);

    expect(overviewLine($this, 'climate')['summary'])->toBe('La última encuesta de clima cerró el 10 de noviembre sin respuestas: no hay resultados que mostrar.');
});

describe('overtime to authorize and the internal cap (criterios 2.3 and 2.10)', function (): void {
    beforeEach(function (): void {
        // Tuesday 1 December 2026 at 12:00 in Mexico City; the week of 30 November.
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00', 'America/Mexico_City'));
        $this->policy = App\Modules\Attendance\Models\AttendancePolicy::factory()->create(['tenant_id' => $this->a->id, 'overtime_requires_authorization' => true]);
        $this->center = WorkCenter::factory()->for($this->a)->create(['timezone' => 'America/Mexico_City']);
        attendanceZoneIn($this->a, $this->center->id);
        $this->zafiro = Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $this->center->id, 'name' => 'Zafiro Luna']);
        App\Modules\Attendance\Models\AttendanceSchedule::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $this->zafiro->id]);
        $this->waitingDay = fn (string $date) => App\Modules\Attendance\Models\OvertimeDay::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $this->zafiro->id, 'date' => $date]);
    });

    it('counts the days with overtime to authorize, puts attendance pending and sends to «Horas extra», never whose nor the reason', function (): void {
        ($this->waitingDay)('2026-11-23');
        App\Modules\Attendance\Models\OvertimeDecision::factory()->notAuthorized()->create(['tenant_id' => $this->a->id, 'employee_id' => $this->zafiro->id, 'date' => '2026-11-16', 'reason' => 'Sin orden del supervisor']);
        workIn($this->a);

        $line = attendanceLine($this);

        expect($line)->toMatchArray([
            'state' => 'pending',
            'stateLabel' => 'Pendiente',
            'summary' => 'Hay 1 día de horas extra por autorizar.',
            'link' => "/admin/{$this->a->slug}/attendance/overtime",
        ])->and(json_encode($line, JSON_THROW_ON_ERROR))->not->toContain('Zafiro')->not->toContain('Sin orden');

        ($this->waitingDay)('2026-11-24');

        expect(attendanceLine($this)['summary'])->toBe('Hay 2 días de horas extra por autorizar.');
    });

    it('sends to the marks to review before the overtime, and to the overtime before the weeks at risk', function (): void {
        ($this->waitingDay)('2026-11-23');
        // 13 h on Tuesday 24 November: over the 12 h a day of art. 68, last week.
        foreach ([[App\Modules\Attendance\Enums\MarkType::Start, '07:00'], [App\Modules\Attendance\Enums\MarkType::End, '20:00']] as [$type, $time]) {
            App\Modules\Attendance\Models\AttendanceMark::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $this->zafiro->id, 'work_center_id' => $this->center->id,
                'type' => $type, 'marked_at' => CarbonImmutable::parse("2026-11-24 {$time}", 'America/Mexico_City')->utc()]);
        }
        workIn($this->a);

        expect(attendanceLine($this)['link'])->toBe("/admin/{$this->a->slug}/attendance/overtime");

        Tests\Support\OfflineDeliveries::accepted($this->zafiro, '2026-11-25 09:00', flags: [App\Modules\Attendance\Enums\ReviewFlag::NoPosition]);

        expect(attendanceLine($this)['link'])->toBe("/admin/{$this->a->slug}/attendance/corrections?status=offline");
    });

    it('only tells how many people went past their internal cap this week, never who, without making attendance wait on it', function (): void {
        $this->policy->update(['overtime_requires_authorization' => false, 'internal_overtime_cap_hours' => 1]);
        $worked = function (Employee $person, string $end): void {
            foreach ([[App\Modules\Attendance\Enums\MarkType::Start, '2026-11-30 08:00'], [App\Modules\Attendance\Enums\MarkType::End, $end]] as [$type, $local]) {
                App\Modules\Attendance\Models\AttendanceMark::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $person->id, 'work_center_id' => $this->center->id,
                    'type' => $type, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc()]);
            }
        };
        // 2 h of overtime on Monday: past the 1 h of the internal cap.
        $worked($this->zafiro, '2026-11-30 18:00');
        workIn($this->a);

        $line = attendanceLine($this);

        expect($line)->toMatchArray(['state' => 'up_to_date', 'link' => "/admin/{$this->a->slug}/attendance"])
            ->and($line['summary'])->toEndWith('Esta semana 1 persona pasó el tope interno de horas extra de su centro.')
            ->and(json_encode($line, JSON_THROW_ON_ERROR))->not->toContain('Zafiro');

        $ambar = Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $this->center->id, 'name' => 'Ámbar Sol']);
        App\Modules\Attendance\Models\AttendanceSchedule::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $ambar->id]);
        $worked($ambar, '2026-11-30 19:00');

        expect(attendanceLine($this)['summary'])->toEndWith('Esta semana 2 personas pasaron el tope interno de horas extra de su centro.');
    });
});
