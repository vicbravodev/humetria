<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Enums\OutOfZoneRule;
use App\Modules\Attendance\Http\Controllers\PolicyController;
use App\Modules\Attendance\Http\Requests\PolicyRequest;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;

mutates(PolicyController::class, PolicyRequest::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

/** The policy as the form sends it. */
function policyInput(array $overrides = []): array
{
    return ['out_of_zone' => 'allow_and_flag', 'max_accuracy_m' => '80', 'require_qr_onsite' => '1', 'require_qr_breaks' => '0', 'trusted_may_use_browser' => '0', 'retention_months' => '24', 'late_tolerance_minutes' => '15', ...$overrides];
}

function savePolicy(array $input): Illuminate\Testing\TestResponse
{
    return test()->from(route('tenant.attendance.policy.show', 'acme'))->put(route('tenant.attendance.policy.update', 'acme'), $input);
}

describe('the page', function (): void {
    it('shows the defaults while RH has not saved a policy: block out of zone, 100 m, QR on site, trusted browser, 12 months', function (): void {
        $this->actingAs($this->hr);

        $this->get(route('tenant.attendance.policy.show', 'acme'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('attendance/policy')
            ->where('policy', ['outOfZone' => 'block', 'maxAccuracyM' => 100, 'requireQrOnsite' => true, 'requireQrBreaks' => false, 'trustedMayUseBrowser' => true, 'retentionMonths' => 12, 'lateToleranceMinutes' => 10, 'overtimeRequiresAuthorization' => false, 'internalOvertimeCapHours' => null])
            ->where('saved', false)
            ->where('canManage', true));
        expect(AttendancePolicy::query()->count())->toBe(0);
    });

    it('shows the policy saved, read-only for a viewer', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'out_of_zone' => OutOfZoneRule::AllowAndFlag, 'max_accuracy_m' => 50, 'require_qr_onsite' => false, 'require_qr_breaks' => true, 'trusted_may_use_browser' => false, 'retention_months' => 36, 'late_tolerance_minutes' => 25, 'overtime_requires_authorization' => true, 'internal_overtime_cap_hours' => 6]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(route('tenant.attendance.policy.show', 'acme'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('policy', ['outOfZone' => 'allow_and_flag', 'maxAccuracyM' => 50, 'requireQrOnsite' => false, 'requireQrBreaks' => true, 'trustedMayUseBrowser' => false, 'retentionMonths' => 36, 'lateToleranceMinutes' => 25, 'overtimeRequiresAuthorization' => true, 'internalOvertimeCapHours' => 6])
            ->where('saved', true)
            ->where('canManage', false));
    });

    it('gives the legal weekly overtime cap of the year in course where the company is, the most an internal cap may be (criterio 2.3)', function (): void {
        $this->actingAs($this->hr);

        $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00', 'UTC'));
        $this->get(route('tenant.attendance.policy.show', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page->where('legalOvertimeCapHours', 9));

        // Already the 1st of January of 2028 in Mexico City, still 2027 in UTC.
        $this->travelTo(CarbonImmutable::parse('2028-01-01 07:00:00', 'UTC'));
        $this->get(route('tenant.attendance.policy.show', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page->where('legalOvertimeCapHours', 10));
    });

    it('says whether the centers may change their rules, who may move it (the owner) and how many centers in use keep some (criterio 4.1, v0.13)', function (): void {
        $plant = WorkCenter::factory()->for($this->tenant)->create();
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $plant->id, 'mode' => CenterMode::Company, 'require_qr_onsite' => false]);
        // Neither one with nothing of its own, one in the field, nor an archived one.
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'mode' => CenterMode::Company]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'mode' => CenterMode::Field, 'require_qr_onsite' => false]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => WorkCenter::factory()->for($this->tenant)->archived()->create()->id, 'mode' => CenterMode::Company, 'out_of_zone' => OutOfZoneRule::AllowAndFlag]);

        $this->actingAs($this->hr);
        $this->get(route('tenant.attendance.policy.show', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('centerRules', ['allowed' => false, 'canChange' => false, 'centers' => 1]));

        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Owner));
        $this->get(route('tenant.attendance.policy.show', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('centerRules', ['allowed' => true, 'canChange' => true, 'centers' => 1]));
    });

    it('counts the centers in use that mark in the field, not an archived one nor one of another company', function (): void {
        $this->actingAs($this->hr);
        $this->get(route('tenant.attendance.policy.show', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page->where('fieldCenters', 0));

        AttendanceCenterMode::factory()->count(2)->create(['tenant_id' => $this->tenant->id]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'mode' => CenterMode::Company]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => WorkCenter::factory()->for($this->tenant)->archived()->create()->id]);
        AttendanceCenterMode::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
        workIn($this->tenant);

        $this->get(route('tenant.attendance.policy.show', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page->where('fieldCenters', 2));
    });

    it('does not show another company\'s policy', function (): void {
        $globex = Tenant::factory()->create();
        AttendancePolicy::factory()->create(['tenant_id' => $globex->id, 'retention_months' => 60]);
        workIn($this->tenant);
        $this->actingAs($this->hr);

        $this->get(route('tenant.attendance.policy.show', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page->where('policy.retentionMonths', 12)->where('saved', false));
    });

    it('keeps the committee out and answers 404 to a union', function (): void {
        $this->actingAs(memberOf($this->tenant, TenantRole::Committee));
        $this->get(route('tenant.attendance.policy.show', 'acme'))->assertForbidden();

        $union = Tenant::factory()->union()->create();
        $this->actingAs(memberOf($union, TenantRole::Owner));
        $this->get(route('tenant.attendance.policy.show', $union->slug))->assertNotFound();
        $this->put(route('tenant.attendance.policy.update', $union->slug), policyInput())->assertNotFound();
    });
});

describe('saving it', function (): void {
    it('saves the one policy of the company, to the audit trail, and tells RH', function (): void {
        $this->actingAs($this->hr);

        savePolicy(policyInput())->assertRedirect(route('tenant.attendance.policy.show', 'acme'))
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Política guardada. Aplica desde la siguiente marca.']);
        savePolicy(policyInput(['retention_months' => '18', 'require_qr_onsite' => '0', 'require_qr_breaks' => '1']))->assertSessionHasNoErrors();

        expect(AttendancePolicy::query()->sole())
            ->out_of_zone->toBe(OutOfZoneRule::AllowAndFlag)
            ->max_accuracy_m->toBe(80)
            ->require_qr_onsite->toBeFalse()
            ->require_qr_breaks->toBeTrue()
            ->trusted_may_use_browser->toBeFalse()
            ->retention_months->toBe(18)
            ->late_tolerance_minutes->toBe(15)
            ->and(AuditEntry::query()->where('event', 'attendance.policy_saved')->count())->toBe(2);
    });

    it('saves whether overtime needs authorization and the internal cap, to the audit trail too (criterios 2.3 and 2.10)', function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00', 'UTC'));
        $this->actingAs($this->hr);

        savePolicy(policyInput(['overtime_requires_authorization' => '1', 'internal_overtime_cap_hours' => '6']))->assertSessionHasNoErrors();

        expect(AttendancePolicy::query()->sole())
            ->overtime_requires_authorization->toBeTrue()
            ->internal_overtime_cap_hours->toBe(6)
            ->and(AuditEntry::query()->where('event', 'attendance.policy_saved')->sole()->metadata)
            ->toMatchArray(['overtime_requires_authorization' => true, 'internal_overtime_cap_hours' => 6]);

        savePolicy(policyInput())->assertSessionHasNoErrors();

        expect(AttendancePolicy::query()->sole())
            ->overtime_requires_authorization->toBeFalse()
            ->internal_overtime_cap_hours->toBeNull();
    });

    it('takes an internal cap up to the legal one of the year in course, or none', function (array $input): void {
        $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00', 'UTC'));
        $this->actingAs($this->hr);

        savePolicy(policyInput($input))->assertSessionHasNoErrors();
    })->with([
        '1 hour' => [['internal_overtime_cap_hours' => '1']],
        'the legal 9 of 2026' => [['internal_overtime_cap_hours' => '9']],
        'none' => [['internal_overtime_cap_hours' => '']],
    ]);

    it('takes a switch left off as no', function (): void {
        $this->actingAs($this->hr);

        savePolicy(array_diff_key(policyInput(), ['require_qr_onsite' => true, 'require_qr_breaks' => true, 'trusted_may_use_browser' => true]))->assertSessionHasNoErrors();

        expect(AttendancePolicy::query()->sole())->require_qr_onsite->toBeFalse()->require_qr_breaks->toBeFalse()->trusted_may_use_browser->toBeFalse();
    });

    it('takes the exact limits of the accuracy and of the retention', function (array $input): void {
        $this->actingAs($this->hr);

        savePolicy(policyInput($input))->assertSessionHasNoErrors();
    })->with([
        '10 m' => [['max_accuracy_m' => '10']],
        '500 m' => [['max_accuracy_m' => '500']],
        '12 months' => [['retention_months' => '12']],
        '120 months' => [['retention_months' => '120']],
        'no tolerance' => [['late_tolerance_minutes' => '0']],
        '120 minutes of tolerance' => [['late_tolerance_minutes' => '120']],
    ]);

    it('is checked in Spanish', function (array $input, string $field, string $message): void {
        $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00', 'UTC'));
        $this->actingAs($this->hr);

        savePolicy(policyInput($input))->assertSessionHasErrors([$field => $message]);
        expect(AttendancePolicy::query()->count())->toBe(0);
    })->with([
        'accuracy under 10 m' => [['max_accuracy_m' => '9'], 'max_accuracy_m', 'El campo precisión máxima debe estar entre 10 y 500.'],
        'accuracy over 500 m' => [['max_accuracy_m' => '501'], 'max_accuracy_m', 'El campo precisión máxima debe estar entre 10 y 500.'],
        'retention of 11 months' => [['retention_months' => '11'], 'retention_months', 'El campo meses de conservación debe estar entre 12 y 120.'],
        'retention not a number' => [['retention_months' => 'doce'], 'retention_months', 'El campo meses de conservación debe ser un número entero.'],
        'a tolerance over 120' => [['late_tolerance_minutes' => '121'], 'late_tolerance_minutes', 'El campo tolerancia de retardo debe estar entre 0 y 120.'],
        'a negative tolerance' => [['late_tolerance_minutes' => '-1'], 'late_tolerance_minutes', 'El campo tolerancia de retardo debe estar entre 0 y 120.'],
        'no tolerance given' => [['late_tolerance_minutes' => ''], 'late_tolerance_minutes', 'El campo tolerancia de retardo es obligatorio.'],
        'an unknown rule' => [['out_of_zone' => 'ignore'], 'out_of_zone', 'Elige «Bloquear» o «Permitir y señalar».'],
        'no rule' => [['out_of_zone' => ''], 'out_of_zone', 'El campo fuera de zona es obligatorio.'],
        'a switch that is not yes or no' => [['require_qr_onsite' => 'tal vez'], 'require_qr_onsite', 'El campo QR en el centro debe ser verdadero o falso.'],
        'the breaks switch that is not yes or no' => [['require_qr_breaks' => 'tal vez'], 'require_qr_breaks', 'El campo QR en las comidas debe ser verdadero o falso.'],
        'the authorization switch that is not yes or no' => [['overtime_requires_authorization' => 'tal vez'], 'overtime_requires_authorization', 'El campo autorización de horas extra debe ser verdadero o falso.'],
        'an internal cap of 0 hours' => [['internal_overtime_cap_hours' => '0'], 'internal_overtime_cap_hours', 'El campo tope interno de horas extra debe estar entre 1 y 9.'],
        'an internal cap over the legal 9 of 2026' => [['internal_overtime_cap_hours' => '10'], 'internal_overtime_cap_hours', 'El campo tope interno de horas extra debe estar entre 1 y 9.'],
        'an internal cap that is not whole hours' => [['internal_overtime_cap_hours' => '1.5'], 'internal_overtime_cap_hours', 'El campo tope interno de horas extra debe ser un número entero.'],
    ]);

    it('cannot be done by a viewer', function (): void {
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        savePolicy(policyInput())->assertForbidden();
        expect(AttendancePolicy::query()->count())->toBe(0);
    });
});
