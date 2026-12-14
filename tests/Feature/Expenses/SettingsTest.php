<?php

declare(strict_types=1);

use App\Modules\Expenses\Actions\SaveApproverOverride;
use App\Modules\Expenses\Actions\SaveCenters;
use App\Modules\Expenses\Actions\SaveSettings;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseApproverOverride;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\CenterAccess;
use App\Modules\Expenses\Support\CenterRequests;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

mutates(SaveCenters::class, CenterRequests::class);
mutates(SaveSettings::class);
mutates(SaveApproverOverride::class);
mutates(CenterAccess::class);

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create(['slug' => 'acme']));
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

/** What the settings form sends, with `$overrides` on top. */
function expenseSettingsForm(array $overrides = []): array
{
    return [
        'approval_levels' => 2,
        'threshold' => '5000.50',
        'escalation_business_days' => 3,
        'proof_business_days' => 10,
        'block_open_advances' => '1',
        ...$overrides,
    ];
}

it('lives under the Gastos of the company and opens on the rules, with the defaults before anything is saved', function (): void {
    expect(route('tenant.expenses.settings.show', $this->tenant, absolute: false))->toBe('/admin/acme/expenses/settings');

    $props = $this->actingAs($this->hr)->get(route('tenant.expenses.settings.show', $this->tenant))->assertOk()
        ->assertInertia(fn ($page) => $page->component('expenses/settings'))->inertiaProps();

    expect($props['tab'])->toBe('rules')
        ->and($props['setting'])->toBe([
            'approvalLevels' => 1, 'threshold' => null, 'escalationBusinessDays' => 3, 'proofBusinessDays' => 10, 'blockOpenAdvances' => false, 'isrCapWarnings' => true, 'undoDays' => null,
        ]);
});

it('gives the defaults of a company that never saved its settings, without writing them', function (): void {
    $setting = ExpenseSetting::forCurrent();

    expect($setting->exists)->toBeFalse()
        ->and($setting->approval_levels)->toBe(1)
        ->and($setting->threshold_cents)->toBeNull()
        ->and($setting->escalation_business_days)->toBe(3)
        ->and($setting->proof_business_days)->toBe(10)
        ->and($setting->block_open_advances)->toBeFalse()
        ->and($setting->undo_days)->toBeNull()
        ->and(ExpenseSetting::query()->count())->toBe(0);
});

it('saves the settings of the company, the threshold in cents without floats', function (): void {
    $this->actingAs($this->hr)->put(route('tenant.expenses.settings.update', $this->tenant), expenseSettingsForm())
        ->assertRedirect()->assertSessionHasNoErrors();

    $setting = ExpenseSetting::forCurrent();

    expect($setting->exists)->toBeTrue()
        ->and($setting->approval_levels)->toBe(2)
        ->and($setting->threshold_cents)->toBe(500050)
        ->and($setting->block_open_advances)->toBeTrue()
        ->and($this->get(route('tenant.expenses.settings.show', $this->tenant))->inertiaProps()['setting'])->toBe([
            'approvalLevels' => 2, 'threshold' => '5000.50', 'escalationBusinessDays' => 3, 'proofBusinessDays' => 10, 'blockOpenAdvances' => true, 'isrCapWarnings' => true, 'undoDays' => null,
        ]);

    $this->put(route('tenant.expenses.settings.update', $this->tenant), expenseSettingsForm(['threshold' => '', 'block_open_advances' => '0']))
        ->assertSessionHasNoErrors();

    expect(ExpenseSetting::query()->count())->toBe(1)
        ->and(ExpenseSetting::forCurrent()->threshold_cents)->toBeNull()
        ->and(ExpenseSetting::forCurrent()->block_open_advances)->toBeFalse();
});

it('tells accounting of the caps of the LISR by default, and stops when the company turns it off (decisión 1 de Victor)', function (): void {
    expect(ExpenseSetting::forCurrent()->isr_cap_warnings)->toBeTrue();

    $this->actingAs($this->hr)->put(route('tenant.expenses.settings.update', $this->tenant), expenseSettingsForm(['isr_cap_warnings' => false]))->assertSessionHasNoErrors();

    expect(ExpenseSetting::forCurrent()->isr_cap_warnings)->toBeFalse()
        ->and($this->get(route('tenant.expenses.settings.show', $this->tenant))->inertiaProps()['setting']['isrCapWarnings'])->toBeFalse();

    $this->put(route('tenant.expenses.settings.update', $this->tenant), expenseSettingsForm(['isr_cap_warnings' => true]))->assertSessionHasNoErrors();

    expect(ExpenseSetting::forCurrent()->isr_cap_warnings)->toBeTrue();
    $this->put(route('tenant.expenses.settings.update', $this->tenant), expenseSettingsForm(['isr_cap_warnings' => 'quizá']))->assertSessionHasErrors('isr_cap_warnings');
});

it('gives accounting no limit to undo a decision until the company sets one, in business days (C-29)', function (): void {
    $this->actingAs($this->hr)->put(route('tenant.expenses.settings.update', $this->tenant), expenseSettingsForm(['undo_days' => '5']))->assertSessionHasNoErrors();

    expect(ExpenseSetting::forCurrent()->undo_days)->toBe(5)
        ->and($this->get(route('tenant.expenses.settings.show', $this->tenant))->inertiaProps()['setting']['undoDays'])->toBe(5);

    // Empty, or not sent at all, is «Sin límite».
    $this->put(route('tenant.expenses.settings.update', $this->tenant), expenseSettingsForm(['undo_days' => '']))->assertSessionHasNoErrors();
    expect(ExpenseSetting::forCurrent()->undo_days)->toBeNull();
    $this->put(route('tenant.expenses.settings.update', $this->tenant), expenseSettingsForm(['undo_days' => 3]))->assertSessionHasNoErrors();
    $this->put(route('tenant.expenses.settings.update', $this->tenant), expenseSettingsForm())->assertSessionHasNoErrors();
    expect(ExpenseSetting::forCurrent()->undo_days)->toBeNull();
});

it('takes between one and 365 business days to undo a decision, or none', function (mixed $days, bool $valid): void {
    $response = $this->actingAs($this->hr)->put(route('tenant.expenses.settings.update', $this->tenant), expenseSettingsForm(['undo_days' => $days]));

    $valid ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('undo_days');
})->with([[0, false], [1, true], [365, true], [366, false], ['dos', false], [null, true]]);

it('keeps the limit to undo within 1 and 365 in the database too', function (int $days): void {
    expect(fn () => ExpenseSetting::factory()->create(['tenant_id' => $this->tenant->id, 'undo_days' => $days]))->toThrow(QueryException::class, 'expense_settings_undo_days_range');
})->with([0, 366]);

it('takes between one and five approval levels', function (int $levels, bool $valid): void {
    $response = $this->actingAs($this->hr)->put(route('tenant.expenses.settings.update', $this->tenant), expenseSettingsForm(['approval_levels' => $levels]));

    $valid ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('approval_levels');
})->with([[0, false], [1, true], [5, true], [6, false]]);

it('takes between one and sixty business days to prove an advance', function (int $days, bool $valid): void {
    $response = $this->actingAs($this->hr)->put(route('tenant.expenses.settings.update', $this->tenant), expenseSettingsForm(['proof_business_days' => $days]));

    $valid ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('proof_business_days');
})->with([[0, false], [1, true], [60, true], [61, false]]);

it('takes between one and thirty business days before the next manager steps in', function (int $days, bool $valid): void {
    $response = $this->actingAs($this->hr)->put(route('tenant.expenses.settings.update', $this->tenant), expenseSettingsForm(['escalation_business_days' => $days]));

    $valid ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('escalation_business_days');
})->with([[0, false], [1, true], [30, true], [31, false]]);

it('takes a threshold in pesos above zero, or none', function (string $threshold, ?int $cents): void {
    $response = $this->actingAs($this->hr)->put(route('tenant.expenses.settings.update', $this->tenant), expenseSettingsForm(['threshold' => $threshold]));

    if ($cents === null && $threshold !== '') {
        $response->assertSessionHasErrors('threshold');
        expect(ExpenseSetting::query()->count())->toBe(0);

        return;
    }

    $response->assertSessionHasNoErrors();
    expect(ExpenseSetting::forCurrent()->threshold_cents)->toBe($cents);
})->with([
    'none' => ['', null],
    'whole pesos' => ['15000', 1500000],
    'one decimal' => ['1.5', 150],
    'one cent' => ['0.01', 1],
    'zero' => ['0', null],
    'words' => ['abc', null],
    'three decimals' => ['1.005', null],
    'thousands comma' => ['1,000', null],
]);

it('says how to write a threshold that is not an amount, as the field writes pesos', function (): void {
    $this->actingAs($this->hr)->put(route('tenant.expenses.settings.update', $this->tenant), expenseSettingsForm(['threshold' => '1.005']))
        ->assertSessionHasErrors(['threshold' => 'El umbral debe ser un monto en pesos mayor que cero, como 5,000 o 5,000.50.']);
});

it('creates the starter categories the first time the settings are saved, and never again', function (): void {
    $this->actingAs($this->hr)->put(route('tenant.expenses.settings.update', $this->tenant), expenseSettingsForm());

    expect(ExpenseCategory::query()->orderBy('name')->pluck('sat_prefixes', 'name')->all())->toBe([
        'Alimentos' => ['9010'],
        'Casetas y gasolina' => ['1510', '951116'],
        'Hospedaje' => ['901115', '901118'],
        'Otros' => [],
        'Transporte' => ['7811'],
    ]);

    ExpenseCategory::query()->where('name', 'Otros')->sole()->update(['archived_at' => now()]);
    $this->put(route('tenant.expenses.settings.update', $this->tenant), expenseSettingsForm());

    expect(ExpenseCategory::query()->count())->toBe(5)
        ->and(ExpenseCategory::query()->whereNull('archived_at')->count())->toBe(4);
});

it('leaves out a starter category whose name RH already added before saving the settings', function (): void {
    ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Hospedaje', 'sat_prefixes' => ['9011', '9012']]);

    $this->actingAs($this->hr)->put(route('tenant.expenses.settings.update', $this->tenant), expenseSettingsForm())->assertSessionHasNoErrors();

    expect(ExpenseCategory::query()->count())->toBe(5)
        ->and(ExpenseCategory::query()->where('name', 'Hospedaje')->sole()->sat_prefixes)->toBe(['9011', '9012']);
});

it('lists the work centers in use, a page at a time, saying where Gastos is on', function (): void {
    $office = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas']);
    WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta']);
    WorkCenter::factory()->create(['name' => 'De otra empresa']);
    ExpenseCenter::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $office->id]);

    $props = $this->actingAs($this->hr)->get(route('tenant.expenses.settings.show', [$this->tenant, 'tab' => 'centers']))->assertOk()->inertiaProps();

    expect($props['tab'])->toBe('centers')
        ->and($props['counts']['centers'])->toBe(1)
        ->and(collect($props['centers']['data'])->pluck('enabled', 'name')->all())->toBe(['Oficinas' => true, 'Planta' => false]);
});

it('turns Gastos on and off for one center, leaving the others as they were', function (): void {
    $office = WorkCenter::factory()->for($this->tenant)->create();
    $plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->actingAs($this->hr);

    $this->put(route('tenant.expenses.centers.update', [$this->tenant, $office->id]), ['enabled' => '1'])->assertSessionHasNoErrors();
    $this->put(route('tenant.expenses.centers.update', [$this->tenant, $plant->id]), ['enabled' => '1'])->assertSessionHasNoErrors();
    $this->put(route('tenant.expenses.centers.update', [$this->tenant, $plant->id]), ['enabled' => '1'])->assertSessionHasNoErrors();

    expect(ExpenseCenter::query()->pluck('work_center_id')->sort()->values()->all())->toBe(collect([$office->id, $plant->id])->sort()->values()->all());

    $this->put(route('tenant.expenses.centers.update', [$this->tenant, $office->id]), ['enabled' => '0'])->assertSessionHasNoErrors();

    expect(ExpenseCenter::query()->pluck('work_center_id')->all())->toBe([$plant->id]);
});

it('answers 404 to turning Gastos off for a center of another company or one that does not exist', function (): void {
    $foreign = WorkCenter::factory()->create();
    ExpenseCenter::factory()->create(['tenant_id' => $foreign->tenant_id, 'work_center_id' => $foreign->id]);
    $this->actingAs($this->hr);

    $this->put(route('tenant.expenses.centers.update', [$this->tenant, $foreign->id]), ['enabled' => '0'])->assertNotFound();
    $this->put(route('tenant.expenses.centers.update', [$this->tenant, '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']), ['enabled' => '0'])->assertNotFound();

    expect(ExpenseCenter::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('turns Gastos off for a center archived since it was turned on', function (): void {
    $old = WorkCenter::factory()->for($this->tenant)->create();
    ExpenseCenter::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $old->id]);
    $old->update(['archived_at' => now()]);

    $this->actingAs($this->hr)->put(route('tenant.expenses.centers.update', [$this->tenant, $old->id]), ['enabled' => '0'])->assertSessionHasNoErrors();

    expect(ExpenseCenter::query()->count())->toBe(0);
});

it('answers 404 to turning Gastos on for a center of another company or an archived one', function (): void {
    $foreign = WorkCenter::factory()->create();
    $archived = WorkCenter::factory()->for($this->tenant)->create(['archived_at' => now()]);
    $this->actingAs($this->hr);

    $this->put(route('tenant.expenses.centers.update', [$this->tenant, $foreign->id]), ['enabled' => '1'])->assertNotFound();
    $this->put(route('tenant.expenses.centers.update', [$this->tenant, $archived->id]), ['enabled' => '1'])->assertNotFound();

    expect(ExpenseCenter::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('refuses to turn Gastos on, from the action, for a center that is not in use in the company', function (): void {
    $foreign = WorkCenter::factory()->create();

    expect(fn () => resolve(SaveCenters::class)->handle([$foreign->id]))->toThrow(ValidationException::class)
        ->and(ExpenseCenter::query()->withoutGlobalScopes()->count())->toBe(0);
});

/** A request of a person of `$center` in `$status`. */
function requestIn(WorkCenter $center, RequestStatus $status): ExpenseRequest
{
    $person = Employee::factory()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id]);

    return ExpenseRequest::factory()->status($status)->create(['tenant_id' => $center->tenant_id, 'employee_id' => $person->id]);
}

it('refuses to turn Gastos off for a center with a request still open, saying how many', function (RequestStatus $status): void {
    $office = WorkCenter::factory()->for($this->tenant)->create();
    ExpenseCenter::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $office->id]);
    requestIn($office, $status);

    $this->actingAs($this->hr)->put(route('tenant.expenses.centers.update', [$this->tenant, $office->id]), ['enabled' => '0'])
        ->assertSessionHasErrors(['enabled' => 'No se puede apagar Gastos en este centro: tiene 1 solicitud abierta. Ciérrala primero.']);

    expect(ExpenseCenter::query()->count())->toBe(1);
})->with(RequestStatus::open());

it('turns Gastos off for a center whose requests are all closed', function (RequestStatus $status): void {
    $office = WorkCenter::factory()->for($this->tenant)->create();
    ExpenseCenter::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $office->id]);
    requestIn($office, $status);

    $this->actingAs($this->hr)->put(route('tenant.expenses.centers.update', [$this->tenant, $office->id]), ['enabled' => '0'])->assertSessionHasNoErrors();

    expect(ExpenseCenter::query()->count())->toBe(0);
})->with([RequestStatus::Settled, RequestStatus::Rejected, RequestStatus::Cancelled]);

it('counts the open requests of the people of the center only, deactivated ones included, and says them in plural', function (): void {
    $office = WorkCenter::factory()->for($this->tenant)->create();
    $plant = WorkCenter::factory()->for($this->tenant)->create();
    ExpenseCenter::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $office->id]);
    requestIn($office, RequestStatus::Released);
    requestIn($office, RequestStatus::InReview);
    requestIn($plant, RequestStatus::Released);
    $gone = requestIn($office, RequestStatus::Approved);
    Employee::query()->whereKey($gone->employee_id)->update(['deactivated_at' => now()]);

    expect(fn () => resolve(SaveCenters::class)->handle([]))
        ->toThrow(ValidationException::class, 'No se puede apagar Gastos en este centro: tiene 3 solicitudes abiertas. Ciérralas primero.');
});

it('refuses to turn Gastos off for a center archived since that still has a request open', function (): void {
    $old = WorkCenter::factory()->for($this->tenant)->create();
    ExpenseCenter::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $old->id]);
    requestIn($old, RequestStatus::Released);
    $old->update(['archived_at' => now()]);

    $this->actingAs($this->hr)->put(route('tenant.expenses.centers.update', [$this->tenant, $old->id]), ['enabled' => '0'])->assertSessionHasErrors('enabled');

    expect(ExpenseCenter::query()->count())->toBe(1);
});

it('answers 404 to turning off a center of another company even with requests open there', function (): void {
    $foreign = WorkCenter::factory()->create();
    ExpenseCenter::factory()->create(['tenant_id' => $foreign->tenant_id, 'work_center_id' => $foreign->id]);
    requestIn($foreign, RequestStatus::Released);

    $this->actingAs($this->hr)->put(route('tenant.expenses.centers.update', [$this->tenant, $foreign->id]), ['enabled' => '0'])->assertNotFound();
});

it('tells each center how many people it has and how many requests are still open there', function (): void {
    $office = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas']);
    WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta']);
    requestIn($office, RequestStatus::Released);
    requestIn($office, RequestStatus::Settled);

    $props = $this->actingAs($this->hr)->get(route('tenant.expenses.settings.show', [$this->tenant, 'tab' => 'centers']))->assertOk()->inertiaProps();

    expect(collect($props['centers']['data'])->map(fn (array $row): array => [$row['name'], $row['people'], $row['open']])->all())
        ->toBe([['Oficinas', 2, 1], ['Planta', 0, 0]]);
});

it('sets who approves the expenses of one person, changes it and takes it away', function (): void {
    $person = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Asesora']);
    $boss = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Beto Coordinador']);
    $other = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->actingAs($this->hr);

    $this->put(route('tenant.expenses.approvers.update', $this->tenant), ['employee_id' => $person->id, 'approver_id' => $boss->id])->assertSessionHasNoErrors();
    $props = $this->get(route('tenant.expenses.settings.show', [$this->tenant, 'tab' => 'approvers']))->assertOk()->inertiaProps();

    expect($props['counts']['approvers'])->toBe(1)
        ->and($props['approvers']['data'])->toBe([[
            'employeeId' => $person->id, 'employee' => 'Ana Asesora', 'approverId' => $boss->id, 'approver' => 'Beto Coordinador',
        ]]);

    $this->put(route('tenant.expenses.approvers.update', $this->tenant), ['employee_id' => $person->id, 'approver_id' => $other->id])->assertSessionHasNoErrors();
    expect(ExpenseApproverOverride::query()->sole()->approver_employee_id)->toBe($other->id);

    $this->post(route('tenant.expenses.approvers.remove', $this->tenant), ['employee_id' => $person->id])->assertSessionHasNoErrors();
    expect(ExpenseApproverOverride::query()->count())->toBe(0);
});

it('asks for the approver when saving an exception, and never takes one away from that form', function (): void {
    $person = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $alone = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $boss = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    ExpenseApproverOverride::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $person->id, 'approver_employee_id' => $boss->id]);
    $this->actingAs($this->hr);

    $this->put(route('tenant.expenses.approvers.update', $this->tenant), ['employee_id' => $person->id, 'approver_id' => ''])->assertSessionHasErrors('approver_id');
    $this->put(route('tenant.expenses.approvers.update', $this->tenant), ['employee_id' => $alone->id])->assertSessionHasErrors('approver_id')
        ->assertSessionMissing('inertia.flash_data');

    expect(ExpenseApproverOverride::query()->sole()->approver_employee_id)->toBe($boss->id);
});

it('takes an exception away only for a person of the company', function (): void {
    $foreign = ExpenseApproverOverride::factory()->create();

    $this->actingAs($this->hr)->post(route('tenant.expenses.approvers.remove', $this->tenant), ['employee_id' => $foreign->employee_id])
        ->assertSessionHasErrors('employee_id');

    expect(ExpenseApproverOverride::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('refuses a person as their own approver', function (): void {
    $person = Employee::factory()->create(['tenant_id' => $this->tenant->id]);

    $this->actingAs($this->hr)->put(route('tenant.expenses.approvers.update', $this->tenant), ['employee_id' => $person->id, 'approver_id' => $person->id])
        ->assertSessionHasErrors('approver_id');

    expect(ExpenseApproverOverride::query()->count())->toBe(0);
});

it('refuses a person or an approver of another company, and a deactivated approver', function (string $who): void {
    $person = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $boss = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $foreign = Employee::factory()->create();
    $gone = Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id]);

    $form = match ($who) {
        'foreign person' => ['employee_id' => $foreign->id, 'approver_id' => $boss->id],
        'foreign approver' => ['employee_id' => $person->id, 'approver_id' => $foreign->id],
        'deactivated approver' => ['employee_id' => $person->id, 'approver_id' => $gone->id],
    };

    $this->actingAs($this->hr)->put(route('tenant.expenses.approvers.update', $this->tenant), $form)
        ->assertSessionHasErrors($who === 'foreign person' ? 'employee_id' : 'approver_id');

    expect(ExpenseApproverOverride::query()->withoutGlobalScopes()->count())->toBe(0);
})->with(['foreign person', 'foreign approver', 'deactivated approver']);

it('searches the active people of the company for the approver fields', function (): void {
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Asesora']);
    Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Baja']);
    Employee::factory()->create(['name' => 'Ana De Otra']);

    $this->actingAs($this->hr)->getJson(route('tenant.expenses.people.options', [$this->tenant, 'q' => 'ana']))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.label', 'Ana Asesora');
});

it('keeps the settings, the centers, the approvers and the people search for whoever manages Gastos', function (TenantRole $role): void {
    $user = memberOf($this->tenant, $role);
    $center = WorkCenter::factory()->for($this->tenant)->create();
    $person = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $boss = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->actingAs($user);

    $this->get(route('tenant.expenses.settings.show', $this->tenant))->assertForbidden();
    $this->getJson(route('tenant.expenses.people.options', $this->tenant))->assertForbidden();
    $this->put(route('tenant.expenses.settings.update', $this->tenant), expenseSettingsForm())->assertForbidden();
    $this->put(route('tenant.expenses.centers.update', [$this->tenant, $center->id]), ['enabled' => '1'])->assertForbidden();
    $this->put(route('tenant.expenses.approvers.update', $this->tenant), ['employee_id' => $person->id, 'approver_id' => $boss->id])->assertForbidden();
    $this->post(route('tenant.expenses.approvers.remove', $this->tenant), ['employee_id' => $person->id])->assertForbidden();

    expect(ExpenseSetting::query()->count())->toBe(0)
        ->and(ExpenseCenter::query()->count())->toBe(0)
        ->and(ExpenseApproverOverride::query()->count())->toBe(0);
})->with(['viewer' => [TenantRole::Viewer], 'accounting' => [TenantRole::Accounting]]);

it('answers 404 to the settings of a company without Gastos', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));

    $this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.settings.show', $this->tenant))->assertNotFound();
});

it('lets a person use Gastos only when their center has it on and the company has the module', function (): void {
    $office = WorkCenter::factory()->for($this->tenant)->create();
    $person = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $office->id]);
    $access = resolve(CenterAccess::class);

    expect($access->enabledFor($person->id))->toBeFalse();

    ExpenseCenter::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $office->id]);
    expect($access->enabledFor($person->id))->toBeTrue()
        ->and($access->enabledFor(Employee::factory()->create()->id))->toBeFalse();

    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));
    expect($access->enabledFor($person->id))->toBeFalse();
});
