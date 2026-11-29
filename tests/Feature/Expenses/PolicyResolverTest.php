<?php

declare(strict_types=1);

use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpensePolicyCap;
use App\Modules\Expenses\Support\PolicyResolver;
use App\Modules\Expenses\Support\PolicyTerms;
use App\Modules\Organization\Enums\StaffGroup;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\JobGrade;
use App\Modules\Tenancy\Models\Tenant;

mutates(PolicyResolver::class);
mutates(PolicyTerms::class);

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create());
    $this->lodging = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Hospedaje']);
    $this->meals = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Alimentos']);
    $this->g3 = JobGrade::factory()->create(['tenant_id' => $this->tenant->id, 'level' => 'G3']);
    $this->unionizedG3 = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'staff_group' => StaffGroup::Unionized, 'job_grade_id' => $this->g3->id]);
    $this->unionized = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'staff_group' => StaffGroup::Unionized]);
    $this->trusted = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'staff_group' => StaffGroup::Trusted]);
});

/** A policy of the company with a lodging cap and a no-invoice cap, both in cents. */
function expensePolicy(array $target, int $lodgingCents, ?int $noInvoiceCents = null): ExpensePolicy
{
    $policy = ExpensePolicy::factory()->create(['tenant_id' => test()->tenant->id, 'no_invoice_cap_cents' => $noInvoiceCents, ...$target]);
    ExpensePolicyCap::factory()->create(['tenant_id' => test()->tenant->id, 'policy_id' => $policy->id, 'category_id' => test()->lodging->id, 'max_cents' => $lodgingCents]);

    return $policy;
}

it('job_grade_beats_staff_group_beats_default', function (): void {
    expensePolicy(['scope' => 'default'], 100_000, noInvoiceCents: 20_000);
    expensePolicy(['scope' => 'staff_group', 'staff_group' => 'unionized'], 150_000);
    expensePolicy(['scope' => 'job_grade', 'job_grade_id' => $this->g3->id], 300_000, noInvoiceCents: 50_000);

    $terms = resolve(PolicyResolver::class)->for([$this->unionizedG3->id, $this->unionized->id, $this->trusted->id]);

    expect($terms[$this->unionizedG3->id]->capFor($this->lodging->id))->toBe(300_000)
        ->and($terms[$this->unionizedG3->id]->noInvoiceCap())->toBe(50_000)
        ->and($terms[$this->unionized->id]->capFor($this->lodging->id))->toBe(150_000)
        ->and($terms[$this->unionized->id]->noInvoiceCap())->toBeNull()
        ->and($terms[$this->trusted->id]->capFor($this->lodging->id))->toBe(100_000)
        ->and($terms[$this->trusted->id]->noInvoiceCap())->toBe(20_000)
        // A category the policy does not cap has no cap.
        ->and($terms[$this->trusted->id]->capFor($this->meals->id))->toBeNull();
});

it('does not give the policy of a job grade or of a staff group to who is in another', function (): void {
    $g4 = JobGrade::factory()->create(['tenant_id' => $this->tenant->id, 'level' => 'G4']);
    $trustedG4 = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'staff_group' => StaffGroup::Trusted, 'job_grade_id' => $g4->id]);
    expensePolicy(['scope' => 'staff_group', 'staff_group' => 'unionized'], 150_000);
    expensePolicy(['scope' => 'job_grade', 'job_grade_id' => $this->g3->id], 300_000);

    $terms = resolve(PolicyResolver::class)->for([$trustedG4->id, $this->unionizedG3->id]);

    expect($terms[$trustedG4->id]->capFor($this->lodging->id))->toBeNull()
        ->and($terms[$this->unionizedG3->id]->capFor($this->lodging->id))->toBe(300_000);
});

it('no_policy_means_no_caps', function (): void {
    $terms = resolve(PolicyResolver::class)->for([$this->trusted->id]);

    expect($terms[$this->trusted->id]->capFor($this->lodging->id))->toBeNull()
        ->and($terms[$this->trusted->id]->noInvoiceCap())->toBeNull();
});

it('leaves out whoever is not of the company, and answers nothing for nobody', function (): void {
    $stranger = Employee::factory()->create();

    expect(resolve(PolicyResolver::class)->for([$stranger->id, $this->trusted->id]))->toHaveKeys([$this->trusted->id])->toHaveCount(1)
        ->and(resolve(PolicyResolver::class)->for([]))->toBe([]);
});

it('resolver_runs_same_queries_for_1_or_50_people', function (int $people): void {
    expensePolicy(['scope' => 'default'], 100_000);
    expensePolicy(['scope' => 'job_grade', 'job_grade_id' => $this->g3->id], 300_000);
    $ids = Employee::factory()->count($people)->create(['tenant_id' => $this->tenant->id, 'job_grade_id' => $this->g3->id])->map(fn (Employee $person): string => $person->id)->all();

    // The policies, their caps and the people as the roster reads them: never one more per person.
    $this->expectsDatabaseQueryCount(4);

    expect(resolve(PolicyResolver::class)->for($ids))->toHaveCount($people);
})->with(['one person' => [1], 'fifty people' => [50]]);

it('gives each person the cap without invoice per request of their policy', function (): void {
    expensePolicy(['scope' => 'default', 'no_invoice_request_cap_cents' => 150_000], 100_000);
    expensePolicy(['scope' => 'job_grade', 'job_grade_id' => $this->g3->id], 300_000);

    $terms = resolve(PolicyResolver::class)->for([$this->unionizedG3->id, $this->trusted->id]);

    expect($terms[$this->trusted->id]->noInvoiceRequestCap())->toBe(150_000)
        ->and($terms[$this->unionizedG3->id]->noInvoiceRequestCap())->toBeNull();
});
