<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\LunchRule;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Contracts\WorkerSection;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Data\WorkerSectionLink;
use App\Modules\WorkerAccess\Http\Controllers\Api\HomeController;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\AttendanceMarkFactory;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Testing\TestResponse;

mutates(HomeController::class);

/* The start of the app: the person's day and their tools, as data and with nothing of anybody else (contract §4). */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 15:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Aceros del Norte', 'slug' => 'aceros']);
    $this->other = Tenant::factory()->create(['slug' => 'otra']);
    workIn($this->tenant);
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations'], CarbonImmutable::now(config('app.display_timezone')));
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Apodaca', 'timezone' => 'America/Monterrey']);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Mariana Ríos']);
    $this->token = AppSessions::open(WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]))['token'];
});

function appHome(string $slug = 'aceros'): TestResponse
{
    return test()->getJson("/api/worker/v1/companies/{$slug}/home", ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token]);
}

/** A tool that offers `$link` to whoever asks, tagged as every module tags theirs. */
function appSection(string $name, Closure $link): void
{
    app()->bind($name, fn (): WorkerSection => new readonly class($link) implements WorkerSection
    {
        public function __construct(private Closure $link) {}

        public function for(WorkerIdentity $person): ?WorkerSectionLink
        {
            return ($this->link)($person);
        }
    });
    app()->tag([$name], 'worker.sections');
}

it('answers the company, the person, no day without attendance, and their tools, exactly as the contract says', function (): void {
    appSection('test.vacations', fn (): WorkerSectionLink => new WorkerSectionLink('vacations', 'Mis vacaciones', 'Su saldo.', 'https://humetria.test/me/aceros/vacations', 2));
    appSection('test.center', fn (): WorkerSectionLink => new WorkerSectionLink('center', 'Avisos', 'Políticas.', 'https://humetria.test/w/secret/1', external: true));

    appHome()->assertOk()->assertExactJson([
        'now' => '2026-12-04T15:00:00Z',
        'company' => ['slug' => 'aceros', 'name' => 'Aceros del Norte', 'initials' => 'AN', 'logo' => null, 'logoDark' => null, 'colors' => null],
        'person' => ['firstName' => 'Mariana', 'fullName' => 'Mariana Ríos'],
        'day' => null,
        'sections' => [
            ['key' => 'vacations', 'label' => 'Mis vacaciones', 'description' => 'Su saldo.', 'pending' => 2, 'externalUrl' => null],
            ['key' => 'center', 'label' => 'Avisos', 'description' => 'Políticas.', 'pending' => 0, 'externalUrl' => 'https://humetria.test/w/secret/1'],
        ],
    ]);
});

it('answers the detail a tool gives of what waits in it, only for the tool that gives one', function (): void {
    appSection('test.expenses', fn (): WorkerSectionLink => new WorkerSectionLink('expenses', 'Mis gastos', 'Lo que ha pedido.', 'https://humetria.test/me/aceros/expenses', 3, detail: ['missingReceipts' => 1, 'teamUrl' => 'https://humetria.test/me/aceros/expenses/team']));
    appSection('test.vacations', fn (): WorkerSectionLink => new WorkerSectionLink('vacations', 'Mis vacaciones', 'Su saldo.', 'https://humetria.test/me/aceros/vacations', 2));

    expect(appHome()->assertOk()->json('sections'))->toBe([
        ['key' => 'vacations', 'label' => 'Mis vacaciones', 'description' => 'Su saldo.', 'pending' => 2, 'externalUrl' => null],
        ['key' => 'expenses', 'label' => 'Mis gastos', 'description' => 'Lo que ha pedido.', 'pending' => 3, 'externalUrl' => null, 'detail' => ['missingReceipts' => 1, 'teamUrl' => 'https://humetria.test/me/aceros/expenses/team']],
    ]);
});

it('answers their day where the company keeps the registro de jornada: the center, its clock, the schedule and their own marks', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));
    AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'starts_by_weekday' => [5 => 480], 'lunch_minutes' => 45, 'lunch_rule' => LunchRule::Continuous]);
    // 14:02:07.500 UTC, 08:02 in Monterrey.
    // Taken with the QR, inside a zone of the center.
    AttendanceMarkFactory::new()->located()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => MarkType::Start, 'marked_at' => CarbonImmutable::parse('2026-12-04 14:02:07.500', 'UTC'), 'timezone' => 'America/Monterrey']);
    $beto = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    AttendanceMarkFactory::new()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $beto->id, 'work_center_id' => $this->plant->id, 'type' => MarkType::End, 'marked_at' => now()->subMinutes(5)]);

    expect(appHome()->assertOk()->json('day'))->toBe([
        'center' => 'Planta Apodaca',
        'timezone' => 'America/Monterrey',
        'schedule' => ['start' => '08:00', 'minutes' => 480, 'lunchMinutes' => 45, 'lunchCountedMinutes' => 30, 'lunchRule' => 'continuous'],
        'marks' => [['type' => 'start', 'time' => '08:02', 'at' => '2026-12-04T14:02:07Z', 'evidence' => ['qr' => true, 'zone' => true, 'key' => false]]],
        'next' => ['break_start', 'end'],
    ]);
});

it('leaves out a tool that fails, and keeps the others', function (): void {
    appSection('test.broken', fn (): never => throw new RuntimeException('broken tool'));
    appSection('test.team', fn (): WorkerSectionLink => new WorkerSectionLink('team', 'Mi equipo', 'Su equipo.', '/me/aceros/team'));

    expect(array_column(appHome()->assertOk()->json('sections'), 'key'))->toBe(['team']);
});

it('asks the tools about the person of the session', function (): void {
    appSection('test.mine', fn (WorkerIdentity $person): WorkerSectionLink => new WorkerSectionLink('team', "{$person->employeeId}|{$person->personName}|{$person->companyName}", 'Su equipo.', '/'));

    expect(appHome()->json('sections.0.label'))->toBe("{$this->ana->id}|Mariana Ríos|Aceros del Norte");
});

it('does not exist in another company', function (): void {
    appHome('otra')->assertNotFound()->assertExactJson(['code' => 'not_found']);
});

it('takes no session without a token', function (): void {
    $this->token = 'nothing';

    appHome()->assertUnauthorized()->assertExactJson(['code' => 'session_expired']);
});

it('reads the start with the same queries whatever the tools offer', function (int $tools): void {
    foreach (range(1, $tools) as $index) {
        appSection("test.tool{$index}", fn (): WorkerSectionLink => new WorkerSectionLink("tool{$index}", 'Herramienta', 'Algo.', '/'));
    }

    $this->expectsDatabaseQueryCount(APP_HOME_QUERIES);

    appHome()->assertOk();
})->with([1, 5]);

/**
 * The company of the slug, the token, the phone's key, the person and the token's last use; then what the tools of the real
 * modules read to answer, as in the start of the web (HomeTest). The number does not grow with the tools offered.
 */
const APP_HOME_QUERIES = 43;
