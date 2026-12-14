<?php

declare(strict_types=1);

use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Http\Controllers\AppExpensesController;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpensePolicyCap;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\DraftPages;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\SoftDeviceKey;

mutates(AppExpensesController::class, DraftPages::class);

/* «Gastos» in the app (contract docs/api/gastos.md): the person of the app's session reads their expenses kept to ask for
 * later and their requests, asks for a reimbursement of what they kept, and cancels; never anything of anybody else. */
beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']));
    // Monday 2 November 2026, noon in Mexico City.
    $this->travelTo('2026-11-02 18:00:00');
    Queue::fake();
    Storage::fake(config()->string('filesystems.expense_files'));
    $this->office = WorkCenter::factory()->for($this->tenant)->create();
    ExpenseCenter::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id]);
    $this->boss = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Beto Ruiz', 'work_center_id' => $this->office->id]);
    $this->ana = Employee::factory()->reportingTo($this->boss)->create(['name' => 'Ana Solís', 'work_center_id' => $this->office->id]);
    $this->hotel = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Hospedaje']);
    $this->meals = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Alimentos']);
    $this->key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'public_key' => (new SoftDeviceKey)->publicKey()]);
    $this->token = AppSessions::open($this->key)['token'];
});

/** @return array<string, string> */
function appExpensesHeaders(): array
{
    return ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token, 'Accept' => 'application/json'];
}

/** @param  array<string, mixed>  $attributes */
function appExpensesRequest(Employee $person, array $attributes = []): ExpenseRequest
{
    return ExpenseRequest::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'approver_employee_id' => test()->boss->id, ...$attributes]);
}

/** @param  array<string, mixed>  $attributes */
function appExpensesDraft(Employee $person, array $attributes = []): ExpenseDraft
{
    return ExpenseDraft::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'category_id' => test()->meals->id, ...$attributes]);
}

function appExpensesPage(string $path = ''): TestResponse
{
    return test()->getJson('/api/worker/v1/companies/acme/expenses'.$path, appExpensesHeaders());
}

it('reads the person\'s requests by page, what they can ask for with, and the limits of what they send', function (): void {
    $asked = appExpensesRequest($this->ana, ['reason' => 'Visita a la planta de Monterrey']);
    $project = ExpenseProject::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Planta norte']);

    $page = appExpensesPage()->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    expect(array_keys($page->json()))->toBe(['today', 'canAsk', 'frozen', 'canAskAdvance', 'teamPending', 'attention', 'openAdvances', 'pending', 'requests', 'categories', 'projects', 'proofBusinessDays', 'caps', 'noInvoice', 'limits'])
        ->and($page->json('today'))->toBe('2026-11-02')
        ->and($page->json('canAsk'))->toBeTrue()
        ->and($page->json('frozen'))->toBeFalse()
        ->and($page->json('teamPending'))->toBe(0)
        ->and($page->json('pending'))->toBe(['data' => [], 'total' => '0.00', 'missingReceipts' => 0])
        ->and($page->json('requests'))->toBe([
            'data' => [['id' => $asked->id, 'kind' => 'advance', 'kindLabel' => 'Anticipo', 'startsOn' => '2026-11-09', 'endsOn' => '2026-11-11', 'reason' => 'Visita a la planta de Monterrey', 'amount' => '4200.00', 'status' => 'awaiting_manager', 'statusLabel' => $asked->statusLabel()]],
            'page' => 1, 'lastPage' => 1, 'total' => 1,
        ])
        ->and($page->json('categories'))->toBe([['id' => $this->meals->id, 'name' => 'Alimentos'], ['id' => $this->hotel->id, 'name' => 'Hospedaje']])
        ->and($page->json('projects'))->toBe([['id' => $project->id, 'name' => 'Planta norte']])
        ->and($page->json('noInvoice'))->toBeNull()
        ->and($page->json('limits'))->toBe(['maxLines' => 20, 'maxPending' => 50, 'photoKb' => 8192, 'documentKb' => 20480, 'xmlKb' => 1024]);
    // Without caps, still an object.
    expect($page->getContent())->toContain('"caps":{}');
});

it('gives the caps of the person\'s policy by category, and the limits as configured', function (): void {
    config(['expenses.max_photo_kb' => 4096, 'expenses.max_document_kb' => 10240, 'expenses.max_xml_kb' => 512]);
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 500_00]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $policy->id, 'category_id' => $this->hotel->id, 'max_cents' => 2_500_00]);

    $page = appExpensesPage()->assertOk();

    expect($page->json('caps'))->toBe([$this->hotel->id => '2500.00'])
        ->and($page->json('noInvoice'))->toBe(['perExpense' => '500.00', 'perRequest' => null, 'left' => null])
        ->and($page->json('limits'))->toBe(['maxLines' => 20, 'maxPending' => 50, 'photoKb' => 4096, 'documentKb' => 10240, 'xmlKb' => 512]);
});

it('lists what the person keeps to ask for later, newest first, with its total and how many wait for their receipt', function (): void {
    $taxi = appExpensesDraft($this->ana, ['amount_cents' => 350_00, 'spent_on' => '2026-10-29', 'description' => 'Al aeropuerto', 'photo_path' => 'receipts/ticket.jpg', 'exceeds_policy' => true, 'overrun_reason' => 'Era de noche']);
    $hotel = appExpensesDraft($this->ana, ['category_id' => $this->hotel->id, 'amount_cents' => 3_000_00, 'spent_on' => '2026-10-30', 'deductible' => true, 'cfdi_uuid' => '5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b', 'issuer_rfc' => 'AAA010101AAA', 'issuer_name' => 'HOTEL DE PRUEBA', 'receiver_rfc' => 'XAXX010101000', 'cfdi_total_cents' => 3_000_00, 'xml_path' => 'receipts/factura.xml', 'pdf_path' => 'receipts/factura.pdf']);
    $meal = appExpensesDraft($this->ana, ['amount_cents' => 120_50, 'spent_on' => '2026-10-30', 'pdf_path' => 'receipts/nota.pdf', 'created_at' => now()->addMinute()]);
    $waiting = appExpensesDraft($this->ana, ['amount_cents' => 80_00, 'spent_on' => '2026-10-28']);
    // Nobody else's, of this company or another.
    appExpensesDraft($this->boss);

    $pending = appExpensesPage()->assertOk()->json('pending');

    expect($pending['total'])->toBe('3550.50')
        ->and($pending['missingReceipts'])->toBe(1)
        ->and(array_column($pending['data'], 'id'))->toBe([$meal->id, $hotel->id, $taxi->id, $waiting->id])
        ->and($pending['data'][1])->toBe(['id' => $hotel->id, 'category' => 'Hospedaje', 'categoryId' => $this->hotel->id, 'amount' => '3000.00', 'spentOn' => '2026-10-30', 'description' => null, 'exceedsPolicy' => false, 'overrunReason' => null, 'receipt' => 'xml', 'invoice' => ['issuer' => 'HOTEL DE PRUEBA', 'total' => '3000.00']])
        ->and($pending['data'][2])->toBe(['id' => $taxi->id, 'category' => 'Alimentos', 'categoryId' => $this->meals->id, 'amount' => '350.00', 'spentOn' => '2026-10-29', 'description' => 'Al aeropuerto', 'exceedsPolicy' => true, 'overrunReason' => 'Era de noche', 'receipt' => 'photo', 'invoice' => null])
        ->and(array_column($pending['data'], 'receipt'))->toBe(['pdf', 'xml', 'photo', null]);
});

it('names the issuer of an invoice by its RFC when the invoice gives no name', function (): void {
    appExpensesDraft($this->ana, ['deductible' => true, 'cfdi_uuid' => '5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b', 'issuer_rfc' => 'AAA010101AAA', 'issuer_name' => null, 'receiver_rfc' => 'XAXX010101000', 'cfdi_total_cents' => 350_00, 'amount_cents' => 350_00, 'xml_path' => 'receipts/factura.xml']);

    expect(appExpensesPage()->json('pending.data.0.invoice'))->toBe(['issuer' => 'AAA010101AAA', 'total' => '350.00']);
});

it('lists ten requests a page, the page of the query', function (): void {
    foreach (range(1, 11) as $day) {
        appExpensesRequest($this->ana, ['created_at' => CarbonImmutable::parse('2026-10-01')->addDays($day)]);
    }

    $page = appExpensesPage('?page=2')->assertOk();

    expect($page->json('requests.page'))->toBe(2)
        ->and($page->json('requests.lastPage'))->toBe(2)
        ->and($page->json('requests.total'))->toBe(11)
        ->and($page->json('requests.data'))->toHaveCount(1);
});

it('reads nothing of somebody else\'s requests, and counts the team\'s that wait for the person', function (): void {
    appExpensesRequest($this->boss);
    $carlos = Employee::factory()->reportingTo($this->ana)->create(['work_center_id' => $this->office->id]);
    appExpensesRequest($carlos, ['approver_employee_id' => $this->ana->id]);
    appExpensesRequest($carlos, ['approver_employee_id' => $this->ana->id, 'status' => RequestStatus::AwaitingAccounting]);

    $page = appExpensesPage()->assertOk();

    expect($page->json('requests.total'))->toBe(0)
        ->and($page->json('teamPending'))->toBe(1);
});

it('still shows what the person keeps and asked for where their center has Gastos off, frozen', function (): void {
    $this->ana->forceFill(['work_center_id' => WorkCenter::factory()->for($this->tenant)->create()->id])->save();
    $asked = appExpensesRequest($this->ana);
    $kept = appExpensesDraft($this->ana);

    $page = appExpensesPage()->assertOk();

    expect($page->json('canAsk'))->toBeFalse()
        ->and($page->json('frozen'))->toBeTrue()
        ->and($page->json('requests.data.0.id'))->toBe($asked->id)
        ->and($page->json('pending.data.0.id'))->toBe($kept->id);
});

it('is not there for a company without Gastos, nor without a session', function (): void {
    $this->getJson('/api/worker/v1/companies/acme/expenses', ['X-App-Version' => '1.0.0'])->assertUnauthorized();
    $this->getJson('/api/worker/v1/companies/acme/expenses', ['Authorization' => 'Bearer '.$this->token])->assertStatus(426);

    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config()->string('app.display_timezone')));
    appExpensesPage()->assertNotFound()->assertExactJson(['code' => 'not_found']);
});

it('reads one request of the person with its lines, never where their files are', function (): void {
    $asked = appExpensesRequest($this->ana, ['kind' => 'reimbursement', 'status' => RequestStatus::AwaitingManager]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $asked->id, 'category_id' => $this->hotel->id, 'amount_cents' => 1_500_00, 'description' => 'Dos noches', 'photo_path' => 'receipts/ticket.jpg']);

    $page = appExpensesPage("/requests/{$asked->id}")->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    expect(array_keys($page->json()))->toBe(['request', 'lines', 'balance', 'canAddProof', 'canSubmitProof', 'missingReceipts', 'canDeclareNothing', 'canCancel', 'today', 'categories', 'noInvoice', 'caps'])
        ->and($page->json('request'))->toMatchArray(['id' => $asked->id, 'kind' => 'reimbursement', 'status' => 'awaiting_manager', 'approver' => 'Beto Ruiz'])
        ->and($page->json('lines.0'))->toMatchArray(['category' => 'Hospedaje', 'amount' => '1500.00', 'description' => 'Dos noches', 'receipts' => ['photo']])
        ->and($page->json('canCancel'))->toBeTrue()
        ->and($page->getContent())->not->toContain('receipts/')->toContain('"caps":{}');
});

it('does not find a request of somebody else', function (): void {
    $his = appExpensesRequest($this->boss);

    appExpensesPage("/requests/{$his->id}")->assertNotFound()->assertExactJson(['code' => 'not_found']);
});
