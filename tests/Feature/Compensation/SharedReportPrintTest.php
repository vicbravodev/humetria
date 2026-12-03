<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Compensation\Models\GradeSalary;
use App\Modules\Compensation\Models\ReportShare;
use App\Modules\Compensation\Models\SalaryOverride;
use App\Modules\Compensation\Models\Scenario;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\JobGrade;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

mutates(App\Modules\Compensation\Http\Controllers\SharedReportController::class);

// The printed report of a scenario from a temporary link: the same rules as the shared screen (the token is the credential, the
// same expiry, revocation, blocked company and module, throttled, never indexed nor cached), its small groups folded into
// «Otros», no annex by person, nobody named, no other scenario. Each printing goes to the trail without anyone.

beforeEach(function (): void {
    $this->travelTo('2026-11-04 10:00:00');
    config(['results.min_group' => 5]);
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme']);
    workIn($this->tenant);
    $grade = JobGrade::factory()->create(['tenant_id' => $this->tenant->id, 'category' => 'Operador', 'level' => 'A']);
    GradeSalary::factory()->create(['tenant_id' => $this->tenant->id, 'job_grade_id' => $grade->id, 'daily_salary_cents' => 50_000, 'effective_from' => '2026-01-01']);
    foreach (['Producción' => 20, 'Almacén' => 6, 'Dirección' => 2] as $name => $count) {
        $area = Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => $name]);
        foreach (range(1, $count) as $number) {
            Employee::factory()->create(['tenant_id' => $this->tenant->id, 'job_grade_id' => $grade->id, 'area_id' => $area->id, 'hired_on' => '2020-03-15', 'staff_group' => 'unionized', 'state' => 'JAL', 'employee_number' => "{$name}-{$number}"]);
        }
    }
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'job_grade_id' => null, 'hired_on' => null, 'employee_number' => 'E-SECRET']);
    SalaryOverride::factory()->create(['tenant_id' => $this->tenant->id, 'employee_number' => 'Producción-1', 'daily_salary_cents' => 91_234, 'effective_from' => '2026-01-01']);
    $this->scenario = Scenario::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Revisión 2027']);
    Scenario::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'OTRA-PROPUESTA']);
    $this->token = str_repeat('a', 64);
    $this->share = ReportShare::factory()->create(['scenario_id' => $this->scenario->id, 'tenant_id' => $this->tenant->id, 'token_hash' => hash('sha256', $this->token), 'created_at' => now(), 'expires_at' => now()->addDays(2)]);
});

it('prints the report from the link with no account, its small groups folded and nobody named, and records the printing', function (): void {
    $response = $this->get(route('compensation.report.shared.print', $this->token))->assertOk()
        ->assertViewIs('compensation.report-print')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSeeInOrder(['Revisión 2027', 'Acme compartió este reporte. Vence el 6 nov 2026, 04:00 (hora de la Ciudad de México). Por privacidad, los grupos con menos de 5 personas se muestran juntos como «Otros».', '1. De dónde sale el costo', 'Por área', 'Producción', 'Otros'])
        ->assertDontSee('Dirección')->assertDontSee('Almacén')
        ->assertDontSee('E-SECRET')->assertDontSee('Producción-1')->assertDontSee('912.34')
        ->assertDontSee('OTRA-PROPUESTA')
        ->assertDontSee('Otras propuestas')
        ->assertDontSee('<dt>Por</dt>', false)
        ->assertDontSee('Valor para la persona');

    expect(informalWords((string) $response->getContent()))->toBe([]);
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(AuditEntry::query()->where('event', 'compensation.share_printed')->sole())
        ->tenant_id->toBe($this->tenant->id)->actor_id->toBeNull()
        ->metadata->toEqual(['scenario_id' => $this->scenario->id, 'share_id' => $this->share->id]);
});

it('prints nothing when the link is unknown, expired, revoked, of a blocked company or of one without the module: the same page as the screen', function (Closure $break): void {
    $break($this);

    $this->get(route('compensation.report.shared.print', $this->token))->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page->component('compensation/shared-report')->where('report', null)->where('company', null));

    expect(AuditEntry::query()->where('event', 'compensation.share_printed')->exists())->toBeFalse();
})->with([
    'expired, to the second' => function ($test): void {
        Carbon::setTestNow(now()->addDays(2));
    },
    'revoked' => function ($test): void {
        DB::table('compensation_report_shares')->update(['revoked_at' => now()]);
    },
    'unknown' => function ($test): void {
        $test->token = str_repeat('b', 64);
    },
    'blocked company' => function ($test): void {
        $test->tenant->update(suspension());
    },
    'company without the module' => function ($test): void {
        App\Modules\Tenancy\Models\TenantModule::factory()->for($test->tenant)->create(['module' => 'nom035']);
    },
]);

it('is throttled per link like the shared screen', function (): void {
    expect(app('router')->getRoutes()->getByName('compensation.report.shared.print')->gatherMiddleware())->toContain('throttle:compensation-report-links');
});

it('gives the shared screen the address of its printed report', function (): void {
    $this->get(route('compensation.report.shared', $this->token))->assertInertia(fn (Assert $page) => $page->where('printUrl', route('compensation.report.shared.print', $this->token)));
});
