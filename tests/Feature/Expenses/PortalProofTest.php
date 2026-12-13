<?php

declare(strict_types=1);

use App\Modules\Expenses\Actions\AddProofLine;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\PaidWith;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Http\Controllers\PortalProofController;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpensePolicyCap;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

mutates(PortalProofController::class, AddProofLine::class);

// What the person does with their request from their portal once it was answered (diseño §5.1 and §5.4): proving the
// advance whose money was given, replacing or taking out a receipt accounting rejected, and cancelling.

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'rfc' => 'XAXX010101000']));
    // Friday 20 November 2026, noon in Mexico City.
    $this->travelTo('2026-11-20 18:00:00');
    Queue::fake();
    Storage::fake(config()->string('filesystems.expense_files'));
    $office = WorkCenter::factory()->for($this->tenant)->create();
    ExpenseCenter::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $office->id]);
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Solís', 'work_center_id' => $office->id]);
    $this->hotel = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Hospedaje']);
    $this->slug = asPerson($this->ana->id);
});

function anaAdvance(RequestStatus $status = RequestStatus::Released): ExpenseRequest
{
    return ExpenseRequest::factory()->status($status)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id]);
}

/** A reimbursement of Ana in review, with a hotel accounting rejected and a taxi it accepted. */
function anaRejected(): ExpenseRequest
{
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'amount_cents' => 3_350_00]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'request_id' => $request->id, 'category_id' => test()->hotel->id, 'amount_cents' => 3_000_00, 'status' => LineStatus::Rejected, 'rejection_reason' => 'La foto no se lee.', 'photo_path' => 'receipts/old.jpg']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'request_id' => $request->id, 'category_id' => test()->hotel->id, 'amount_cents' => 350_00, 'status' => LineStatus::Accepted, 'photo_path' => 'receipts/taxi.jpg']);

    return $request;
}

function rejectedOf(ExpenseRequest $request): ExpenseLine
{
    return ExpenseLine::query()->where('request_id', $request->id)->where('status', LineStatus::Rejected)->sole();
}

/**
 * A line of what was spent as the form sends it: the first, with the photo of its ticket.
 *
 * @param  array<string, mixed>  $with
 * @return array<string, mixed>
 */
function proofForm(array $with = []): array
{
    return [
        'lines' => [['category_id' => test()->hotel->id, 'amount' => '4000', 'spent_on' => '2026-11-10', 'description' => 'Dos noches']],
        'receipt_0' => new UploadedFile(__DIR__.'/../../Fixtures/photo.jpg', 'ticket.jpg', null, null, true),
        ...$with,
    ];
}

it('takes a recent proof that it is the person for every change, throttled like the rest of them', function (string $name): void {
    expect(Route::getRoutes()->getByName($name)?->gatherMiddleware())->toContain('throttle:portal-actions')->toContain('worker.proof');
})->with(['portal.expenses.lines.store', 'portal.expenses.lines.receipt', 'portal.expenses.lines.remove', 'portal.expenses.requests.proof', 'portal.expenses.requests.nothing', 'portal.expenses.requests.cancel']);

// Final ruling #1: a center with Gastos off blocks only asking for something new; the person still proves, fixes and
// cancels what they already asked for.
it('lets the person finish what they asked for after their center switched Gastos off', function (): void {
    ExpenseCenter::query()->delete();
    $advance = anaAdvance();

    $this->post(route('portal.expenses.lines.store', [$this->slug, $advance->id]), proofForm())->assertSessionHasNoErrors();
    $this->post(route('portal.expenses.requests.proof', [$this->slug, $advance->id]))->assertSessionHasNoErrors();
    expect($advance->refresh()->status)->toBe(RequestStatus::InReview);

    $rejected = anaRejected();
    $this->post(route('portal.expenses.lines.receipt', [$this->slug, $rejected->id, rejectedOf($rejected)->id]), ['receipt_0' => new UploadedFile(__DIR__.'/../../Fixtures/photo.png', 'ticket.png', null, null, true)])->assertSessionHasNoErrors();
    expect(ExpenseLine::query()->where('request_id', $rejected->id)->where('status', LineStatus::Rejected)->exists())->toBeFalse();

    $waiting = anaAdvance(RequestStatus::AwaitingAccounting);
    $this->post(route('portal.expenses.requests.cancel', [$this->slug, $waiting->id]))->assertSessionHasNoErrors();
    expect($waiting->refresh()->status)->toBe(RequestStatus::Cancelled);
});

it('offers proving a released advance, with the categories in use', function (): void {
    $advance = anaAdvance();

    $this->get(route('portal.expenses.requests.show', [$this->slug, $advance->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canAddProof', true)->where('canSubmitProof', false)->where('canCancel', false)
            ->where('today', '2026-11-20')
            ->where('categories', [['id' => $this->hotel->id, 'name' => 'Hospedaje']]));
});

it('offers sending the proof once it has what was spent, and nothing more once sent', function (): void {
    $advance = anaAdvance();
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->hotel->id, 'photo_path' => 'receipts/hotel.jpg']);

    $this->get(route('portal.expenses.requests.show', [$this->slug, $advance->id]))->assertInertia(fn (Assert $page) => $page->where('canSubmitProof', true));

    $advance->forceFill(['status' => RequestStatus::InReview])->save();
    $this->get(route('portal.expenses.requests.show', [$this->slug, $advance->id]))
        ->assertInertia(fn (Assert $page) => $page->where('canAddProof', false)->where('canSubmitProof', false)->where('categories', []));
});

it('does not offer sending the proof while a line still waits for its receipt, and says how many do', function (): void {
    $advance = anaAdvance();
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->hotel->id, 'photo_path' => 'receipts/hotel.jpg']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->hotel->id]);

    $this->get(route('portal.expenses.requests.show', [$this->slug, $advance->id]))
        ->assertInertia(fn (Assert $page) => $page->where('canSubmitProof', false)->where('missingReceipts', 1));
});

it('offers cancelling while it waits, or with a rejected receipt, and says what is to be returned', function (): void {
    $this->get(route('portal.expenses.requests.show', [$this->slug, anaAdvance(RequestStatus::AwaitingAccounting)->id]))->assertInertia(fn (Assert $page) => $page->where('canCancel', true));
    $this->get(route('portal.expenses.requests.show', [$this->slug, anaRejected()->id]))->assertInertia(fn (Assert $page) => $page->where('canCancel', true));

    $cancelled = anaAdvance(RequestStatus::Cancelled);
    $cancelled->forceFill(['returned_cents' => 1_200_00])->save();
    $this->get(route('portal.expenses.requests.show', [$this->slug, $cancelled->id]))
        ->assertInertia(fn (Assert $page) => $page->where('canCancel', false)->where('request.returned', '1200.00'));
});

it('adds what was spent to the released advance and says so', function (): void {
    $advance = anaAdvance();

    $this->post(route('portal.expenses.lines.store', [$this->slug, $advance->id]), proofForm())
        ->assertRedirect(route('portal.expenses.requests.show', [$this->slug, $advance->id]))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Agregamos el gasto. Envíe la comprobación cuando tenga todos.');

    $line = ExpenseLine::query()->where('phase', LinePhase::Actual)->sole();
    expect($line->only(['request_id', 'amount_cents', 'description']))->toBe(['request_id' => $advance->id, 'amount_cents' => 4_000_00, 'description' => 'Dos noches'])
        ->and($line->photo_path)->not->toBeNull();
});

it('takes the category of what was spent from its invoice when it was left empty', function (): void {
    $this->hotel->forceFill(['sat_prefixes' => ['9011']])->save();
    $advance = anaAdvance();

    $this->post(route('portal.expenses.lines.store', [$this->slug, $advance->id]), proofForm([
        'lines' => [['category_id' => '', 'amount' => '4000', 'spent_on' => '2026-11-10']],
        'receipt_0' => null,
        'invoice_0' => new UploadedFile(expenseInvoice(), 'factura.xml', 'text/xml', null, true),
    ]))->assertSessionHasNoErrors();

    expect(ExpenseLine::query()->where('phase', LinePhase::Actual)->sole()->only(['category_id', 'deductible']))->toBe(['category_id' => $this->hotel->id, 'deductible' => true]);
});

// How it was paid (criterio C-27): with the person's money or the advance unless they say otherwise, or by the company, with
// its card or its wallet.
it('keeps how what was spent was paid: the person\'s money or the advance unless they say otherwise', function (?string $sent, PaidWith $kept): void {
    $advance = anaAdvance();
    $line = proofForm()['lines'][0];

    $this->post(route('portal.expenses.lines.store', [$this->slug, $advance->id]), proofForm(['lines' => [$sent === null ? $line : [...$line, 'paid_with' => $sent]]]))->assertSessionHasNoErrors();

    expect(ExpenseLine::query()->where('phase', LinePhase::Actual)->sole()->paid_with)->toBe($kept);
})->with([
    'not said' => [null, PaidWith::Own],
    'their money or the advance' => ['own', PaidWith::Own],
    'the company card' => ['company_card', PaidWith::CompanyCard],
    'the company wallet' => ['company_wallet', PaidWith::CompanyWallet],
]);

it('keeps the company card of what was spent whose category its invoice says', function (): void {
    $this->hotel->forceFill(['sat_prefixes' => ['9011']])->save();
    $advance = anaAdvance();

    $this->post(route('portal.expenses.lines.store', [$this->slug, $advance->id]), proofForm([
        'lines' => [['category_id' => '', 'amount' => '4000', 'spent_on' => '2026-11-10', 'paid_with' => 'company_card']],
        'receipt_0' => null,
        'invoice_0' => new UploadedFile(expenseInvoice(), 'factura.xml', 'text/xml', null, true),
    ]))->assertSessionHasNoErrors();

    expect(ExpenseLine::query()->where('phase', LinePhase::Actual)->sole()->only(['category_id', 'paid_with']))->toBe(['category_id' => $this->hotel->id, 'paid_with' => PaidWith::CompanyCard]);
});

it('keeps what was spent without its receipt yet: it is asked for once the proof is sent (P14)', function (): void {
    $advance = anaAdvance();

    $this->post(route('portal.expenses.lines.store', [$this->slug, $advance->id]), proofForm(['receipt_0' => null]))->assertSessionHasNoErrors();

    expect(ExpenseLine::query()->where('phase', LinePhase::Actual)->sole()->only(['amount_cents', 'photo_path', 'pdf_path', 'xml_path']))->toBe(['amount_cents' => 4_000_00, 'photo_path' => null, 'pdf_path' => null, 'xml_path' => null]);
});

it('says in usted what is wrong with what was spent, and keeps nothing', function (Closure $with, string $field, string $message): void {
    $advance = anaAdvance();

    $this->post(route('portal.expenses.lines.store', [$this->slug, $advance->id]), proofForm($with()))->assertSessionHasErrors([$field => $message]);

    expect(ExpenseLine::query()->where('phase', LinePhase::Actual)->count())->toBe(0)
        ->and(Storage::disk(config()->string('filesystems.expense_files'))->allFiles())->toBe([]);
})->with([
    'after today' => [fn (): array => ['lines' => [['category_id' => test()->hotel->id, 'amount' => '4000', 'spent_on' => '2026-11-21']]], 'lines.0.spent_on', 'El día del gasto no puede ser después de hoy.'],
    'no amount' => [fn (): array => ['lines' => [['category_id' => test()->hotel->id, 'amount' => '0', 'spent_on' => '2026-11-10']]], 'lines.0.amount', 'Escriba un monto mayor a cero, en pesos, como 1500.50.'],
    'no category without an invoice' => [fn (): array => ['lines' => [['category_id' => '', 'amount' => '4000', 'spent_on' => '2026-11-10']]], 'lines.0.category_id', 'Elija la categoría de este concepto.'],
    'two at once' => [fn (): array => ['lines' => [proofForm()['lines'][0], proofForm()['lines'][0]]], 'lines', 'Agregue un gasto a la vez.'],
    'paid some other way' => [fn (): array => ['lines' => [[...proofForm()['lines'][0], 'paid_with' => 'cash']]], 'lines.0.paid_with', 'Elija cómo lo pagó.'],
    'an invoice the person keeps to ask for later' => [function (): array {
        ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'category_id' => test()->hotel->id]);

        return ['receipt_0' => null, 'invoice_0' => new UploadedFile(expenseInvoice(), 'factura.xml', 'text/xml', null, true)];
    }, 'invoice_0', 'Esta factura ya está en sus gastos por enviar.'],
]);

// Past its policy (a cap of its category, of one without invoice or of the request without invoice), an expense is added
// with its receipt even without why: it is asked on its own line once the proof is sent (P14), never optional there, and
// kept with it for whoever approves and accounting.
it('adds an expense past the policy without why, and asks it on its line when the proof is sent', function (array $policy, string $amount): void {
    $caps = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, ...$policy]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $caps->id, 'category_id' => $this->hotel->id, 'max_cents' => 5_000_00]);
    $advance = anaAdvance();

    $this->post(route('portal.expenses.lines.store', [$this->slug, $advance->id]), proofForm(['lines' => [['category_id' => $this->hotel->id, 'amount' => $amount, 'spent_on' => '2026-11-10', 'overrun_reason' => '  ']]]))
        ->assertSessionHasNoErrors();

    $line = ExpenseLine::query()->where('phase', LinePhase::Actual)->sole();
    expect($line->only(['exceeds_policy', 'overrun_reason']))->toBe(['exceeds_policy' => true, 'overrun_reason' => null])
        ->and($line->photo_path)->not->toBeNull();

    $this->post(route('portal.expenses.requests.proof', [$this->slug, $advance->id]))
        ->assertSessionHasErrors(["lines.{$line->id}.overrun_reason" => 'Este gasto pasa de lo que permite su política. Cuéntenos por qué se pasó.']);
    expect($advance->refresh()->status)->toBe(RequestStatus::Released);
})->with([
    'the cap of its category' => [[], '5000.01'],
    'the cap of one without invoice' => [['no_invoice_cap_cents' => 1_000_00], '1000.01'],
    'the cap of the request without invoice' => [['no_invoice_request_cap_cents' => 2_000_00], '2000.01'],
]);

it('keeps why an expense went past the policy, and nothing of it for one within', function (string $amount, ?string $kept): void {
    $caps = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $caps->id, 'category_id' => $this->hotel->id, 'max_cents' => 5_000_00]);
    $advance = anaAdvance();

    $this->post(route('portal.expenses.lines.store', [$this->slug, $advance->id]), proofForm(['lines' => [['category_id' => $this->hotel->id, 'amount' => $amount, 'spent_on' => '2026-11-10', 'overrun_reason' => ' Solo quedaba la suite. ']]]))
        ->assertSessionHasNoErrors();

    expect(ExpenseLine::query()->where('phase', LinePhase::Actual)->sole()->overrun_reason)->toBe($kept);

    // The person reads it back with the expense.
    $this->get(route('portal.expenses.requests.show', [$this->slug, $advance->id]))
        ->assertInertia(fn (Assert $page) => $page->where('lines.0.overrunReason', $kept));
})->with([
    'past the cap' => ['5000.01', 'Solo quedaba la suite.'],
    'at the cap' => ['5000', null],
]);

// The company wallet proves with the photo of its ticket and never counts against the caps without invoice (C-17, C-27): the
// company reconciles it with the wallet's statement. The cap of its category still holds.
it('takes what the company wallet paid without invoice past the caps without invoice, never asking why, nor counting it', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 1_000_00, 'no_invoice_request_cap_cents' => 2_000_00]);
    $advance = anaAdvance();
    // Two tickets: the same one twice is refused (money M6).
    $store = fn (string $amount, string $paidWith, string $photo) => $this->post(route('portal.expenses.lines.store', [$this->slug, $advance->id]), proofForm(['lines' => [['category_id' => $this->hotel->id, 'amount' => $amount, 'spent_on' => '2026-11-10', 'paid_with' => $paidWith]], 'receipt_0' => new UploadedFile(__DIR__.'/../../Fixtures/'.$photo, $photo, null, null, true)]));

    $store('1800', 'company_wallet', 'photo.jpg')->assertSessionHasNoErrors();
    $store('1000', 'own', 'photo.png')->assertSessionHasNoErrors();

    expect(ExpenseLine::query()->where('phase', LinePhase::Actual)->orderBy('amount_cents')->get()->map->only(['amount_cents', 'exceeds_policy', 'overrun_reason'])->all())->toBe([
        ['amount_cents' => 1_000_00, 'exceeds_policy' => false, 'overrun_reason' => null],
        ['amount_cents' => 1_800_00, 'exceeds_policy' => false, 'overrun_reason' => null],
    ])->and(ExpenseLine::withoutInvoiceIn($advance->id))->toBe(1_000_00);
    $this->get(route('portal.expenses.requests.show', [$this->slug, $advance->id]))
        ->assertInertia(fn (Assert $page) => $page->where('noInvoice.left', '1000.00')->where('lines', fn ($lines): bool => collect($lines)->pluck('paidWith')->sort()->values()->all() === ['company_wallet', 'own']));
});

it('still holds what the company wallet paid to the cap of its category', function (): void {
    $caps = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $caps->id, 'category_id' => $this->hotel->id, 'max_cents' => 1_000_00]);

    $this->post(route('portal.expenses.lines.store', [$this->slug, anaAdvance()->id]), proofForm(['lines' => [['category_id' => $this->hotel->id, 'amount' => '1000.01', 'spent_on' => '2026-11-10', 'paid_with' => 'company_wallet']]]))
        ->assertSessionHasNoErrors();

    expect(ExpenseLine::query()->where('phase', LinePhase::Actual)->sole()->only(['exceeds_policy', 'overrun_reason']))->toBe(['exceeds_policy' => true, 'overrun_reason' => null]);
});

it('keeps a new ticket of what the company wallet paid within the caps without invoice', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 1_000_00]);
    $request = ExpenseRequest::factory()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'released_cents' => 5_000_00]);
    $line = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->hotel->id, 'amount_cents' => 1_800_00, 'paid_with' => 'company_wallet', 'status' => LineStatus::Rejected, 'rejection_reason' => 'La foto no se lee.', 'photo_path' => 'receipts/old.jpg']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->hotel->id, 'amount_cents' => 100_00, 'status' => LineStatus::Accepted, 'photo_path' => 'receipts/taxi.jpg']);

    $this->post(route('portal.expenses.lines.receipt', [$this->slug, $request->id, $line->id]), ['receipt_0' => new UploadedFile(__DIR__.'/../../Fixtures/photo.jpg', 'ticket.jpg', null, null, true)])->assertSessionHasNoErrors();

    expect($line->refresh()->exceeds_policy)->toBeFalse();
});

it('refuses a reason longer than 500 characters', function (): void {
    $this->post(route('portal.expenses.lines.store', [$this->slug, anaAdvance()->id]), proofForm(['lines' => [['category_id' => $this->hotel->id, 'amount' => '100', 'spent_on' => '2026-11-10', 'overrun_reason' => str_repeat('a', 501)]]]))
        ->assertSessionHasErrors(['lines.0.overrun_reason' => 'El campo por qué se pasó no debe tener más de 500 caracteres.']);
});

it('adds nothing to an advance already sent for review', function (): void {
    $advance = anaAdvance(RequestStatus::InReview);

    $this->post(route('portal.expenses.lines.store', [$this->slug, $advance->id]), proofForm())
        ->assertSessionHasErrors(['request' => 'Esta solicitud ya no admite cambios.']);
});

it('sends the proof to accounting and says so', function (): void {
    $advance = anaAdvance();
    $this->post(route('portal.expenses.lines.store', [$this->slug, $advance->id]), proofForm())->assertSessionHasNoErrors();

    $this->post(route('portal.expenses.requests.proof', [$this->slug, $advance->id]))
        ->assertRedirect(route('portal.expenses.requests.show', [$this->slug, $advance->id]))
        ->assertInertiaFlash('toast.message', 'Enviamos su comprobación. Contabilidad revisará cada comprobante.');

    expect($advance->refresh()->status)->toBe(RequestStatus::InReview);
});

it('says on its line each one still without its receipt or past the policy without why, all at once, and sends nothing', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $advance = anaAdvance();
    $waiting = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->hotel->id, 'amount_cents' => 100_00, 'spent_on' => '2026-11-10']);
    $past = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->hotel->id, 'amount_cents' => 300_01, 'spent_on' => '2026-11-09', 'photo_path' => 'receipts/t.jpg']);

    $this->post(route('portal.expenses.requests.proof', [$this->slug, $advance->id]))->assertSessionHasErrors([
        "lines.{$past->id}.overrun_reason" => 'Este gasto pasa de lo que permite su política. Cuéntenos por qué se pasó.',
        "lines.{$waiting->id}.receipt" => 'Este gasto aún no tiene comprobante. Agréguelo para enviar la comprobación.',
    ]);

    expect($advance->refresh()->status)->toBe(RequestStatus::Released);
});

it('keeps why each line goes past the policy, written as the proof is sent', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $advance = anaAdvance();
    $past = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->hotel->id, 'amount_cents' => 300_01, 'photo_path' => 'receipts/t.jpg']);

    $this->post(route('portal.expenses.requests.proof', [$this->slug, $advance->id]), ['overrun_reasons' => [$past->id => 'Era la única']])->assertSessionHasNoErrors();

    expect($past->refresh()->overrun_reason)->toBe('Era la única')
        ->and($advance->refresh()->status)->toBe(RequestStatus::InReview);
});

it('takes a why of at most 500 characters', function (): void {
    $advance = anaAdvance();

    $this->post(route('portal.expenses.requests.proof', [$this->slug, $advance->id]), ['overrun_reasons' => ['x' => str_repeat('a', 501)]])
        ->assertSessionHasErrors(['overrun_reasons.x' => 'Escriba por qué se pasó en a lo más 500 caracteres.']);
});

it('answers 422 to a proof without what was spent, even after taking it all out', function (): void {
    $advance = anaAdvance();
    $this->post(route('portal.expenses.lines.store', [$this->slug, $advance->id]), proofForm())->assertSessionHasNoErrors();
    $line = ExpenseLine::query()->where('phase', LinePhase::Actual)->sole();
    $this->post(route('portal.expenses.lines.remove', [$this->slug, $advance->id, $line->id]))->assertSessionHasNoErrors();

    $this->postJson(route('portal.expenses.requests.proof', [$this->slug, $advance->id]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lines' => 'Agregue al menos un gasto con su comprobante.']);

    expect($advance->refresh()->status)->toBe(RequestStatus::Released);
});

it('replaces a rejected receipt, for accounting to review it again', function (): void {
    $request = anaRejected();
    $line = rejectedOf($request);

    $this->post(route('portal.expenses.lines.receipt', [$this->slug, $request->id, $line->id]), ['receipt_0' => new UploadedFile(__DIR__.'/../../Fixtures/policy.pdf', 'hotel.pdf', null, null, true)])
        ->assertRedirect(route('portal.expenses.requests.show', [$this->slug, $request->id]))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Reemplazamos el comprobante. Contabilidad lo revisará de nuevo.');

    expect($line->refresh()->only(['status', 'photo_path']))->toBe(['status' => LineStatus::Pending, 'photo_path' => null])
        ->and($line->pdf_path)->not->toBeNull();
});

it('asks why of a rejected receipt replaced past the policy, and keeps the one written', function (array $with, ?string $kept): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 1_000_00]);
    $request = anaRejected();
    $line = rejectedOf($request);

    $response = $this->post(route('portal.expenses.lines.receipt', [$this->slug, $request->id, $line->id]), ['receipt_0' => new UploadedFile(__DIR__.'/../../Fixtures/policy.pdf', 'hotel.pdf', null, null, true), ...$with]);

    $kept === null
        ? $response->assertSessionHasErrors(['overrun_reason' => 'Este gasto pasa de lo que permite su política. Cuéntenos por qué se pasó.'])
        : $response->assertSessionHasNoErrors();
    expect($line->refresh()->overrun_reason)->toBe($kept);
})->with([
    'without why' => [[], null],
    'with why' => [['overrun_reason' => 'Era el único'], 'Era el único'],
]);

it('takes a why of at most 500 characters with a receipt', function (): void {
    $request = anaRejected();

    $this->post(route('portal.expenses.lines.receipt', [$this->slug, $request->id, rejectedOf($request)->id]), ['receipt_0' => new UploadedFile(__DIR__.'/../../Fixtures/policy.pdf', 'hotel.pdf', null, null, true), 'overrun_reason' => str_repeat('a', 501)])
        ->assertSessionHasErrors('overrun_reason');
});

it('says an XML heavier than its limit is too heavy an invoice', function (): void {
    config(['expenses.max_xml_kb' => 1]);
    $request = anaRejected();

    $this->post(route('portal.expenses.lines.receipt', [$this->slug, $request->id, rejectedOf($request)->id]), ['invoice_0' => UploadedFile::fake()->create('factura.xml', 2, 'text/xml')])
        ->assertSessionHasErrors(['invoice_0' => 'El archivo pasa de 1 KB.']);
});

it('takes no receipt for a line accounting did not reject', function (): void {
    $request = anaRejected();
    $taxi = ExpenseLine::query()->where('request_id', $request->id)->where('status', LineStatus::Accepted)->sole();

    $this->post(route('portal.expenses.lines.receipt', [$this->slug, $request->id, $taxi->id]), ['receipt_0' => new UploadedFile(__DIR__.'/../../Fixtures/photo.jpg', 'taxi.jpg', null, null, true)])
        ->assertSessionHasErrors(['request' => 'Esta solicitud ya no admite cambios.']);
});

it('takes out a rejected receipt: what is left is approved', function (): void {
    $request = anaRejected();

    $this->post(route('portal.expenses.lines.remove', [$this->slug, $request->id, rejectedOf($request)->id]))
        ->assertRedirect(route('portal.expenses.requests.show', [$this->slug, $request->id]))
        ->assertInertiaFlash('toast.message', 'Quitamos el gasto.');

    expect($request->refresh()->only(['status', 'amount_cents']))->toBe(['status' => RequestStatus::Approved, 'amount_cents' => 350_00]);
});

it('takes out no last line of a request in review: cancelling is the way', function (): void {
    $request = anaRejected();
    ExpenseLine::query()->where('request_id', $request->id)->where('status', LineStatus::Accepted)->delete();

    $this->post(route('portal.expenses.lines.remove', [$this->slug, $request->id, rejectedOf($request)->id]))
        ->assertSessionHasErrors(['request' => 'Es el único gasto. Si ya no aplica, cancele la solicitud.']);
});

it('answers 404 to a line of another request, or a request of someone else', function (): void {
    $mine = anaRejected();
    $other = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id]);
    $theirs = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $other->id, 'status' => LineStatus::Rejected, 'rejection_reason' => 'No.']);

    $this->post(route('portal.expenses.lines.remove', [$this->slug, $mine->id, $theirs->id]))->assertNotFound();
    $this->post(route('portal.expenses.lines.remove', [$this->slug, $other->id, $theirs->id]))->assertNotFound();
    $this->post(route('portal.expenses.requests.cancel', [$this->slug, $other->id]))->assertNotFound();
    $this->post(route('portal.expenses.lines.store', [$this->slug, $other->id]), proofForm())->assertNotFound();
    $this->post(route('portal.expenses.requests.proof', [$this->slug, $other->id]))->assertNotFound();

    expect($theirs->fresh())->not->toBeNull()->and($other->refresh()->status)->toBe(RequestStatus::InReview);
});

it('takes «No gasté nada» from the person and says what is left to return', function (): void {
    $advance = anaAdvance();

    $this->post(route('portal.expenses.requests.nothing', [$this->slug, $advance->id]))
        ->assertRedirect(route('portal.expenses.requests.show', [$this->slug, $advance->id]))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Registramos que no gastó su anticipo. Contabilidad confirmará cuando lo devuelva.');

    expect($advance->refresh()->status)->toBe(RequestStatus::Approved);
});

it('says, as usted, why nothing spent cannot be said once something was added', function (): void {
    $advance = anaAdvance();
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->hotel->id, 'photo_path' => 'receipts/hotel.jpg']);

    $this->post(route('portal.expenses.requests.nothing', [$this->slug, $advance->id]))
        ->assertSessionHasErrors(['request' => 'Ya agregó gastos. Quítelos o envíe la comprobación.']);
});

it('cancels a request with a rejected receipt and says so', function (): void {
    $request = anaRejected();

    $this->post(route('portal.expenses.requests.cancel', [$this->slug, $request->id]))
        ->assertRedirect(route('portal.expenses.requests.show', [$this->slug, $request->id]))
        ->assertInertiaFlash('toast.message', 'Cancelamos su solicitud.');

    expect($request->refresh()->status)->toBe(RequestStatus::Cancelled);
});

it('says what is left to return when cancelling a given advance that owes money', function (): void {
    $advance = anaAdvance(RequestStatus::InReview);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->hotel->id, 'amount_cents' => 800_00, 'status' => LineStatus::Rejected, 'rejection_reason' => 'La foto no se lee.', 'photo_path' => 'receipts/old.jpg']);

    $this->post(route('portal.expenses.requests.cancel', [$this->slug, $advance->id]))
        ->assertRedirect(route('portal.expenses.requests.show', [$this->slug, $advance->id]))
        ->assertInertiaFlash('toast.message', 'Su anticipo queda por devolver. Contabilidad confirmará cuando lo devuelva.');

    expect($advance->refresh()->status)->toBe(RequestStatus::Approved);
});

it('cancels no approved request', function (): void {
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    $this->post(route('portal.expenses.requests.cancel', [$this->slug, $request->id]))
        ->assertSessionHasErrors(['request' => 'Esta solicitud ya no se puede cancelar.']);

    expect($request->refresh()->status)->toBe(RequestStatus::Approved);
});

it('tells the person how much of their advance they owe while it waits for the return', function (): void {
    $advance = anaAdvance();
    $advance->forceFill(['status' => RequestStatus::Approved])->save();
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->hotel->id, 'amount_cents' => 3_400_00, 'status' => LineStatus::Accepted]);

    $this->get(route('portal.expenses.requests.show', [$this->slug, $advance->id]))
        ->assertInertia(fn (Assert $page) => $page->where('request.statusLabel', 'Por devolver')->where('request.returned', '800.00')->where('canCancel', false));
    $this->get(route('portal.expenses.show', $this->slug))
        ->assertInertia(fn (Assert $page) => $page->where('requests.data.0.statusLabel', 'Por devolver'));
});

it('tells the person their advance is overdue while its proof is late, as the panel counts it', function (): void {
    $advance = anaAdvance();
    $advance->forceFill(['overdue_at' => '2026-11-04 18:00:00'])->save();

    $this->get(route('portal.expenses.requests.show', [$this->slug, $advance->id]))
        ->assertInertia(fn (Assert $page) => $page->where('request.statusLabel', 'Vencido')->where('canAddProof', true));
    $this->get(route('portal.expenses.show', $this->slug))
        ->assertInertia(fn (Assert $page) => $page->where('requests.data.0.statusLabel', 'Vencido'));
});
