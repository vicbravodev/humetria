<?php

declare(strict_types=1);

use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Jobs\ExpenseToApprove;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpensePolicyCap;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\ExpensesWorkerSection;
use App\Modules\Expenses\Support\PortalPages;
use App\Modules\Expenses\Support\PortalVisitor;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Enums\EntryVia;
use App\Modules\WorkerAccess\Support\WorkerSessionStore;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

mutates(PortalPages::class, PortalVisitor::class, ExpensesWorkerSection::class);

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create(['trade_name' => 'Acme']));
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
    $this->slug = asPerson($this->ana->id);
});

/**
 * @param  array<string, mixed>  $with
 * @return array<string, mixed>
 */
function expenseAdvanceForm(array $with = []): array
{
    return [
        'kind' => 'advance',
        'reason' => 'Visita a la planta de Monterrey',
        'project_id' => '',
        'starts_on' => '2026-11-09',
        'ends_on' => '2026-11-11',
        'lines' => [
            ['category_id' => test()->hotel->id, 'amount' => '3000'],
            ['category_id' => test()->meals->id, 'amount' => '1200.50'],
        ],
        ...$with,
    ];
}

/**
 * A reimbursement of the hotel with the PDF of its bill and of a taxi with the photo of its ticket, as the form sends them.
 *
 * @param  array<string, mixed>  $with
 * @return array<string, mixed>
 */
function expenseReimbursementForm(array $with = []): array
{
    return expenseAdvanceForm([
        'kind' => 'reimbursement',
        'starts_on' => '2026-10-28',
        'ends_on' => '2026-10-29',
        'lines' => [
            ['category_id' => test()->hotel->id, 'amount' => '3000', 'spent_on' => '2026-10-28', 'description' => 'Dos noches'],
            ['category_id' => test()->meals->id, 'amount' => '350', 'spent_on' => '2026-10-29', 'description' => ''],
        ],
        'receipt_0' => new UploadedFile(__DIR__.'/../../Fixtures/policy.pdf', 'factura.pdf', null, null, true),
        'receipt_1' => new UploadedFile(__DIR__.'/../../Fixtures/photo.jpg', 'ticket.jpg', null, null, true),
        ...$with,
    ]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function expensePortalRequest(Employee $person, array $attributes = []): ExpenseRequest
{
    return ExpenseRequest::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'approver_employee_id' => test()->boss->id, ...$attributes]);
}

// The session, the company and its modules, the person, the page of requests and its count, the team pending, what needs
// their attention and its lines, the categories and projects, the person's policy (its policies, the person and their
// place, to ask why past a cap as it is typed), what they keep to ask for later and its categories, and their advances
// being proven: the same with one overdue advance in review as with many.
const EXPENSES_PORTAL_QUERIES = 21;

it('reads «Vencido» of the person\'s overdue advances in review in the same queries, however many', function (int $overdue): void {
    foreach (range(1, $overdue) as $ignored) {
        $advance = expensePortalRequest($this->ana, ['status' => RequestStatus::InReview, 'released_cents' => 1_000_00, 'overdue_at' => '2026-11-01 18:00:00']);
        ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'status' => LineStatus::Rejected, 'rejection_reason' => 'No es de este viaje.']);
    }

    $this->expectsDatabaseQueryCount(EXPENSES_PORTAL_QUERIES);

    $this->get(route('portal.expenses.show', $this->slug))
        ->assertInertia(fn (Assert $page) => $page
            ->where('requests.total', $overdue)
            ->where('requests.data', fn ($rows): bool => collect($rows)->pluck('statusLabel')->unique()->all() === ['Vencido']));
})->with([1, 4]);

// The session, the company and its modules, the person, the request (with whether it waits on the person), its lines and
// their categories, what is to be returned; the layout of the portal. Whether it is overdue costs no query of its own.
const EXPENSES_PORTAL_REQUEST_QUERIES = 8;

it('reads one overdue advance in review of the person in a fixed number of queries, never asking again whether it is overdue', function (): void {
    $advance = expensePortalRequest($this->ana, ['status' => RequestStatus::InReview, 'approver_employee_id' => null, 'released_cents' => 1_000_00, 'released_at' => '2026-11-01 18:00:00', 'proof_due_on' => '2026-11-01', 'overdue_at' => '2026-11-02 12:00:00']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->hotel->id, 'status' => LineStatus::Rejected, 'rejection_reason' => 'No es de este viaje.']);

    $this->expectsDatabaseQueryCount(EXPENSES_PORTAL_REQUEST_QUERIES);

    $this->get(route('portal.expenses.requests.show', [$this->slug, $advance->id]))
        ->assertInertia(fn (Assert $page) => $page->where('request.overdue', true)->where('request.statusLabel', 'Vencido'));
});

// To ask why as soon as an expense of a new request goes past the policy (C-17), before sending it.
it('gives the person asking the caps of their policy, of each category and without invoice', function (): void {
    $this->get(route('portal.expenses.show', $this->slug))->assertInertia(fn (Assert $page) => $page->where('caps', [])->where('noInvoice', null));

    $policy = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_request_cap_cents' => 2_000_00]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $policy->id, 'category_id' => $this->hotel->id, 'max_cents' => 2_500_00]);

    $this->get(route('portal.expenses.show', $this->slug))->assertInertia(fn (Assert $page) => $page
        ->where('caps', [$this->hotel->id => '2500.00'])
        ->where('noInvoice', ['perExpense' => null, 'perRequest' => '2000.00', 'left' => '2000.00']));
});

it('lives in the person\'s pages, outside the panel, throttled like the rest of them', function (): void {
    expect(route('portal.expenses.show', 'acme', absolute: false))->toBe('/me/acme/expenses')
        ->and(Route::getRoutes()->getByName('portal.expenses.show')?->gatherMiddleware())->toContain('throttle:portal-views')
        ->and(Route::getRoutes()->getByName('portal.expenses.requests.show')?->gatherMiddleware())->toContain('throttle:portal-views')
        ->and(Route::getRoutes()->getByName('portal.expenses.requests.store')?->gatherMiddleware())->toContain('throttle:portal-actions')->toContain('worker.proof');
});

it('shows the person only their own requests, the newest first, with the categories and projects in use', function (): void {
    $older = expensePortalRequest($this->ana, ['amount_cents' => 1_500_00, 'created_at' => '2026-10-01 18:00:00']);
    $newer = expensePortalRequest($this->ana, ['amount_cents' => 4_200_50]);
    expensePortalRequest($this->boss);
    $project = ExpenseProject::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Cliente Norte']);
    ExpenseProject::factory()->create(['tenant_id' => $this->tenant->id, 'archived_at' => now()]);
    ExpenseCategory::factory()->archived()->create(['tenant_id' => $this->tenant->id]);

    $this->get(route('portal.expenses.show', $this->slug))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('expenses/portal')
            ->where('slug', $this->tenant->slug)
            ->where('company', 'Acme')
            ->where('today', '2026-11-02')
            ->where('requests.total', 2)
            ->where('requests.data.0', [
                'id' => $newer->id,
                'kind' => 'advance',
                'kindLabel' => 'Anticipo',
                'startsOn' => '2026-11-09',
                'endsOn' => '2026-11-11',
                'reason' => 'Visita a la planta de Monterrey',
                'amount' => '4200.50',
                'status' => 'awaiting_manager',
                'statusLabel' => 'Con su jefe',
            ])
            ->where('requests.data.1.id', $older->id)
            ->where('categories', [['id' => $this->meals->id, 'name' => 'Alimentos'], ['id' => $this->hotel->id, 'name' => 'Hospedaje']])
            ->where('projects', [['id' => $project->id, 'name' => 'Cliente Norte']]));
});

it('puts first what waits on the person: an advance to prove or overdue, receipts to fix and what is left over to return', function (): void {
    $prove = expensePortalRequest($this->ana, ['status' => RequestStatus::Released, 'approver_employee_id' => null, 'released_cents' => 3_000_00, 'released_at' => '2026-10-20 18:00:00', 'proof_due_on' => '2026-11-06', 'reason' => 'Expo Monterrey']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $prove->id, 'amount_cents' => 1_200_00]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $prove->id, 'amount_cents' => 500_00, 'status' => LineStatus::Rejected, 'rejection_reason' => 'No se lee.']);
    ExpenseLine::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $prove->id, 'amount_cents' => 2_000_00]);
    $overdue = expensePortalRequest($this->ana, ['status' => RequestStatus::Released, 'approver_employee_id' => null, 'released_cents' => 1_000_00, 'released_at' => '2026-10-20 18:00:00', 'proof_due_on' => '2026-10-30', 'overdue_at' => '2026-10-31 12:00:00']);
    $fix = expensePortalRequest($this->ana, ['kind' => 'reimbursement', 'status' => RequestStatus::InReview, 'approver_employee_id' => null]);
    ExpenseLine::factory()->actual()->count(2)->create(['tenant_id' => $this->tenant->id, 'request_id' => $fix->id, 'status' => LineStatus::Rejected, 'rejection_reason' => 'No es de la empresa.']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $fix->id, 'status' => LineStatus::Accepted]);
    $return = expensePortalRequest($this->ana, ['status' => RequestStatus::Approved, 'approver_employee_id' => null, 'released_cents' => 4_000_00, 'released_at' => '2026-10-20 18:00:00']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $return->id, 'amount_cents' => 3_500_00, 'accepted_cents' => 3_200_00, 'status' => LineStatus::Accepted]);
    // Not theirs to act on: one with accounting reviewing what is still pending, a reimbursement to pay, someone else's.
    $reviewing = expensePortalRequest($this->ana, ['kind' => 'reimbursement', 'status' => RequestStatus::InReview, 'approver_employee_id' => null]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $reviewing->id, 'status' => LineStatus::Rejected, 'rejection_reason' => 'No se lee.']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $reviewing->id]);
    expensePortalRequest($this->ana, ['kind' => 'reimbursement', 'status' => RequestStatus::Approved, 'approver_employee_id' => null]);
    expensePortalRequest($this->ana);
    expensePortalRequest($this->boss, ['status' => RequestStatus::Released, 'approver_employee_id' => null, 'released_cents' => 1_000_00, 'released_at' => '2026-10-20 18:00:00', 'proof_due_on' => '2026-11-25']);

    $this->get(route('portal.expenses.show', $this->slug))
        ->assertInertia(fn (Assert $page) => $page
            ->has('attention', 4)
            ->where('attention.0', ['id' => $overdue->id, 'kind' => 'overdue', 'reason' => 'Visita a la planta de Monterrey', 'startsOn' => '2026-11-09', 'endsOn' => '2026-11-11', 'released' => '1000.00', 'proven' => '0.00', 'proofDueOn' => '2026-10-30', 'rejected' => 0, 'owed' => null])
            ->where('attention.1', ['id' => $prove->id, 'kind' => 'prove', 'reason' => 'Expo Monterrey', 'startsOn' => '2026-11-09', 'endsOn' => '2026-11-11', 'released' => '3000.00', 'proven' => '1200.00', 'proofDueOn' => '2026-11-06', 'rejected' => 1, 'owed' => null])
            ->where('attention.2.id', $fix->id)->where('attention.2.kind', 'fix')->where('attention.2.rejected', 2)
            // What is left over is what was given less what was accepted of it, as accounting closes it.
            ->where('attention.3.id', $return->id)->where('attention.3.kind', 'return')->where('attention.3.owed', '800.00'));
});

it('puts the advance due sooner first, and owes nothing when what was accepted covers what was given', function (): void {
    $later = expensePortalRequest($this->ana, ['status' => RequestStatus::Released, 'approver_employee_id' => null, 'released_cents' => 1_000_00, 'released_at' => '2026-10-20 18:00:00', 'proof_due_on' => '2026-11-20']);
    $sooner = expensePortalRequest($this->ana, ['status' => RequestStatus::Released, 'approver_employee_id' => null, 'released_cents' => 1_000_00, 'released_at' => '2026-10-20 18:00:00', 'proof_due_on' => '2026-11-10']);
    $covered = expensePortalRequest($this->ana, ['status' => RequestStatus::Approved, 'approver_employee_id' => null, 'released_cents' => 1_000_00, 'released_at' => '2026-10-20 18:00:00']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $covered->id, 'amount_cents' => 1_200_00, 'status' => LineStatus::Accepted]);

    $this->get(route('portal.expenses.show', $this->slug))
        ->assertInertia(fn (Assert $page) => $page
            ->where('attention.0.id', $sooner->id)
            ->where('attention.1.id', $later->id)
            ->where('attention.2.id', $covered->id)->where('attention.2.owed', '0.00'));
});

it('never counts what the company paid as proven of the advance, nor against what is owed of it (C-27)', function (): void {
    $prove = expensePortalRequest($this->ana, ['status' => RequestStatus::Released, 'approver_employee_id' => null, 'released_cents' => 3_000_00, 'released_at' => '2026-10-20 18:00:00', 'proof_due_on' => '2026-11-06']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $prove->id, 'amount_cents' => 1_200_00]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $prove->id, 'amount_cents' => 700_00, 'paid_with' => 'company_card']);
    // Rejected, it is still to fix, whoever paid it.
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $prove->id, 'amount_cents' => 300_00, 'paid_with' => 'company_wallet', 'status' => LineStatus::Rejected, 'rejection_reason' => 'No se lee.']);
    $return = expensePortalRequest($this->ana, ['status' => RequestStatus::Approved, 'approver_employee_id' => null, 'released_cents' => 1_000_00, 'released_at' => '2026-10-20 18:00:00']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $return->id, 'amount_cents' => 600_00, 'status' => LineStatus::Accepted]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $return->id, 'amount_cents' => 900_00, 'status' => LineStatus::Accepted, 'paid_with' => 'company_wallet']);

    $this->get(route('portal.expenses.show', $this->slug))
        ->assertInertia(fn (Assert $page) => $page
            ->where('attention.0.id', $prove->id)->where('attention.0.proven', '1200.00')->where('attention.0.rejected', 1)
            ->where('attention.1.id', $return->id)->where('attention.1.owed', '400.00'));
});

it('puts at most five things first, and nothing when nothing waits on the person', function (): void {
    expensePortalRequest($this->ana);
    $this->get(route('portal.expenses.show', $this->slug))->assertInertia(fn (Assert $page) => $page->where('attention', []));

    foreach (range(1, 6) as $ignored) {
        expensePortalRequest($this->ana, ['status' => RequestStatus::Released, 'approver_employee_id' => null, 'released_cents' => 1_000_00, 'released_at' => '2026-10-20 18:00:00', 'proof_due_on' => '2026-11-25']);
    }

    $this->get(route('portal.expenses.show', $this->slug))->assertInertia(fn (Assert $page) => $page->has('attention', 5));
});

it('lists the requests ten at a time', function (): void {
    foreach (range(1, 11) as $day) {
        expensePortalRequest($this->ana, ['created_at' => CarbonImmutable::parse('2026-10-01 18:00:00')->addDays($day)]);
    }

    $this->get(route('portal.expenses.show', $this->slug))
        ->assertInertia(fn (Assert $page) => $page->has('requests.data', 10)->where('requests.total', 11));
});

it('shows a request of the person with its lines and who has it', function (): void {
    $project = ExpenseProject::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Cliente Norte']);
    $request = expensePortalRequest($this->ana, ['project_id' => $project->id, 'reason' => 'Visita a la planta de Monterrey']);
    $line = ExpenseLine::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->hotel->id, 'amount_cents' => 3_000_00, 'exceeds_policy' => true]);

    $this->get(route('portal.expenses.requests.show', [$this->slug, $request->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('expenses/portal-request')
            ->where('request', [
                'id' => $request->id,
                'kind' => 'advance',
                'kindLabel' => 'Anticipo',
                'status' => 'awaiting_manager',
                'statusLabel' => 'Con su jefe',
                'reason' => 'Visita a la planta de Monterrey',
                'project' => 'Cliente Norte',
                'startsOn' => '2026-11-09',
                'endsOn' => '2026-11-11',
                'amount' => '4200.00',
                'approver' => 'Beto Ruiz',
                'returned' => null,
                'released' => null,
                'proofDueOn' => null,
                'overdue' => false,
                'askedOn' => '2026-11-02',
                'escalationDays' => 3,
            ])
            ->where('lines', [['id' => $line->id, 'phase' => 'estimate', 'status' => 'pending', 'rejectionReason' => null, 'category' => 'Hospedaje', 'amount' => '3000.00', 'accepted' => null, 'exceedsPolicy' => true, 'spentOn' => null, 'description' => null, 'overrunReason' => null, 'receipts' => [], 'deductible' => false, 'paidWith' => 'own', 'sat' => null, 'invoiceTotal' => null, 'invoice' => null]]));
});

it('shows the person what the SAT said of the invoice of a line and what was read of it', function (): void {
    $request = expensePortalRequest($this->ana, ['kind' => 'reimbursement', 'status' => RequestStatus::InReview, 'approver_employee_id' => null]);
    $line = ExpenseLine::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->hotel->id, 'amount_cents' => 8_000_00, 'issuer_name' => 'HOTEL DE PRUEBA', 'sat_status' => SatStatus::Valid]);

    $this->get(route('portal.expenses.requests.show', [$this->slug, $request->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('lines.0.sat', 'valid')
            ->where('lines.0.invoiceTotal', '10403.20')
            ->where('lines.0.invoice', ['issuer' => 'HOTEL DE PRUEBA', 'rfc' => 'AAA010101AAA', 'uuid' => '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B', 'total' => '10403.20']));
});

it('tells the person what was given of their advance, the day to prove it, and when it went past that day', function (array $attributes, array $expected): void {
    $request = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'amount_cents' => 4_200_00, 'released_cents' => 3_000_00, ...$attributes]);

    $this->get(route('portal.expenses.requests.show', [$this->slug, $request->id]))
        ->assertInertia(fn (Assert $page) => $page->where('request.released', '3000.00')->where('request.proofDueOn', '2026-11-25')->where('request.overdue', $expected['overdue'])->where('request.statusLabel', $expected['label']));
})->with([
    'given' => [[], ['overdue' => false, 'label' => 'Entregado']],
    'overdue' => [['overdue_at' => '2026-11-26 12:00:00'], ['overdue' => true, 'label' => 'Vencido']],
    'overdue and resolved' => [['overdue_at' => '2026-11-26 12:00:00', 'overdue_resolution' => 'payroll'], ['overdue' => false, 'label' => 'Entregado']],
]);

it('tells the person when they asked and, while a manager has it, the business days of the rule before it goes on', function (): void {
    ExpenseSetting::factory()->create(['tenant_id' => $this->tenant->id, 'escalation_business_days' => 2]);
    $waiting = expensePortalRequest($this->ana, ['created_at' => '2026-10-30 05:00:00']);
    $accounting = expensePortalRequest($this->ana, ['status' => RequestStatus::AwaitingAccounting, 'approver_employee_id' => null]);

    $this->get(route('portal.expenses.requests.show', [$this->slug, $waiting->id]))
        ->assertInertia(fn (Assert $page) => $page->where('request.askedOn', '2026-10-29')->where('request.escalationDays', 2));
    $this->get(route('portal.expenses.requests.show', [$this->slug, $accounting->id]))
        ->assertInertia(fn (Assert $page) => $page->where('request.escalationDays', null));
});

it('tells the person proving an advance the most their policy takes of a receipt without invoice, and nothing otherwise', function (): void {
    $advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $reviewed = ExpenseRequest::factory()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $show = fn (ExpenseRequest $request) => $this->get(route('portal.expenses.requests.show', [$this->slug, $request->id]));

    $show($advance)->assertInertia(fn (Assert $page) => $page->where('noInvoice', null));

    $policy = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 1_500_00]);

    $show($advance)->assertInertia(fn (Assert $page) => $page->where('noInvoice', ['perExpense' => '1500.00', 'perRequest' => null, 'left' => null]));
    $show($reviewed)->assertInertia(fn (Assert $page) => $page->where('noInvoice', null));

    // With a cap per request: what is left of it, counting what the advance already has without invoice (C-17).
    $policy->update(['no_invoice_request_cap_cents' => 2_000_00]);
    $line = ['tenant_id' => $this->tenant->id, 'request_id' => $advance->id];
    ExpenseLine::factory()->actual()->create([...$line, 'amount_cents' => 640_00, 'photo_path' => 'receipts/taxi.jpg']);
    ExpenseLine::factory()->actual()->create([...$line, 'amount_cents' => 900_00, 'photo_path' => 'receipts/x.jpg', 'status' => LineStatus::Rejected, 'rejection_reason' => 'No se lee.']);
    ExpenseLine::factory()->invoiced('7a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d')->create([...$line, 'amount_cents' => 900_00]);
    // Nor what still waits for its receipt: nobody knows yet whether an invoice comes.
    ExpenseLine::factory()->actual()->create([...$line, 'amount_cents' => 700_00]);

    $show($advance)->assertInertia(fn (Assert $page) => $page->where('noInvoice', ['perExpense' => '1500.00', 'perRequest' => '2000.00', 'left' => '1360.00']));

    // And the cap of each category, to ask why as soon as an expense goes past it.
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $policy->id, 'category_id' => $this->hotel->id, 'max_cents' => 2_500_50]);
    $show($advance)->assertInertia(fn (Assert $page) => $page->where('caps', [$this->hotel->id => '2500.50']));
    $show($reviewed)->assertInertia(fn (Assert $page) => $page->where('caps', []));

    // Past it, nothing is left: never below zero.
    ExpenseLine::factory()->actual()->create([...$line, 'amount_cents' => 1_500_00, 'photo_path' => 'receipts/y.jpg']);
    $policy->update(['no_invoice_cap_cents' => null]);

    $show($advance)->assertInertia(fn (Assert $page) => $page->where('noInvoice', ['perExpense' => null, 'perRequest' => '2000.00', 'left' => '0.00']));
});

it('says no manager has a request that went on to accounting', function (): void {
    $request = expensePortalRequest($this->ana, ['status' => RequestStatus::AwaitingAccounting, 'approver_employee_id' => null]);

    $this->get(route('portal.expenses.requests.show', [$this->slug, $request->id]))
        ->assertInertia(fn (Assert $page) => $page->where('request.approver', null)->where('request.statusLabel', 'Con contabilidad'));
});

it('answers 404 to a request of someone else, of the company or of another one', function (Closure $request): void {
    $this->get(route('portal.expenses.requests.show', [$this->slug, $request()->id]))->assertNotFound();
})->with([
    'a peer' => [fn () => expensePortalRequest(test()->boss)],
    'another company' => [fn () => ExpenseRequest::factory()->create()],
]);

// Final ruling #1: a center with Gastos off (or a person moved to one) blocks only asking for something new; what the person
// already asked for stays theirs to see and finish.
it('keeps what a person whose center has Gastos off asked for, and only refuses a new request with a 404', function (): void {
    $plant = WorkCenter::factory()->for($this->tenant)->create();
    $carlos = Employee::factory()->reportingTo($this->boss)->create(['work_center_id' => $plant->id]);
    $mine = expensePortalRequest($carlos);
    asPerson($carlos->id);

    $this->get(route('portal.expenses.show', $this->slug))
        ->assertInertia(fn (Assert $page) => $page->component('expenses/portal')->where('canAsk', false)->where('requests.data.0.id', $mine->id));
    $this->get(route('portal.expenses.requests.show', [$this->slug, $mine->id]))
        ->assertInertia(fn (Assert $page) => $page->component('expenses/portal-request')->where('request.id', $mine->id));
    $this->post(route('portal.expenses.requests.store', $this->slug), expenseAdvanceForm())->assertNotFound();

    expect(ExpenseRequest::query()->count())->toBe(1);
});

it('offers asking for a new request where the person\'s center has Gastos on', function (): void {
    $this->get(route('portal.expenses.show', $this->slug))->assertInertia(fn (Assert $page) => $page->where('canAsk', true));
});

it('answers 404 to the pages of a company without Gastos', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));

    $this->get(route('portal.expenses.show', $this->slug))->assertNotFound();
});

it('takes an advance only after a recent proof that it is the person', function (): void {
    enteredAs($this->ana->id, EntryVia::Key);
    $this->travel(5)->minutes();
    $page = route('portal.expenses.show', $this->slug);

    $this->from($page)->post(route('portal.expenses.requests.store', $this->slug), expenseAdvanceForm())->assertRedirect($page)->assertInertiaFlash('proofRequired.mode', 'code');
    expect(ExpenseRequest::query()->count())->toBe(0);

    resolve(WorkerSessionStore::class)->prove();
    $this->from($page)->post(route('portal.expenses.requests.store', $this->slug), expenseAdvanceForm())->assertRedirect($page)->assertSessionHasNoErrors();
    expect(ExpenseRequest::query()->count())->toBe(1);
});

it('sends an advance with its lines in pesos and tells the person it went to their manager', function (): void {
    $project = ExpenseProject::factory()->create(['tenant_id' => $this->tenant->id]);

    $this->post(route('portal.expenses.requests.store', $this->slug), expenseAdvanceForm(['project_id' => $project->id]))
        ->assertRedirect(route('portal.expenses.show', $this->slug))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Enviamos su solicitud. Le avisaremos cuando la respondan.');

    $request = ExpenseRequest::query()->sole();
    expect($request->only(['employee_id', 'project_id', 'amount_cents', 'approver_employee_id']))->toBe(['employee_id' => $this->ana->id, 'project_id' => $project->id, 'amount_cents' => 4_200_50, 'approver_employee_id' => $this->boss->id])
        ->and(ExpenseLine::query()->orderBy('amount_cents')->pluck('amount_cents')->all())->toBe([1_200_50, 3_000_00]);
    Queue::assertPushed(ExpenseToApprove::class);
});

it('takes who asks, the company, the state, the total and the levels from the server, never from what was sent', function (): void {
    $other = Tenant::factory()->create();

    $this->post(route('portal.expenses.requests.store', $this->slug), expenseAdvanceForm([
        'employee_id' => $this->boss->id,
        'tenant_id' => $other->id,
        'status' => 'approved',
        'amount_cents' => 1,
        'required_levels' => 6,
    ]))->assertSessionHasNoErrors();

    expect(ExpenseRequest::query()->sole()->only(['employee_id', 'tenant_id', 'status', 'amount_cents', 'required_levels']))->toBe([
        'employee_id' => $this->ana->id,
        'tenant_id' => $this->tenant->id,
        'status' => RequestStatus::AwaitingManager,
        'amount_cents' => 4_200_50,
        'required_levels' => 1,
    ]);
});

it('marks a line above its cap and still sends the request', function (): void {
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $policy->id, 'category_id' => $this->hotel->id, 'max_cents' => 2_500_00]);

    $form = expenseAdvanceForm();
    $this->post(route('portal.expenses.requests.store', $this->slug), $form)->assertSessionHasErrors(['lines.0.overrun_reason' => 'Este gasto pasa de lo que permite su política. Cuéntenos por qué se pasó.']);

    $form['lines'][0]['overrun_reason'] = 'Es temporada alta.';
    $this->post(route('portal.expenses.requests.store', $this->slug), $form)->assertSessionHasNoErrors();

    expect(ExpenseLine::query()->where('category_id', $this->hotel->id)->sole()->only(['exceeds_policy', 'overrun_reason']))->toBe(['exceeds_policy' => true, 'overrun_reason' => 'Es temporada alta.']);
});

it('says in usted what is wrong with what was sent, and writes nothing', function (Closure $with, string $field, string $message): void {
    $this->post(route('portal.expenses.requests.store', $this->slug), expenseAdvanceForm($with()))->assertSessionHasErrors([$field => $message]);

    expect(ExpenseRequest::query()->count())->toBe(0);
})->with([
    'a short reason' => [fn (): array => ['reason' => 'Viaj'], 'reason', 'El campo motivo debe tener al menos 5 caracteres.'],
    'no lines' => [fn (): array => ['lines' => []], 'lines', 'Agregue al menos un concepto con su monto.'],
    'a line of zero' => [fn (): array => ['lines' => [['category_id' => test()->hotel->id, 'amount' => '0']]], 'lines.0.amount', 'Escriba un monto mayor a cero, en pesos, como 1500.50.'],
    'a line that is no amount' => [fn (): array => ['lines' => [['category_id' => test()->hotel->id, 'amount' => 'mil']]], 'lines.0.amount', 'Escriba un monto mayor a cero, en pesos, como 1500.50.'],
    'the last day before the first' => [fn (): array => ['ends_on' => '2026-11-08'], 'ends_on', 'El campo fecha de fin debe ser una fecha posterior o igual a fecha de inicio.'],
    'a kind that is neither' => [fn (): array => ['kind' => 'loan'], 'kind', 'El tipo de solicitud seleccionado no es válido.'],
]);

it('says why a request cannot be made in words of its own', function (Closure $setup, string $field, string $message): void {
    $with = $setup();

    $this->post(route('portal.expenses.requests.store', $this->slug), expenseAdvanceForm($with))->assertSessionHasErrors([$field => $message]);
})->with([
    'an open advance with the block on' => [function (): array {
        ExpenseSetting::factory()->create(['tenant_id' => test()->tenant->id, 'block_open_advances' => true]);
        expensePortalRequest(test()->ana, ['status' => RequestStatus::Released, 'approver_employee_id' => null, 'released_cents' => 4_200_00, 'released_at' => now(), 'proof_due_on' => '2026-11-20']);

        return [];
    }, 'kind', 'Tiene un anticipo abierto: en aprobación, sin comprobar o por devolver. Resuélvalo antes de pedir otro.'],
    'an archived category' => [fn (): array => ['lines' => [['category_id' => ExpenseCategory::factory()->archived()->create(['tenant_id' => test()->tenant->id])->id, 'amount' => '100']]], 'lines', 'Uno de los conceptos ya no está disponible. Elija otro.'],
    'a project of another company' => [fn (): array => ['project_id' => ExpenseProject::factory()->create()->id], 'project_id', 'Ese proyecto ya no está disponible. Elija otro.'],
]);

it('sends a reimbursement with the receipt of each line, kept on the private disk', function (): void {
    $this->post(route('portal.expenses.requests.store', $this->slug), expenseReimbursementForm())
        ->assertRedirect(route('portal.expenses.show', $this->slug))
        ->assertSessionHasNoErrors();

    $request = ExpenseRequest::query()->sole();
    $lines = ExpenseLine::query()->orderByDesc('amount_cents')->get();
    expect($request->kind->value)->toBe('reimbursement')
        ->and($request->amount_cents)->toBe(3_350_00)
        ->and($lines->map(fn (ExpenseLine $line): array => [$line->spent_on?->toDateString(), $line->description, $line->pdf_path !== null, $line->photo_path !== null, $line->deductible])->all())->toBe([
            ['2026-10-28', 'Dos noches', true, false, false],
            ['2026-10-29', null, false, true, false],
        ])
        ->and(Storage::disk(config()->string('filesystems.expense_files'))->allFiles())->toHaveCount(2);
});

it('logs a reimbursement sent with the old form of a page kept open, by its ids only, and never an advance', function (): void {
    Log::spy();

    $this->post(route('portal.expenses.requests.store', $this->slug), expenseReimbursementForm())->assertSessionHasNoErrors();

    $request = ExpenseRequest::query()->sole();
    Log::shouldHaveReceived('info')->with('expenses.legacy_reimbursement', ['request_id' => $request->id, 'employee_id' => $this->ana->id])->once();

    $this->post(route('portal.expenses.requests.store', $this->slug), expenseAdvanceForm())->assertSessionHasNoErrors();

    Log::shouldHaveReceived('info')->with('expenses.legacy_reimbursement', Mockery::any())->once();
});

it('says in usted what is wrong with a line of a reimbursement, and keeps nothing', function (Closure $with, string $field, string $message): void {
    $form = expenseReimbursementForm($with());

    $this->post(route('portal.expenses.requests.store', $this->slug), $form)->assertSessionHasErrors([$field => $message]);

    expect(ExpenseRequest::query()->count())->toBe(0)
        ->and(Storage::disk(config()->string('filesystems.expense_files'))->allFiles())->toBe([]);
})->with([
    'no receipt' => [fn (): array => ['receipt_1' => null], 'receipt_1', 'Cada gasto necesita su comprobante.'],
    'a text instead of a file' => [fn (): array => ['receipt_1' => 'ticket.jpg'], 'receipt_1', 'Cada gasto necesita su comprobante.'],
    'no day' => [fn (): array => ['lines' => [expenseReimbursementForm()['lines'][0], [...expenseReimbursementForm()['lines'][1], 'spent_on' => '']]], 'lines.1.spent_on', 'Escriba el día del gasto.'],
    'a text named .jpg' => [fn (): array => ['receipt_1' => UploadedFile::fake()->createWithContent('ticket.jpg', 'texto plano')], 'receipt_1', 'El comprobante debe ser una foto JPG o PNG, o un PDF.'],
    'heavier than a PDF may be' => [fn (): array => ['receipt_1' => UploadedFile::fake()->create('ticket.pdf', config()->integer('expenses.max_document_kb') + 1, 'application/pdf')], 'receipt_1', 'El comprobante debe pesar menos de 8 MB si es foto, o de 20 MB si es PDF.'],
]);

it('takes the lines only as a list, so each receipt is of the line of its number', function (): void {
    $form = expenseReimbursementForm();
    $form['lines'] = [1 => $form['lines'][0], 0 => $form['lines'][1]];

    $this->post(route('portal.expenses.requests.store', $this->slug), $form)->assertSessionHasErrors('lines');

    expect(ExpenseRequest::query()->count())->toBe(0);
});

it('says a photo heavier than its limit on its own line', function (): void {
    config(['expenses.max_photo_kb' => 0]);

    $this->post(route('portal.expenses.requests.store', $this->slug), expenseReimbursementForm())
        ->assertSessionHasErrors(['receipt_1' => 'El comprobante debe pesar menos de 0 MB si es foto, o de 20 MB si es PDF.']);
});

it('shows each line of a reimbursement with its day and what proves it, never where its files are', function (): void {
    $this->post(route('portal.expenses.requests.store', $this->slug), expenseReimbursementForm())->assertSessionHasNoErrors();
    $request = ExpenseRequest::query()->sole();

    $this->get(route('portal.expenses.requests.show', [$this->slug, $request->id]))
        ->assertOk()
        ->assertDontSee('receipts/')
        ->assertInertia(fn (Assert $page) => $page
            ->where('lines.0.receipts', ['pdf'])->where('lines.0.spentOn', '2026-10-28')->where('lines.0.description', 'Dos noches')->where('lines.0.deductible', false)
            ->where('lines.1.receipts', ['photo'])->where('lines.1.description', null));
});

/**
 * The reimbursement of the hotel with its invoice (the XML and its PDF) to Acme, XAXX010101000, and its category left for
 * the invoice to say, beside the taxi with its photo.
 *
 * @param  array<string, mixed>  $with
 * @return array<string, mixed>
 */
function expenseInvoicedForm(array $with = []): array
{
    test()->tenant->forceFill(['rfc' => 'XAXX010101000'])->save();
    $form = expenseReimbursementForm();
    $form['lines'][0]['category_id'] = '';

    return [...$form, 'invoice_0' => expenseInvoiceUpload(expenseInvoice()), ...$with];
}

function expenseInvoiceUpload(string $path): UploadedFile
{
    return new UploadedFile($path, 'factura.xml', 'text/xml', null, true);
}

it('sends a reimbursement with an invoice, deductible, in the category its SAT key says when it was left empty', function (): void {
    $this->hotel->forceFill(['sat_prefixes' => ['9011']])->save();

    $this->post(route('portal.expenses.requests.store', $this->slug), expenseInvoicedForm())->assertSessionHasNoErrors();

    $hotel = ExpenseLine::query()->where('amount_cents', 3_000_00)->sole();
    expect($hotel->category_id)->toBe($this->hotel->id)
        ->and($hotel->deductible)->toBeTrue()
        ->and([$hotel->xml_path !== null, $hotel->pdf_path !== null, $hotel->photo_path])->toBe([true, true, null])
        ->and(Storage::disk(config()->string('filesystems.expense_files'))->allFiles())->toHaveCount(3);

    $this->get(route('portal.expenses.requests.show', [$this->slug, $hotel->request_id]))
        ->assertDontSee('receipts/')
        ->assertInertia(fn (Assert $page) => $page->where('lines.0.receipts', ['xml', 'pdf'])->where('lines.0.deductible', true));
});

it('says in usted what is wrong with an invoice or a line, on its own line, and keeps nothing', function (Closure $with, string $field, string $message): void {
    $this->hotel->forceFill(['sat_prefixes' => ['9011']])->save();
    // Every category knows its keys: no catch-all takes an invoice nobody knows (C-18).
    $this->meals->forceFill(['sat_prefixes' => ['9010']])->save();
    $form = expenseInvoicedForm($with());
    $before = ExpenseRequest::query()->count();

    $this->post(route('portal.expenses.requests.store', $this->slug), $form)->assertSessionHasErrors([$field => $message]);

    expect(ExpenseRequest::query()->count())->toBe($before)
        ->and(Storage::disk(config()->string('filesystems.expense_files'))->allFiles())->toBe([]);
})->with([
    'an invoice to another company' => [fn (): array => ['invoice_0' => expenseInvoiceUpload(expenseInvoice(['XAXX010101000' => 'BBB010101BBB']))], 'invoice_0', 'La factura no está a nombre de la empresa.'],
    'an invoice in dollars' => [fn (): array => ['invoice_0' => expenseInvoiceUpload(expenseInvoice(['Moneda="MXN"' => 'Moneda="USD"']))], 'invoice_0', 'La factura debe estar en pesos (MXN).'],
    'an invoice used before' => [function (): array {
        ExpenseLine::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => test()->tenant->id, 'request_id' => expensePortalRequest(test()->ana)->id]);

        return [];
    }, 'invoice_0', 'Esta factura ya se usó.'],
    'the same invoice on two lines' => [fn (): array => ['invoice_1' => expenseInvoiceUpload(expenseInvoice()), 'receipt_1' => null], 'invoice_1', 'Esta factura ya se usó.'],
    'an invoice the person keeps to ask for later' => [function (): array {
        ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'category_id' => test()->hotel->id]);

        return [];
    }, 'invoice_0', 'Esta factura ya está en sus gastos por enviar.'],
    'an invoice someone else keeps to ask for later' => [function (): array {
        ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->boss->id, 'category_id' => test()->hotel->id]);

        return [];
    }, 'invoice_0', 'Esta factura ya está en los gastos por enviar de otra persona.'],
    'a ticket someone keeps to ask for later' => [function (): array {
        ExpenseDraft::factory()->ticket(hash_file('sha256', __DIR__.'/../../Fixtures/photo.jpg') ?: '')->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->boss->id, 'category_id' => test()->hotel->id]);

        return [];
    }, 'receipt_1', 'Este comprobante ya se presentó en otro gasto.'],
    'a line above the total of its invoice' => [fn (): array => ['lines' => [[...expenseReimbursementForm()['lines'][0], 'category_id' => '', 'amount' => '10403.21'], expenseReimbursementForm()['lines'][1]]], 'invoice_0', 'El monto de este gasto pasa del total de la factura.'],
    'an XML heavier than an invoice may be' => [fn (): array => ['invoice_0' => UploadedFile::fake()->create('factura.xml', config()->integer('expenses.max_xml_kb') + 1, 'text/xml')], 'invoice_0', 'El archivo pasa de 1 MB.'],
    'no category and an invoice of keys the company has none for' => [fn (): array => ['invoice_0' => expenseInvoiceUpload(expenseInvoice(['90111800' => '80141600', '90101501' => '80141601']))], 'lines.0.category_id', 'No encontramos la categoría en la factura. Elíjala.'],
    'no category and no invoice' => [fn (): array => ['invoice_0' => null], 'lines.0.category_id', 'Elija la categoría de este concepto.'],
    'a day after today' => [fn (): array => ['lines' => [expenseInvoicedForm()['lines'][0], [...expenseReimbursementForm()['lines'][1], 'spent_on' => '2026-11-03']]], 'lines.1.spent_on', 'El día del gasto no puede ser después de hoy.'],
]);

it('names the receipt and the invoice of a line in its messages', function (): void {
    $errors = validator(['receipt_0' => 'x', 'invoice_0' => 'x'], ['receipt_0' => 'integer', 'invoice_0' => 'integer'])->errors();

    expect($errors->first('receipt_0'))->toContain('comprobante')
        ->and($errors->first('invoice_0'))->toContain('factura (XML)');
});

it('offers Mis gastos in the start of a person whose center has it, after the vacations', function (): void {
    $section = resolve(ExpensesWorkerSection::class);
    $plant = WorkCenter::factory()->for($this->tenant)->create();
    $carlos = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $plant->id]);

    $link = $section->for(new WorkerIdentity($this->tenant->id, $this->ana->id, 'Acme', 'Ana Solís'));
    expect($link?->key)->toBe('expenses')
        ->and($link?->label)->toBe('Mis gastos')
        ->and($link?->href)->toBe(route('portal.expenses.show', $this->tenant->slug))
        ->and($section->for(new WorkerIdentity($this->tenant->id, $carlos->id, 'Acme', 'Carlos')))->toBeNull();

    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));
    expect($section->for(new WorkerIdentity($this->tenant->id, $this->ana->id, 'Acme', 'Ana Solís')))->toBeNull();
});

it('still offers Mis gastos where the center has it off while the person has a request not resolved', function (RequestStatus $status, bool $offered): void {
    $plant = WorkCenter::factory()->for($this->tenant)->create();
    $carlos = Employee::factory()->reportingTo($this->boss)->create(['work_center_id' => $plant->id]);
    ExpenseRequest::factory()->status($status)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $carlos->id, 'approver_employee_id' => $this->boss->id]);

    $link = resolve(ExpensesWorkerSection::class)->for(new WorkerIdentity($this->tenant->id, $carlos->id, 'Acme', 'Carlos'));

    expect($link?->href)->toBe($offered ? route('portal.expenses.show', $this->tenant->slug) : null);
})->with([
    'waiting for its manager' => [RequestStatus::AwaitingManager, true],
    'waiting for accounting' => [RequestStatus::AwaitingAccounting, true],
    'released' => [RequestStatus::Released, true],
    'in review' => [RequestStatus::InReview, true],
    'to return or to pay' => [RequestStatus::Approved, true],
    'settled' => [RequestStatus::Settled, false],
    'rejected' => [RequestStatus::Rejected, false],
    'cancelled' => [RequestStatus::Cancelled, false],
]);

it('still offers Mis gastos where the center has it off while the person keeps expenses to ask for later', function (bool $keeps): void {
    $plant = WorkCenter::factory()->for($this->tenant)->create();
    $carlos = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $plant->id]);
    ExpenseDraft::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $keeps ? $carlos->id : $this->ana->id, 'category_id' => ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id])->id]);

    $link = resolve(ExpensesWorkerSection::class)->for(new WorkerIdentity($this->tenant->id, $carlos->id, 'Acme', 'Carlos'));

    expect($link?->href)->toBe($keeps ? route('portal.expenses.show', $this->tenant->slug) : null);
})->with(['keeping one' => true, 'keeping none' => false]);

/** «Mis gastos» in the start of Ana, as the app's «Pendientes» reads it. */
function anaExpensesSection(): ?App\Modules\WorkerAccess\Data\WorkerSectionLink
{
    return resolve(ExpensesWorkerSection::class)->for(new WorkerIdentity(test()->tenant->id, test()->ana->id, 'Acme', 'Ana Solís'));
}

it('tells «Pendientes» what waits on the person: the expenses kept without their receipt, the advances to prove and their team', function (): void {
    // Kept without a receipt: the newest spent first.
    ExpenseDraft::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'category_id' => $this->meals->id, 'amount_cents' => 120_00, 'spent_on' => '2026-10-28']);
    ExpenseDraft::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'category_id' => $this->hotel->id, 'amount_cents' => 250_00, 'spent_on' => '2026-10-30']);
    // With its receipt, or somebody else's: not waiting on her.
    ExpenseDraft::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'category_id' => $this->meals->id, 'amount_cents' => 999_00, 'spent_on' => '2026-10-31', 'photo_path' => 'receipts/ticket.jpg']);
    ExpenseDraft::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->boss->id, 'category_id' => $this->meals->id, 'amount_cents' => 999_00, 'spent_on' => '2026-10-31']);
    $advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'reason' => 'Visita a la planta de Monterrey', 'released_cents' => 2_000_00]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'amount_cents' => 350_00, 'photo_path' => 'receipts/t.jpg']);
    $carlos = Employee::factory()->reportingTo($this->ana)->create(['work_center_id' => $this->office->id]);
    expensePortalRequest($carlos, ['approver_employee_id' => $this->ana->id]);

    $link = anaExpensesSection();

    expect($link?->pending)->toBe(4)
        ->and($link?->detail)->toBe([
            'missingReceipts' => 2,
            'missingTotal' => '370.00',
            'missingFirst' => ['category' => 'Hospedaje', 'amount' => '250.00'],
            'advances' => [['id' => $advance->id, 'reason' => 'Visita a la planta de Monterrey', 'left' => '1650.00']],
            'teamWaiting' => 1,
            'teamUrl' => route('portal.expenses.team.show', $this->tenant->slug),
        ]);
});

it('tells «Pendientes» nothing waits on the person when nothing does', function (): void {
    $link = anaExpensesSection();

    expect($link?->pending)->toBeNull()
        ->and($link?->detail)->toBe(['missingReceipts' => 0, 'missingTotal' => '0.00', 'missingFirst' => null, 'advances' => [], 'teamWaiting' => 0, 'teamUrl' => route('portal.expenses.team.show', $this->tenant->slug)]);
});

it('tells «Pendientes» only what of the team waits where the person\'s center has Gastos off: what is theirs is frozen', function (): void {
    ExpenseCenter::query()->delete();
    ExpenseDraft::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'category_id' => $this->meals->id]);
    ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $carlos = Employee::factory()->reportingTo($this->ana)->create(['work_center_id' => $this->office->id]);
    expensePortalRequest($carlos, ['approver_employee_id' => $this->ana->id]);

    $link = anaExpensesSection();

    expect($link?->label)->toBe('Mis gastos')
        ->and($link?->pending)->toBe(1)
        ->and($link?->detail)->toMatchArray(['missingReceipts' => 0, 'missingTotal' => '0.00', 'missingFirst' => null, 'advances' => [], 'teamWaiting' => 1]);
});

it('tells «Pendientes» of a manager whose center has Gastos off where their team\'s wait, to open it on the web', function (): void {
    $beto = new WorkerIdentity($this->tenant->id, $this->boss->id, 'Acme', 'Beto Ruiz');
    $plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->boss->forceFill(['work_center_id' => $plant->id])->save();
    expensePortalRequest($this->ana);

    $link = resolve(ExpensesWorkerSection::class)->for($beto);

    expect($link?->label)->toBe('Gastos de mi equipo')
        ->and($link?->pending)->toBe(1)
        ->and($link?->detail)->toBe(['missingReceipts' => 0, 'missingTotal' => '0.00', 'missingFirst' => null, 'advances' => [], 'teamWaiting' => 1, 'teamUrl' => route('portal.expenses.team.show', $this->tenant->slug)]);
});
