<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Attendance\Actions\AllowCenterRules;
use App\Modules\Attendance\Actions\SaveCenterRules;
use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Enums\OutOfZoneRule;
use App\Modules\Attendance\Http\Controllers\CenterRulesController;
use App\Modules\Attendance\Http\Requests\AllowCenterRulesRequest;
use App\Modules\Attendance\Http\Requests\CenterRulesRequest;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Support\CenterPolicy;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

mutates(AllowCenterRules::class, SaveCenterRules::class, CenterRulesController::class, AllowCenterRulesRequest::class, CenterRulesRequest::class);

/*
 * Rules by center (criterio 4.1, v0.13): the owner lets the centers change three rules, and whoever manages attendance sets
 * a center's own. Loosening asks for a reason; the audit trail keeps the before and after; a center without zones keeps the QR.
 */
beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    AttendanceZone::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $this->owner = memberOf($this->tenant, TenantRole::Owner);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

function allowCenters(bool $allowed): Illuminate\Testing\TestResponse
{
    return test()->put(route('tenant.attendance.policy.centers', 'acme'), ['allowed' => $allowed]);
}

/** @param  array<string, mixed>  $rules */
function saveRules(WorkCenter $center, array $rules): Illuminate\Testing\TestResponse
{
    return test()->put(route('tenant.attendance.centers.rules', ['acme', $center->id]), ['out_of_zone' => null, 'require_qr_onsite' => null, 'require_qr_breaks' => null, ...$rules]);
}

function rulesAllowed(): void
{
    AttendancePolicy::query()->updateOrCreate(['tenant_id' => test()->tenant->id], ['centers_may_override' => true]);
}

describe('the permission «Los centros pueden cambiarla»', function (): void {
    it('is the owner\'s to turn on and off, starting from the defaults when no policy was saved', function (): void {
        $this->actingAs($this->owner);

        allowCenters(true)->assertRedirect()->assertSessionHasNoErrors();
        expect(AttendancePolicy::query()->sole())->centers_may_override->toBeTrue()->require_qr_onsite->toBeTrue()->out_of_zone->toBe(OutOfZoneRule::Block);

        allowCenters(false)->assertRedirect();
        expect(AttendancePolicy::query()->sole()->centers_may_override)->toBeFalse();
    });

    it('tells which rules the centers may now keep of their own, and that theirs stay unapplied when turned off', function (): void {
        $this->actingAs($this->owner);

        allowCenters(true)->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Tus centros ya pueden tener reglas propias: zona, QR, tolerancia y horas extra.']);
        allowCenters(false)->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Todos tus centros marcan con la política de la empresa. Sus reglas propias se guardan sin aplicar.']);
    });

    it('keeps what the centers had of their own when turned off', function (): void {
        rulesAllowed();
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Company, 'require_qr_onsite' => false]);
        $this->actingAs($this->owner);

        allowCenters(false);

        expect(AttendanceCenterMode::query()->sole()->require_qr_onsite)->toBeFalse();
    });

    it('goes to the audit trail with its before and after, and to the log with ids only', function (): void {
        Log::spy();
        $this->actingAs($this->owner);

        allowCenters(true);

        $entry = AuditEntry::query()->where('event', 'attendance.center_rules_allowed')->sole();
        expect($entry->metadata)->toEqual(['before' => ['centers_may_override' => false], 'after' => ['centers_may_override' => true]]);
        Log::shouldHaveReceived('info')->once()->with('attendance.center_rules_allowed', ['allowed' => true]);
    });

    it('cannot be moved by RH nor a viewer, refused before validating', function (TenantRole $role): void {
        $this->actingAs(memberOf($this->tenant, $role));

        $this->put(route('tenant.attendance.policy.centers', 'acme'), [])->assertForbidden()->assertSessionHasNoErrors();
        expect(AttendancePolicy::query()->count())->toBe(0);
    })->with([TenantRole::Hr, TenantRole::Viewer]);

    it('refuses what is not a yes or a no', function (mixed $value): void {
        $this->actingAs($this->owner);

        $this->put(route('tenant.attendance.policy.centers', 'acme'), ['allowed' => $value])->assertSessionHasErrors('allowed');
    })->with([null, 'maybe', 2]);
});

describe('the rules of a center', function (): void {
    it('cannot be changed while the company does not let its centers, refused before validating', function (): void {
        $this->actingAs($this->owner);

        $this->put(route('tenant.attendance.centers.rules', ['acme', $this->plant->id]), [])->assertForbidden()->assertSessionHasNoErrors();
        expect(AttendanceCenterMode::query()->count())->toBe(0);
    });

    it('cannot be changed by a viewer', function (): void {
        rulesAllowed();
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->put(route('tenant.attendance.centers.rules', ['acme', $this->plant->id]), [])->assertForbidden();
    });

    it('lets RH tighten a rule with no reason, on the company\'s mode, and keeps it through a change of mode', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true, 'out_of_zone' => OutOfZoneRule::AllowAndFlag]);
        $this->actingAs($this->hr);

        saveRules($this->plant, ['out_of_zone' => 'block', 'require_qr_breaks' => true])->assertRedirect()->assertSessionHasNoErrors();
        expect(AttendanceCenterMode::query()->sole())->mode->toBe(CenterMode::Company)->out_of_zone->toBe(OutOfZoneRule::Block)
            ->require_qr_onsite->toBeNull()->require_qr_breaks->toBeTrue();

        $this->put(route('tenant.attendance.centers.mode', ['acme', $this->plant->id]), ['mode' => 'field']);
        expect(AttendanceCenterMode::query()->sole())->mode->toBe(CenterMode::Field)->out_of_zone->toBe(OutOfZoneRule::Block);
    });

    it('writes the before and after in effect to the audit trail, and only ids to the log', function (): void {
        Log::spy();
        rulesAllowed();
        $this->actingAs($this->hr);

        saveRules($this->plant, ['require_qr_breaks' => true]);

        $entry = AuditEntry::query()->where('event', 'attendance.center_rules_saved')->sole();
        expect($entry->metadata)->toEqual([
            'work_center_id' => $this->plant->id,
            'before' => ['out_of_zone' => 'block', 'require_qr_onsite' => true, 'require_qr_breaks' => false, 'late_tolerance_minutes' => 10, 'overtime_requires_authorization' => false, 'internal_overtime_cap_hours' => null],
            'after' => ['out_of_zone' => 'block', 'require_qr_onsite' => true, 'require_qr_breaks' => true, 'late_tolerance_minutes' => 10, 'overtime_requires_authorization' => false, 'internal_overtime_cap_hours' => null],
            'loosened' => false,
        ]);
        Log::shouldHaveReceived('info')->once()->with('attendance.center_rules_saved', ['work_center_id' => $this->plant->id, 'loosened' => false]);
    });

    it('asks a reason to loosen a rule, and keeps it in the audit trail and never in the log', function (array $rules): void {
        Log::spy();
        rulesAllowed();
        $this->actingAs($this->hr);

        saveRules($this->plant, $rules)->assertSessionHasErrors(['reason' => 'Escribe por qué este centro afloja la regla: queda en la bitácora.']);
        expect(AttendanceCenterMode::query()->count())->toBe(0);

        saveRules($this->plant, [...$rules, 'reason' => 'La planta no tiene señal en el andén.'])->assertSessionHasNoErrors();

        $entry = AuditEntry::query()->where('event', 'attendance.center_rules_saved')->sole();
        expect($entry->metadata['loosened'])->toBeTrue()->and($entry->metadata['reason'])->toBe('La planta no tiene señal en el andén.');
        Log::shouldNotHaveReceived('info', [Mockery::any(), Mockery::on(fn (array $context): bool => str_contains((string) json_encode($context), 'andén'))]);
    })->with([
        'out of zone allowed' => [['out_of_zone' => 'allow_and_flag']],
        'no QR on the start and end' => [['require_qr_onsite' => false]],
    ]);

    it('counts going back to the company\'s rule as loosening when the company\'s is looser', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true, 'out_of_zone' => OutOfZoneRule::AllowAndFlag]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Company, 'out_of_zone' => OutOfZoneRule::Block]);
        $this->actingAs($this->hr);

        saveRules($this->plant, [])->assertSessionHasErrors('reason');
        saveRules($this->plant, ['reason' => 'Igual que las demás plantas.'])->assertSessionHasNoErrors();

        expect(AttendanceCenterMode::query()->sole()->out_of_zone)->toBeNull();
    });

    it('drops a reason given to tighten', function (): void {
        rulesAllowed();
        $this->actingAs($this->hr);

        saveRules($this->plant, ['require_qr_breaks' => true, 'reason' => 'Por si acaso.'])->assertSessionHasNoErrors();

        expect(AuditEntry::query()->where('event', 'attendance.center_rules_saved')->sole()->metadata)->not->toHaveKey('reason');
    });

    it('never stops asking for the QR in a center without zones, though it may inherit the company\'s (criterio 4.2.1)', function (string $rule): void {
        rulesAllowed();
        AttendanceZone::query()->delete();
        $this->actingAs($this->hr);

        saveRules($this->plant, [$rule => false, 'reason' => 'Sin señal.'])
            ->assertSessionHasErrors([$rule => 'Sin zonas, el QR es lo único que prueba dónde está la persona: este centro no puede dejar de pedirlo.']);
        expect(AttendanceCenterMode::query()->count())->toBe(0);

        saveRules($this->plant, [$rule => true])->assertSessionHasNoErrors();
    })->with(['require_qr_onsite', 'require_qr_breaks']);

    it('applies to no center in the field', function (): void {
        rulesAllowed();
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Field]);
        $this->actingAs($this->hr);

        saveRules($this->plant, ['require_qr_breaks' => true])->assertSessionHasErrors(['rules' => 'Este centro marca en campo: ahí no aplican las reglas de zona ni de QR.']);
        expect(AttendanceCenterMode::query()->sole()->require_qr_breaks)->toBeNull();
    });

    it('refuses a rule it does not know and a reason too long', function (array $rules, string $field): void {
        rulesAllowed();
        $this->actingAs($this->hr);

        saveRules($this->plant, $rules)->assertSessionHasErrors($field);
    })->with([
        [['out_of_zone' => 'maybe'], 'out_of_zone'],
        [['require_qr_onsite' => 'yes'], 'require_qr_onsite'],
        [['require_qr_onsite' => false, 'reason' => str_repeat('a', 501)], 'reason'],
    ]);

    it('takes a reason of 500 characters', function (): void {
        rulesAllowed();
        $this->actingAs($this->hr);

        saveRules($this->plant, ['require_qr_onsite' => false, 'reason' => str_repeat('a', 500)])->assertSessionHasNoErrors();
    });

    it('answers 404 for a center archived or of another company, and leaves theirs as it was', function (): void {
        $archived = WorkCenter::factory()->for($this->tenant)->archived()->create();
        $globex = Tenant::factory()->create();
        $theirs = WorkCenter::factory()->for($globex)->create();
        rulesAllowed();
        $this->actingAs($this->hr);

        saveRules($archived, ['require_qr_breaks' => true])->assertNotFound();
        saveRules($theirs, ['require_qr_breaks' => true])->assertNotFound();

        expect(AttendanceCenterMode::query()->withoutGlobalScopes()->count())->toBe(0);
    });
});

/*
 * Tolerance of lateness, authorization of overtime and the internal weekly cap of a center (criterio 4.1, v0.16): the same
 * permission and mechanics as zone and QR. A key the screen does not send keeps what the center had; null inherits.
 */
describe('the tolerance, the authorization and the cap of a center', function (): void {
    beforeEach(function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00', 'UTC'));
    });

    /**
     * @param  array<string, mixed>  $company
     * @param  array<string, mixed>|null  $center
     */
    function overtimeStart(array $company, ?array $center = null): void
    {
        AttendancePolicy::factory()->create(['tenant_id' => test()->tenant->id, 'centers_may_override' => true, ...$company]);

        if ($center !== null) {
            AttendanceCenterMode::factory()->create(['tenant_id' => test()->tenant->id, 'work_center_id' => test()->plant->id, 'mode' => CenterMode::Company, ...$center]);
        }
    }

    it('saves them on the center, and the center applies them', function (): void {
        overtimeStart(['late_tolerance_minutes' => 10, 'overtime_requires_authorization' => false, 'internal_overtime_cap_hours' => 6]);
        $this->actingAs($this->hr);

        saveRules($this->plant, ['late_tolerance_minutes' => 5, 'overtime_requires_authorization' => true, 'internal_overtime_cap_hours' => 4])
            ->assertRedirect()->assertSessionHasNoErrors();

        expect(AttendanceCenterMode::query()->sole())->late_tolerance_minutes->toBe(5)->overtime_requires_authorization->toBeTrue()->internal_overtime_cap_hours->toBe(4)
            ->and(CenterPolicy::for($this->plant->id))->late_tolerance_minutes->toBe(5)->overtime_requires_authorization->toBeTrue()->internal_overtime_cap_hours->toBe(4);
    });

    it('keeps what the center had when the request does not send them, and asks no reason', function (): void {
        overtimeStart(['late_tolerance_minutes' => 10, 'internal_overtime_cap_hours' => 6], ['late_tolerance_minutes' => 20, 'overtime_requires_authorization' => false, 'internal_overtime_cap_hours' => 0]);
        $this->actingAs($this->hr);

        saveRules($this->plant, ['require_qr_breaks' => true])->assertSessionHasNoErrors();

        expect(AttendanceCenterMode::query()->sole())->late_tolerance_minutes->toBe(20)->overtime_requires_authorization->toBeFalse()->internal_overtime_cap_hours->toBe(0)
            ->require_qr_breaks->toBeTrue();
    });

    it('inherits the company\'s when sent empty, with no reason when the company\'s is stricter', function (): void {
        overtimeStart(['late_tolerance_minutes' => 10, 'overtime_requires_authorization' => true, 'internal_overtime_cap_hours' => 6], ['late_tolerance_minutes' => 20, 'overtime_requires_authorization' => false, 'internal_overtime_cap_hours' => 8]);
        $this->actingAs($this->hr);

        saveRules($this->plant, ['late_tolerance_minutes' => null, 'overtime_requires_authorization' => null, 'internal_overtime_cap_hours' => null])->assertSessionHasNoErrors();

        expect(AttendanceCenterMode::query()->sole())->late_tolerance_minutes->toBeNull()->overtime_requires_authorization->toBeNull()->internal_overtime_cap_hours->toBeNull();
    });

    it('asks a reason to loosen one, and keeps it in the audit trail', function (array $company, ?array $center, array $rules): void {
        overtimeStart($company, $center);
        $this->actingAs($this->hr);
        $before = AttendanceCenterMode::query()->first()?->only(['late_tolerance_minutes', 'overtime_requires_authorization', 'internal_overtime_cap_hours']);

        saveRules($this->plant, $rules)->assertSessionHasErrors(['reason' => 'Escribe por qué este centro afloja la regla: queda en la bitácora.']);
        expect(AttendanceCenterMode::query()->first()?->only(['late_tolerance_minutes', 'overtime_requires_authorization', 'internal_overtime_cap_hours']))->toBe($before);

        saveRules($this->plant, [...$rules, 'reason' => 'Acuerdo con el sindicato.'])->assertSessionHasNoErrors();

        $entry = AuditEntry::query()->where('event', 'attendance.center_rules_saved')->sole();
        expect($entry->metadata['loosened'])->toBeTrue()->and($entry->metadata['reason'])->toBe('Acuerdo con el sindicato.')
            ->and($entry->metadata['before'])->not->toBe($entry->metadata['after']);
    })->with([
        'tolerance 10 to 20' => [['late_tolerance_minutes' => 10], null, ['late_tolerance_minutes' => 20]],
        'authorization asked to not asked' => [['overtime_requires_authorization' => true], null, ['overtime_requires_authorization' => false]],
        'cap 6 to 8' => [['internal_overtime_cap_hours' => 6], null, ['internal_overtime_cap_hours' => 8]],
        'cap 6 to none' => [['internal_overtime_cap_hours' => 6], null, ['internal_overtime_cap_hours' => 0]],
        'back to the company\'s looser tolerance' => [['late_tolerance_minutes' => 10], ['late_tolerance_minutes' => 5], ['late_tolerance_minutes' => null]],
        'back to the company\'s authorization not asked' => [['overtime_requires_authorization' => false], ['overtime_requires_authorization' => true], ['overtime_requires_authorization' => null]],
        'back to the company\'s no cap' => [['internal_overtime_cap_hours' => null], ['internal_overtime_cap_hours' => 6], ['internal_overtime_cap_hours' => null]],
    ]);

    it('asks no reason to tighten one', function (array $company, array $rules): void {
        overtimeStart($company);
        $this->actingAs($this->hr);

        saveRules($this->plant, $rules)->assertSessionHasNoErrors();

        expect(AuditEntry::query()->where('event', 'attendance.center_rules_saved')->sole()->metadata['loosened'])->toBeFalse();
    })->with([
        'tolerance 20 to 10' => [['late_tolerance_minutes' => 20], ['late_tolerance_minutes' => 10]],
        'the same tolerance' => [['late_tolerance_minutes' => 10], ['late_tolerance_minutes' => 10]],
        'start asking authorization' => [['overtime_requires_authorization' => false], ['overtime_requires_authorization' => true]],
        'cap 8 to 6' => [['internal_overtime_cap_hours' => 8], ['internal_overtime_cap_hours' => 6]],
        'the same cap' => [['internal_overtime_cap_hours' => 6], ['internal_overtime_cap_hours' => 6]],
        'no cap to 6' => [['internal_overtime_cap_hours' => null], ['internal_overtime_cap_hours' => 6]],
        'no cap to none' => [['internal_overtime_cap_hours' => null], ['internal_overtime_cap_hours' => 0]],
    ]);

    it('takes the exact limits: tolerance 0 and 120, cap 0 and the legal one of the year in course', function (array $rules): void {
        overtimeStart([]);
        $this->actingAs($this->hr);

        saveRules($this->plant, [...$rules, 'reason' => 'Acuerdo con el sindicato.'])->assertSessionHasNoErrors();
    })->with([
        'no tolerance' => [['late_tolerance_minutes' => '0']],
        '120 minutes' => [['late_tolerance_minutes' => '120']],
        'no cap' => [['internal_overtime_cap_hours' => '0']],
        'the legal 9 of 2026' => [['internal_overtime_cap_hours' => '9']],
    ]);

    it('refuses a tolerance or a cap out of range, and an authorization that is not a yes or a no', function (array $rules, string $field, string $message): void {
        overtimeStart([]);
        $this->actingAs($this->hr);

        saveRules($this->plant, [...$rules, 'reason' => 'Acuerdo con el sindicato.'])->assertSessionHasErrors([$field => $message]);
        expect(AttendanceCenterMode::query()->count())->toBe(0);
    })->with([
        'tolerance of 121' => [['late_tolerance_minutes' => '121'], 'late_tolerance_minutes', 'El campo tolerancia de retardo debe estar entre 0 y 120.'],
        'tolerance under 0' => [['late_tolerance_minutes' => '-1'], 'late_tolerance_minutes', 'El campo tolerancia de retardo debe estar entre 0 y 120.'],
        'cap over the legal 9 of 2026' => [['internal_overtime_cap_hours' => '10'], 'internal_overtime_cap_hours', 'El campo tope interno de horas extra debe estar entre 0 y 9.'],
        'cap under 0' => [['internal_overtime_cap_hours' => '-1'], 'internal_overtime_cap_hours', 'El campo tope interno de horas extra debe estar entre 0 y 9.'],
        'authorization maybe' => [['overtime_requires_authorization' => 'maybe'], 'overtime_requires_authorization', 'El campo autorización de horas extra debe ser verdadero o falso.'],
    ]);
    it('saves them on a center in the field, where they apply, and keeps the zone and QR it had', function (): void {
        overtimeStart(['late_tolerance_minutes' => 10]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Field, 'out_of_zone' => OutOfZoneRule::Block, 'require_qr_onsite' => false]);
        $this->actingAs($this->hr);

        saveRules($this->plant, ['late_tolerance_minutes' => 5, 'overtime_requires_authorization' => true, 'internal_overtime_cap_hours' => 4])->assertSessionHasNoErrors();

        expect(AttendanceCenterMode::query()->sole())->mode->toBe(CenterMode::Field)
            ->late_tolerance_minutes->toBe(5)->overtime_requires_authorization->toBeTrue()->internal_overtime_cap_hours->toBe(4)
            ->out_of_zone->toBe(OutOfZoneRule::Block)->require_qr_onsite->toBeFalse()->require_qr_breaks->toBeNull()
            ->and(CenterPolicy::for($this->plant->id)->late_tolerance_minutes)->toBe(5);
    });

    it('still refuses a rule of zone or QR on a center in the field', function (array $rules): void {
        overtimeStart([]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Field]);
        $this->actingAs($this->hr);

        saveRules($this->plant, [...$rules, 'late_tolerance_minutes' => 5])->assertSessionHasErrors(['rules' => 'Este centro marca en campo: ahí no aplican las reglas de zona ni de QR.']);
        expect(AttendanceCenterMode::query()->sole()->late_tolerance_minutes)->toBeNull();
    })->with([
        'out of zone' => [['out_of_zone' => 'block']],
        'QR on the start and end' => [['require_qr_onsite' => false]],
        'QR on the breaks' => [['require_qr_breaks' => true]],
    ]);

    it('keeps the QR of a center through the field and back', function (): void {
        overtimeStart([]);
        $this->actingAs($this->hr);

        saveRules($this->plant, ['require_qr_breaks' => true])->assertSessionHasNoErrors();
        $this->put(route('tenant.attendance.centers.mode', ['acme', $this->plant->id]), ['mode' => 'field'])->assertSessionHasNoErrors();
        saveRules($this->plant, ['late_tolerance_minutes' => 5])->assertSessionHasNoErrors();
        $this->put(route('tenant.attendance.centers.mode', ['acme', $this->plant->id]), ['mode' => 'company'])->assertSessionHasNoErrors();

        expect(AttendanceCenterMode::query()->sole())->mode->toBe(CenterMode::Company)->require_qr_breaks->toBeTrue()->late_tolerance_minutes->toBe(5)
            ->and(CenterPolicy::for($this->plant->id)->require_qr_breaks)->toBeTrue();
    });
});
