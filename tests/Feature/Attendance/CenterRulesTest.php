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
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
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
            'before' => ['out_of_zone' => 'block', 'require_qr_onsite' => true, 'require_qr_breaks' => false],
            'after' => ['out_of_zone' => 'block', 'require_qr_onsite' => true, 'require_qr_breaks' => true],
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
