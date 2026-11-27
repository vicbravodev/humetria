<?php

declare(strict_types=1);

use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->logPath = storage_path('logs/expenses-privacy-'.getmypid().'.log');
    File::delete($this->logPath);
    config(['logging.default' => 'single', 'logging.channels.single.path' => $this->logPath, 'logging.channels.single.level' => 'debug']);
    Log::forgetChannel('single');
    Queue::fake();
});

afterEach(function (): void {
    File::delete($this->logPath);
});

it('logs no reason along asking for an advance', function (): void {
    $this->travelTo('2026-11-02 18:00:00');
    workIn($tenant = Tenant::factory()->create());
    $office = WorkCenter::factory()->for($tenant)->create();
    ExpenseCenter::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $office->id]);
    $boss = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $ana = Employee::factory()->reportingTo($boss)->create(['work_center_id' => $office->id]);
    $category = ExpenseCategory::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Hospedaje']);
    $slug = asPerson($ana->id);

    $this->post(route('portal.expenses.requests.store', $slug), [
        'kind' => 'advance',
        'reason' => 'Consulta con mi oncólogo en Houston',
        'starts_on' => '2026-11-09',
        'ends_on' => '2026-11-11',
        'lines' => [['category_id' => $category->id, 'amount' => '3000']],
    ])->assertSessionHasNoErrors();

    $log = File::get($this->logPath);
    expect($log)->toContain('"expenses.request_submitted"')
        ->not->toContain('oncólogo')
        ->not->toContain('Houston');
});
