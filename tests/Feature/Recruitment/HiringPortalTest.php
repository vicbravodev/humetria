<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Actions\DisableHiringManager;
use App\Modules\Recruitment\Actions\EnableHiringManager;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Models\HiringManager;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

mutates(EnableHiringManager::class, DisableHiringManager::class);

// «Jefes que contratan» (design §6.4): RH marks, person by person, who answers for hiring from their portal. With the mark
// the person sees «Contratación» in /me: their requisitions, the candidates of their vacancies and their scorecards; never a
// button to move, reject or offer.

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-11-27 18:00:00');
    Notification::fake();
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $this->center = WorkCenter::factory()->create(['tenant_id' => $this->a->id, 'name' => 'CEDIS Escobedo']);
    $this->area = Area::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Mantenimiento']);
    $this->boss = Employee::factory()->create([
        'tenant_id' => $this->a->id, 'name' => 'Jesús Treviño Garza', 'email' => 'jesus@acme.mx', 'job_title' => 'Jefe de mantenimiento',
        'work_center_id' => $this->center->id, 'area_id' => $this->area->id,
    ]);
});

/** Collects what is logged from now on, as [message, context]. */
function hiringLogs(): ArrayObject
{
    $lines = new ArrayObject;
    Log::listen(function (MessageLogged $logged) use ($lines): void {
        $lines[] = [$logged->message, $logged->context];
    });

    return $lines;
}

/** RH marks the person as a hiring manager, as the settings tab does. */
function markHiringManager(object $test, Employee $person): void
{
    $test->post(route('tenant.recruitment.settings.hiring-managers.store', $test->a), ['employee_id' => $person->id])->assertSessionHasNoErrors();
    workIn($test->a);
}

section('the «Jefes que contratan» tab', function (): void {
    it('RH marks an active person, and the tab lists them with their vacancies and requisitions', function (): void {
        $logs = hiringLogs();

        markHiringManager($this, $this->boss);

        $manager = HiringManager::query()->sole();
        expect($manager->only(['employee_id', 'enabled_by_user_id']))->toBe(['employee_id' => $this->boss->id, 'enabled_by_user_id' => $this->owner->id])
            ->and(AuditEntry::query()->where('event', 'recruitment.hiring_manager_enabled')->sole()->only(['subject_id', 'metadata']))->toBe(['subject_id' => $manager->id, 'metadata' => ['employee_id' => $this->boss->id]])
            ->and(array_values(array_filter($logs->getArrayCopy(), fn (array $line): bool => $line[0] === 'recruitment.hiring_manager_enabled')))
            ->toBe([['recruitment.hiring_manager_enabled', ['employee_id' => $this->boss->id, 'by' => $this->owner->id]]]);

        Vacancy::factory()->create(['tenant_id' => $this->a->id, 'hiring_manager_employee_id' => $this->boss->id]);
        Requisition::factory()->count(2)->create(['tenant_id' => $this->a->id, 'requested_by_employee_id' => $this->boss->id]);

        $this->get(route('tenant.recruitment.settings.show', [$this->a, 'tab' => 'hiring']))->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'hiring')
            ->where('counts.hiringManagers', 1)
            ->has('hiringManagers.data', 1)
            ->where('hiringManagers.data.0', [
                'employeeId' => $this->boss->id, 'name' => 'Jesús Treviño Garza', 'where' => 'Mantenimiento · CEDIS Escobedo',
                'vacancies' => 1, 'requisitions' => 2, 'since' => '2026-11-27', 'active' => true,
            ]));
    });

    it('marks only an active person of the company, once', function (): void {
        $gone = Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id]);
        $other = Employee::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
        $store = fn (string $id) => $this->post(route('tenant.recruitment.settings.hiring-managers.store', $this->a), ['employee_id' => $id]);

        $store($gone->id)->assertSessionHasErrors('employee_id');
        $store($other->id)->assertSessionHasErrors('employee_id');
        $store('not-a-uuid')->assertSessionHasErrors('employee_id');
        $store($this->boss->id)->assertSessionHasNoErrors();
        $store($this->boss->id)->assertSessionHasErrors('employee_id');
        workIn($this->a);

        expect(HiringManager::query()->pluck('employee_id')->all())->toBe([$this->boss->id])
            ->and(fn () => resolve(EnableHiringManager::class)->handle($gone->id, $this->owner->id))->toThrow(ValidationException::class);
    });

    it('RH takes the mark away: the vacancies keep their hiring manager, and it goes to the audit trail', function (): void {
        markHiringManager($this, $this->boss);
        $vacancy = Vacancy::factory()->create(['tenant_id' => $this->a->id, 'hiring_manager_employee_id' => $this->boss->id]);
        $logs = hiringLogs();

        $this->delete(route('tenant.recruitment.settings.hiring-managers.destroy', [$this->a, $this->boss->id]))->assertSessionHasNoErrors()->assertRedirect();
        workIn($this->a);

        expect(HiringManager::query()->count())->toBe(0)
            ->and($vacancy->refresh()->hiring_manager_employee_id)->toBe($this->boss->id)
            ->and(AuditEntry::query()->where('event', 'recruitment.hiring_manager_disabled')->sole()->metadata)->toBe(['employee_id' => $this->boss->id])
            ->and(array_values(array_filter($logs->getArrayCopy(), fn (array $line): bool => $line[0] === 'recruitment.hiring_manager_disabled')))
            ->toBe([['recruitment.hiring_manager_disabled', ['employee_id' => $this->boss->id, 'by' => $this->owner->id]]]);
        $this->delete(route('tenant.recruitment.settings.hiring-managers.destroy', [$this->a, $this->boss->id]))->assertNotFound();
    });

    it('searches the active people not marked yet, by name only', function (): void {
        Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Martha Ríos Cantú']);
        Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id, 'name' => 'Martín Salas']);
        $marked = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Marta Leal']);
        markHiringManager($this, $marked);

        expect($this->getJson(route('tenant.recruitment.settings.hiring-managers.employees', [$this->a, 'q' => 'mar']))->assertOk()->json())
            ->toBe([['value' => Employee::query()->where('name', 'Martha Ríos Cantú')->value('id'), 'label' => 'Martha Ríos Cantú']]);
    });

    it('only whoever configures recruitment marks people; another company gets a 404', function (): void {
        $this->actingAs(memberOf($this->a, TenantRole::Viewer));
        $this->post(route('tenant.recruitment.settings.hiring-managers.store', $this->a), ['employee_id' => 'x'])->assertForbidden();
        $this->getJson(route('tenant.recruitment.settings.hiring-managers.employees', $this->a))->assertForbidden();
        $this->get(route('tenant.recruitment.settings.show', [$this->a, 'tab' => 'hiring']))->assertOk();

        $this->actingAs($this->owner);
        markHiringManager($this, $this->boss);
        $b = Tenant::factory()->create();
        $this->actingAs(memberOf($b, TenantRole::Owner));
        $this->delete(route('tenant.recruitment.settings.hiring-managers.destroy', [$b, $this->boss->id]))->assertNotFound();
        $this->get(route('tenant.recruitment.settings.show', [$b, 'tab' => 'hiring']))->assertInertia(fn (Assert $page) => $page->has('hiringManagers.data', 0));
        workIn($this->a);
        expect(HiringManager::query()->count())->toBe(1);
    });
});
