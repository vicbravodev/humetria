<?php

declare(strict_types=1);

use App\Modules\Expenses\Models\ExpenseApproverOverride;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseCenter;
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
