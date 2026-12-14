<?php

declare(strict_types=1);

use App\Modules\Expenses\Models\ExpenseApproverOverride;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpensePolicyCap;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;

/*
 * Company A never reads nor changes what Gastos keeps of company B: by a query, and by the URL of a record (404, not 403).
 * Each task that adds a model of Gastos adds its case here.
 */

it('does not read or change the settings, centers, approvers and catalogs of another company with a query', function (): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    ExpenseSetting::factory()->create(['tenant_id' => $b->id, 'approval_levels' => 3]);
    ExpenseCenter::factory()->create(['tenant_id' => $b->id]);
    ExpenseApproverOverride::factory()->create(['tenant_id' => $b->id]);
    $categoryOfB = ExpenseCategory::factory()->create(['tenant_id' => $b->id]);
    $projectOfB = ExpenseProject::factory()->create(['tenant_id' => $b->id]);

    workIn($a);
    expect(ExpenseSetting::forCurrent()->exists)->toBeFalse()
        ->and(ExpenseSetting::forCurrent()->approval_levels)->toBe(1)
        ->and(ExpenseCenter::query()->count())->toBe(0)
        ->and(ExpenseApproverOverride::query()->count())->toBe(0)
        ->and(ExpenseCategory::query()->find($categoryOfB->id))->toBeNull()
        ->and(ExpenseCategory::query()->whereKey($categoryOfB->id)->update(['name' => 'Tomada']))->toBe(0)
        ->and(ExpenseProject::query()->find($projectOfB->id))->toBeNull();

    workIn($b);
    expect(ExpenseSetting::forCurrent()->approval_levels)->toBe(3)
        ->and(ExpenseCenter::query()->count())->toBe(1)
        ->and(ExpenseApproverOverride::query()->count())->toBe(1)
        ->and(ExpenseCategory::query()->count())->toBe(1)
        ->and(ExpenseProject::query()->count())->toBe(1);
});

it('answers 404 to changing or archiving a category or a project of another company by its URL', function (): void {
    $a = Tenant::factory()->create();
    $categoryOfB = ExpenseCategory::factory()->create(['name' => 'De B']);
    $projectOfB = ExpenseProject::factory()->create(['name' => 'De B']);
    $this->actingAs(memberOf($a, TenantRole::Owner));

    $this->put(route('tenant.expenses.categories.update', [$a, $categoryOfB->id]), ['name' => 'Tomada'])->assertNotFound();
    $this->post(route('tenant.expenses.categories.archive', [$a, $categoryOfB->id]))->assertNotFound();
    $this->put(route('tenant.expenses.projects.update', [$a, $projectOfB->id]), ['name' => 'Tomado'])->assertNotFound();
    $this->post(route('tenant.expenses.projects.archive', [$a, $projectOfB->id]))->assertNotFound();

    $categoryOfB = ExpenseCategory::query()->withoutGlobalScopes()->findOrFail($categoryOfB->id);
    $projectOfB = ExpenseProject::query()->withoutGlobalScopes()->findOrFail($projectOfB->id);

    expect($categoryOfB->name)->toBe('De B')->and($categoryOfB->archived_at)->toBeNull()
        ->and($projectOfB->name)->toBe('De B')->and($projectOfB->archived_at)->toBeNull();
});

it('does not read or change the policies and caps of another company with a query', function (): void {
    $a = Tenant::factory()->create();
    $capOfB = ExpensePolicyCap::factory()->create();
    $b = Tenant::query()->findOrFail($capOfB->tenant_id);

    workIn($a);
    expect(ExpensePolicy::query()->count())->toBe(0)
        ->and(ExpensePolicyCap::query()->count())->toBe(0)
        ->and(ExpensePolicy::query()->whereKey($capOfB->policy_id)->update(['name' => 'Tomada']))->toBe(0);

    workIn($b);
    expect(ExpensePolicy::query()->count())->toBe(1)->and(ExpensePolicyCap::query()->count())->toBe(1);
});

it('answers 404 to changing a policy of another company by its URL', function (): void {
    $a = Tenant::factory()->create();
    $policyOfB = ExpensePolicy::factory()->create(['name' => 'De B']);
    $this->actingAs(memberOf($a, TenantRole::Owner));

    $this->put(route('tenant.expenses.policies.update', [$a, $policyOfB->id]), ['name' => 'Tomada', 'scope' => 'default'])->assertNotFound();

    expect(ExpensePolicy::query()->withoutGlobalScopes()->findOrFail($policyOfB->id)->name)->toBe('De B');
});

it('answers 404 to deleting a policy of another company by its URL', function (): void {
    $a = Tenant::factory()->create();
    $policyOfB = ExpensePolicy::factory()->create(['scope' => 'staff_group', 'staff_group' => 'trusted']);
    $this->actingAs(memberOf($a, TenantRole::Owner));

    $this->delete(route('tenant.expenses.policies.destroy', [$a, $policyOfB->id]))->assertNotFound();

    expect(ExpensePolicy::query()->withoutGlobalScopes()->whereKey($policyOfB->id)->exists())->toBeTrue();
});

it('does not read or change the requests, lines and approvals of another company with a query', function (): void {
    $a = Tenant::factory()->create();
    $approvalOfB = App\Modules\Expenses\Models\ExpenseApproval::factory()->create();
    $lineOfB = App\Modules\Expenses\Models\ExpenseLine::factory()->create(['tenant_id' => $approvalOfB->tenant_id, 'request_id' => $approvalOfB->request_id]);

    workIn($a);
    expect(App\Modules\Expenses\Models\ExpenseRequest::query()->find($approvalOfB->request_id))->toBeNull()
        ->and(App\Modules\Expenses\Models\ExpenseRequest::query()->whereKey($approvalOfB->request_id)->update(['reason' => 'Tomada por A']))->toBe(0)
        ->and(App\Modules\Expenses\Models\ExpenseLine::query()->find($lineOfB->id))->toBeNull()
        ->and(App\Modules\Expenses\Models\ExpenseApproval::query()->count())->toBe(0);

    workIn(Tenant::query()->findOrFail($approvalOfB->tenant_id));
    expect(App\Modules\Expenses\Models\ExpenseRequest::query()->count())->toBe(1)
        ->and(App\Modules\Expenses\Models\ExpenseLine::query()->count())->toBe(1)
        ->and(App\Modules\Expenses\Models\ExpenseApproval::query()->count())->toBe(1);
});

it('does not read or change the decisions another company undid, nor their reasons, with a query (C-29)', function (): void {
    $a = Tenant::factory()->create();
    $reversalOfB = App\Modules\Expenses\Models\ExpenseReversal::factory()->create();

    workIn($a);
    expect(App\Modules\Expenses\Models\ExpenseReversal::query()->find($reversalOfB->id))->toBeNull()
        ->and(App\Modules\Expenses\Models\ExpenseReversal::query()->whereKey($reversalOfB->id)->update(['reason' => 'Tomada por A']))->toBe(0);

    workIn(Tenant::query()->findOrFail($reversalOfB->tenant_id));
    expect(App\Modules\Expenses\Models\ExpenseReversal::query()->sole()->reason)->toBe('Se marcó pagada antes de la transferencia.');
});

it('does not read or change the expenses a person of another company keeps to ask for later, with a query', function (): void {
    $a = Tenant::factory()->create();
    $draftOfB = App\Modules\Expenses\Models\ExpenseDraft::factory()->create();

    workIn($a);
    expect(App\Modules\Expenses\Models\ExpenseDraft::query()->find($draftOfB->id))->toBeNull()
        ->and(App\Modules\Expenses\Models\ExpenseDraft::query()->whereKey($draftOfB->id)->update(['amount_cents' => 1]))->toBe(0)
        ->and(App\Modules\Expenses\Models\ExpenseDraft::query()->whereKey($draftOfB->id)->delete())->toBe(0);

    workIn(Tenant::query()->findOrFail($draftOfB->tenant_id));
    expect(App\Modules\Expenses\Models\ExpenseDraft::query()->sole()->amount_cents)->toBe(350_00);
});
