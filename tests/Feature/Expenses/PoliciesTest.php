<?php

declare(strict_types=1);

use App\Modules\Expenses\Actions\DeletePolicy;
use App\Modules\Expenses\Actions\SavePolicy;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpensePolicyCap;
use App\Modules\Organization\Models\JobGrade;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

mutates(DeletePolicy::class);
mutates(SavePolicy::class);

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create(['slug' => 'acme']));
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->lodging = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Hospedaje']);
    $this->meals = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Alimentos']);
    $this->g3 = JobGrade::factory()->create(['tenant_id' => $this->tenant->id, 'category' => 'Gerencia', 'level' => 'G3']);
});

/** What the policy sheet sends, with `$overrides` on top. */
function expensePolicyForm(array $overrides = []): array
{
    return [
        'name' => 'General',
        'scope' => 'default',
        'no_invoice_cap' => '300',
        'caps' => [test()->lodging->id => '1500.50', test()->meals->id => ''],
        ...$overrides,
    ];
}

it('lives under the Gastos of the company and lists its policies, the default first, with their caps in pesos', function (): void {
    expect(route('tenant.expenses.policies.index', $this->tenant, absolute: false))->toBe('/admin/acme/expenses/policies');
    $grade = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Gerentes', 'scope' => 'job_grade', 'job_grade_id' => $this->g3->id]);
    $default = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'General', 'no_invoice_cap_cents' => 30_000, 'no_invoice_request_cap_cents' => 150_000]);
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Sindicato', 'scope' => 'staff_group', 'staff_group' => 'unionized']);
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $default->id, 'category_id' => $this->lodging->id, 'max_cents' => 150_050]);
    ExpensePolicy::factory()->create(['name' => 'De otra empresa']);
    ExpenseCategory::factory()->archived()->create(['tenant_id' => $this->tenant->id, 'name' => 'Antigua']);

    $props = $this->actingAs($this->hr)->get(route('tenant.expenses.policies.index', $this->tenant))->assertOk()
        ->assertInertia(fn ($page) => $page->component('expenses/policies'))->inertiaProps();

    expect(collect($props['policies']['data'])->pluck('name')->all())->toBe(['General', 'Sindicato', 'Gerentes'])
        ->and($props['policies']['data'][0])->toBe([
            'id' => $default->id, 'name' => 'General', 'scope' => 'default', 'staffGroup' => null, 'jobGradeId' => null,
            'target' => 'Toda la empresa', 'noInvoiceCap' => '300.00', 'noInvoiceRequestCap' => '1500.00', 'caps' => [$this->lodging->id => '1500.50'], 'acceptUpToCap' => true, 'deletable' => false,
        ])
        ->and($props['policies']['data'][1]['target'])->toBe('Sindicalizados')
        ->and($props['policies']['data'][2])->toMatchArray(['id' => $grade->id, 'jobGradeId' => $this->g3->id, 'target' => 'Gerencia · G3', 'noInvoiceCap' => null, 'noInvoiceRequestCap' => null, 'caps' => []])
        // Only the categories in use get a cap.
        ->and($props['categories'])->toBe([['id' => $this->meals->id, 'name' => 'Alimentos'], ['id' => $this->lodging->id, 'name' => 'Hospedaje']]);
});

it('adds a policy with a cap per category and a cap without invoice, in cents', function (): void {
    $this->actingAs($this->hr)->post(route('tenant.expenses.policies.store', $this->tenant), expensePolicyForm())->assertSessionHasNoErrors();
    $policy = ExpensePolicy::query()->sole();

    expect($policy->name)->toBe('General')
        ->and($policy->scope->value)->toBe('default')
        ->and($policy->no_invoice_cap_cents)->toBe(30_000)
        ->and(ExpensePolicyCap::query()->pluck('max_cents', 'category_id')->all())->toBe([$this->lodging->id => 150_050]);
});

it('adds a policy for each staff group: the unionized and those of trust', function (string $group): void {
    $this->actingAs($this->hr)->post(route('tenant.expenses.policies.store', $this->tenant), expensePolicyForm(['scope' => 'staff_group', 'staff_group' => $group]))->assertSessionHasNoErrors();

    expect(ExpensePolicy::query()->sole()->staff_group)->toBe($group);
})->with(['unionized', 'trusted']);

it('keeps the cap without invoice per request in cents, none when left empty', function (string $typed, ?int $cents): void {
    $this->actingAs($this->hr)->post(route('tenant.expenses.policies.store', $this->tenant), expensePolicyForm(['no_invoice_request_cap' => $typed]))->assertSessionHasNoErrors();

    expect(ExpensePolicy::query()->sole()->no_invoice_request_cap_cents)->toBe($cents);
})->with([
    'typed' => ['1500.50', 150_050],
    'empty' => ['', null],
]);

it('refuses a cap without invoice per request that is not an amount above zero', function (string $typed): void {
    $this->actingAs($this->hr)->post(route('tenant.expenses.policies.store', $this->tenant), expensePolicyForm(['no_invoice_request_cap' => $typed]))
        ->assertSessionHasErrors(['no_invoice_request_cap' => 'El tope sin factura por solicitud debe ser un monto en pesos mayor que cero, como 1500 o 1500.50, sin comas.']);

    expect(ExpensePolicy::query()->count())->toBe(0);
})->with(['zero' => '0', 'with commas' => '1,500', 'negative' => '-5']);

it('lets a policy accept a receipt over its cap up to the cap, on unless it is turned off', function (array $form, bool $on): void {
    $this->actingAs($this->hr)->post(route('tenant.expenses.policies.store', $this->tenant), expensePolicyForm($form))->assertSessionHasNoErrors();

    expect(ExpensePolicy::query()->sole()->accept_up_to_cap)->toBe($on);
})->with([
    'not sent' => [[], true],
    'on' => [['accept_up_to_cap' => '1'], true],
    'off' => [['accept_up_to_cap' => '0'], false],
]);

it('changes a policy, its target and its caps, keeping one cap per category', function (): void {
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 30_000]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $policy->id, 'category_id' => $this->lodging->id, 'max_cents' => 100_000]);

    $this->actingAs($this->hr)->put(route('tenant.expenses.policies.update', [$this->tenant, $policy->id]), expensePolicyForm([
        'name' => 'Gerentes', 'scope' => 'job_grade', 'job_grade_id' => $this->g3->id, 'staff_group' => 'trusted', 'no_invoice_cap' => '',
        'caps' => [$this->lodging->id => '', $this->meals->id => '450'],
    ]))->assertSessionHasNoErrors();

    $policy->refresh();
    expect($policy->name)->toBe('Gerentes')
        ->and($policy->scope->value)->toBe('job_grade')
        ->and($policy->job_grade_id)->toBe($this->g3->id)
        // A target of another kind does not stay behind.
        ->and($policy->staff_group)->toBeNull()
        ->and($policy->no_invoice_cap_cents)->toBeNull()
        ->and(ExpensePolicyCap::query()->pluck('max_cents', 'category_id')->all())->toBe([$this->meals->id => 45_000]);
});

it('refuses a second default with a 422', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id]);

    $this->actingAs($this->hr)->postJson(route('tenant.expenses.policies.store', $this->tenant), expensePolicyForm())
        ->assertUnprocessable()->assertJsonValidationErrors(['scope' => 'Ya hay una política para toda la empresa.']);

    expect(ExpensePolicy::query()->count())->toBe(1);
});

it('refuses a second policy for the same staff group or job grade, and lets a policy keep its own target', function (array $target, string $message): void {
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, ...$target, 'name' => 'Primera']);
    $this->actingAs($this->hr);

    $this->postJson(route('tenant.expenses.policies.store', $this->tenant), expensePolicyForm($target))
        ->assertUnprocessable()->assertJsonValidationErrors(['scope' => $message]);
    $this->put(route('tenant.expenses.policies.update', [$this->tenant, $policy->id]), expensePolicyForm([...$target, 'name' => 'Renombrada']))
        ->assertSessionHasNoErrors();

    expect(ExpensePolicy::query()->pluck('name')->all())->toBe(['Renombrada']);
})->with([
    'a staff group' => [fn () => ['scope' => 'staff_group', 'staff_group' => 'unionized'], 'Ya hay una política para ese grupo de personal.'],
    'a job grade' => [fn () => ['scope' => 'job_grade', 'job_grade_id' => test()->g3->id], 'Ya hay una política para ese nivel de puesto.'],
]);

it('refuses changing a policy into the default when the company already has one', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id]);
    $other = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'scope' => 'staff_group', 'staff_group' => 'trusted']);

    $this->actingAs($this->hr)->put(route('tenant.expenses.policies.update', [$this->tenant, $other->id]), expensePolicyForm())->assertSessionHasErrors('scope');

    expect($other->refresh()->scope->value)->toBe('staff_group');
});

it('answers 422, never 500, when the same target goes in between the check and the save', function (): void {
    // Another request inserts a default right after this one checked there was none.
    ExpensePolicy::creating(function (ExpensePolicy $policy): void {
        DB::table('expense_policies')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $policy->tenant_id, 'name' => 'Otra', 'scope' => 'default', 'created_at' => now(), 'updated_at' => now()]);
    });

    $this->actingAs($this->hr)->post(route('tenant.expenses.policies.store', $this->tenant), expensePolicyForm())->assertSessionHasErrors('scope');

    expect(ExpensePolicy::query()->count())->toBe(0);
});

it('refuses a target that is not one', function (array $form, string $field): void {
    $this->actingAs($this->hr)->post(route('tenant.expenses.policies.store', $this->tenant), expensePolicyForm($form))->assertSessionHasErrors($field);

    expect(ExpensePolicy::query()->count())->toBe(0);
})->with([
    'an unknown scope' => [['scope' => 'center'], 'scope'],
    'a staff group without the group' => [['scope' => 'staff_group'], 'staff_group'],
    'an unknown staff group' => [['scope' => 'staff_group', 'staff_group' => 'temporary'], 'staff_group'],
    'a job grade without the grade' => [['scope' => 'job_grade'], 'job_grade_id'],
    'a job grade that does not exist' => [['scope' => 'job_grade', 'job_grade_id' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c'], 'job_grade_id'],
    'a job grade of another company' => [fn () => ['scope' => 'job_grade', 'job_grade_id' => JobGrade::factory()->create()->id], 'job_grade_id'],
    'no name' => [['name' => ' '], 'name'],
]);

it('asks in plain words for the group or the grade a policy goes to', function (string $scope, string $field, string $message): void {
    $this->actingAs($this->hr)->postJson(route('tenant.expenses.policies.store', $this->tenant), expensePolicyForm(['scope' => $scope]))
        ->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);
})->with([
    'a staff group' => ['staff_group', 'staff_group', 'Elige sindicalizados o de confianza.'],
    'a job grade' => ['job_grade', 'job_grade_id', 'Elige el nivel de puesto.'],
]);

it('refuses a cap that is not an amount above zero, and a cap for a category not in use', function (Closure $caps, string $field): void {
    $this->actingAs($this->hr)->post(route('tenant.expenses.policies.store', $this->tenant), expensePolicyForm(['caps' => $caps()]))
        ->assertSessionHasErrors($field === 'lodging cap' ? 'caps.'.$this->lodging->id : $field);

    expect(ExpensePolicy::query()->count())->toBe(0)->and(ExpensePolicyCap::query()->count())->toBe(0);
})->with([
    'zero' => [fn () => [test()->lodging->id => '0'], 'lodging cap'],
    'with a comma' => [fn () => [test()->lodging->id => '1,500'], 'lodging cap'],
    'an archived category' => [fn () => [ExpenseCategory::factory()->archived()->create(['tenant_id' => test()->tenant->id])->id => '100'], 'caps'],
    'a category of another company' => [fn () => [ExpenseCategory::factory()->create()->id => '100'], 'caps'],
]);

it('refuses a cap without invoice that is not an amount above zero', function (string $typed): void {
    $this->actingAs($this->hr)->post(route('tenant.expenses.policies.store', $this->tenant), expensePolicyForm(['no_invoice_cap' => $typed]))->assertSessionHasErrors('no_invoice_cap');
})->with(['zero' => ['0'], 'negative' => ['-5'], 'words' => ['mil']]);

it('looks up the job grades of the company by what was typed', function (): void {
    JobGrade::factory()->create(['tenant_id' => $this->tenant->id, 'category' => 'Operación', 'level' => 'O1']);
    JobGrade::factory()->create(['category' => 'Gerencia', 'level' => 'De otra']);

    $this->actingAs($this->hr)->get(route('tenant.expenses.grades.options', [$this->tenant, 'q' => 'geren']))->assertOk()
        ->assertExactJson([['value' => $this->g3->id, 'label' => 'Gerencia · G3']]);
});

it('keeps the policies for whoever manages Gastos', function (TenantRole $role): void {
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'General']);
    $this->actingAs(memberOf($this->tenant, $role));

    $this->get(route('tenant.expenses.policies.index', $this->tenant))->assertForbidden();
    $this->get(route('tenant.expenses.grades.options', $this->tenant))->assertForbidden();
    $this->post(route('tenant.expenses.policies.store', $this->tenant), expensePolicyForm(['scope' => 'staff_group', 'staff_group' => 'trusted']))->assertForbidden();
    $this->put(route('tenant.expenses.policies.update', [$this->tenant, $policy->id]), expensePolicyForm(['name' => 'Otra']))->assertForbidden();
    $this->delete(route('tenant.expenses.policies.destroy', [$this->tenant, $policy->id]))->assertForbidden();

    expect(ExpensePolicy::query()->pluck('name')->all())->toBe(['General'])->and(ExpensePolicyCap::query()->count())->toBe(0);
})->with(['viewer' => [TenantRole::Viewer], 'accounting' => [TenantRole::Accounting]]);

it('deletes a policy of a staff group or a job grade with its caps, so its people go back to the general rule', function (string $scope, array $target): void {
    Log::spy();
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'General']);
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Otra', 'scope' => $scope, ...$target]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $policy->id, 'category_id' => $this->lodging->id]);

    $this->actingAs($this->hr)->delete(route('tenant.expenses.policies.destroy', [$this->tenant, $policy->id]))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Política borrada. Su gente sigue la regla general desde ahora.']);

    expect(ExpensePolicy::query()->pluck('name')->all())->toBe(['General'])
        ->and(ExpensePolicyCap::query()->count())->toBe(0);
    Log::shouldHaveReceived('info')->with('expenses.policy_deleted', ['policy_id' => $policy->id, 'scope' => $scope])->once();
})->with([
    'staff group' => ['staff_group', ['staff_group' => 'unionized']],
    'job grade' => ['job_grade', fn (): array => ['job_grade_id' => test()->g3->id]],
]);

it('never deletes the general policy, the rule everyone falls back to, alone or with others', function (bool $others): void {
    $default = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'General']);
    if ($others) {
        ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Sindicato', 'scope' => 'staff_group', 'staff_group' => 'unionized']);
    }

    $this->actingAs($this->hr)->delete(route('tenant.expenses.policies.destroy', [$this->tenant, $default->id]))
        ->assertSessionHasErrors(['policy' => 'La política de toda la empresa no se borra: es la regla de quien no tiene otra.']);

    expect(ExpensePolicy::query()->whereKey($default->id)->exists())->toBeTrue();
})->with(['alone' => [false], 'with others' => [true]]);

it('says which policies can be deleted: never the general one', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'General']);
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Sindicato', 'scope' => 'staff_group', 'staff_group' => 'unionized']);

    $this->actingAs($this->hr)->get(route('tenant.expenses.policies.index', $this->tenant))
        ->assertInertia(fn ($page) => $page->where('policies.data.0.name', 'General')->where('policies.data.0.deletable', false)->where('policies.data.1.deletable', true));
});
