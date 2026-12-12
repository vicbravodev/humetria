<?php

declare(strict_types=1);

use App\Modules\Expenses\Actions\AddProofLine;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Http\Controllers\PortalDraftsController;
use App\Modules\Expenses\Http\Requests\DraftReceiptRequest;
use App\Modules\Expenses\Http\Requests\DraftRequest;
use App\Modules\Expenses\Http\Requests\DraftUpdateRequest;
use App\Modules\Expenses\Http\Requests\MoveDraftRequest;
use App\Modules\Expenses\Http\Requests\SendReimbursementRequest;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\DraftPages;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

mutates(PortalDraftsController::class, DraftRequest::class, DraftUpdateRequest::class, DraftReceiptRequest::class, MoveDraftRequest::class, SendReimbursementRequest::class, DraftPages::class);

/* What the person keeps to ask for later, from their portal («Por enviar», plan §7): the same as in the app, each change
 * after a recent proof, said back as "usted"; what is wrong goes back to the page, on its field. */
beforeEach(function (): void {
    draftsCompany();
    Queue::fake();
    $this->slug = asPerson($this->ana->id);
});

/** An expense Ana keeps: a taxi of $350 on Monday 16 November, with what else is given. */
function portalDraftsKept(mixed ...$with): ExpenseDraft
{
    return ExpenseDraft::factory()->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'category_id' => test()->taxi->id, 'amount_cents' => 350_00, 'spent_on' => '2026-11-16', ...$with]);
}

function portalDraftsPhoto(): UploadedFile
{
    return new UploadedFile(draftsFixture('photo.jpg'), 'ticket.jpg', null, null, true);
}

it('takes a recent proof that it is the person for every change, and throttles each like the rest', function (string $name, string $throttle, bool $proof): void {
    $middleware = Route::getRoutes()->getByName($name)?->gatherMiddleware() ?? [];

    expect($middleware)->toContain($throttle)
        ->and(in_array('worker.proof', $middleware, true))->toBe($proof);
})->with([
    ['portal.expenses.pending.store', 'throttle:portal-actions', true],
    ['portal.expenses.pending.update', 'throttle:portal-actions', true],
    ['portal.expenses.pending.receipt', 'throttle:portal-actions', true],
    ['portal.expenses.pending.move', 'throttle:portal-actions', true],
    ['portal.expenses.pending.remove', 'throttle:portal-actions', true],
    ['portal.expenses.reimbursements.store', 'throttle:portal-actions', true],
    ['portal.expenses.pending.file', 'throttle:portal-views', false],
]);

it('shows in «Mis gastos» what the person keeps, newest first, never anybody else\'s, the advances being proven and how many expenses a reimbursement takes', function (): void {
    $older = portalDraftsKept(spent_on: '2026-11-10');
    $newer = portalDraftsKept(spent_on: '2026-11-17', amount_cents: 1_250_00, photo_path: 'receipts/ticket.jpg', receipt_sha256: str_repeat('a', 64));
    portalDraftsKept(employee_id: Employee::factory()->create(['tenant_id' => $this->tenant->id])->id);
    $advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'reason' => 'Feria en León', 'released_cents' => 5_000_00, 'proof_due_on' => '2026-11-30']);

    $this->get(route('portal.expenses.show', [$this->slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('expenses/portal')
            ->has('pending', 2)
            ->where('pending.0', DraftPages::of($newer))
            ->where('pending.0.receipt', 'photo')
            ->where('pending.1.id', $older->id)
            ->where('pending.1.receipt', null)
            ->where('maxLines', AddProofLine::MOST_LINES)
            ->where('openAdvances', [['id' => $advance->id, 'reason' => 'Feria en León', 'released' => '5000.00', 'left' => '5000.00', 'proofDueOn' => '2026-11-30']]));
});

it('keeps an expense with the photo of its ticket under a new id, and says so', function (): void {
    $this->post(route('portal.expenses.pending.store', [$this->slug]), ['amount' => '350.50', 'category_id' => $this->taxi->id, 'spent_on' => '2026-11-16', 'receipt' => portalDraftsPhoto()])
        ->assertRedirect(route('portal.expenses.show', [$this->slug]))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Guardamos su gasto en «Por enviar».');

    $draft = ExpenseDraft::query()->sole();
    expect(Str::isUuid($draft->id))->toBeTrue()
        ->and($draft->employee_id)->toBe($this->ana->id)
        ->and($draft->amount_cents)->toBe(350_50)
        ->and($draft->photo_path)->not->toBeNull();
});

it('keeps it under the id the page gave it, once', function (): void {
    $id = (string) Str::uuid();
    $form = ['id' => $id, 'amount' => '350.50', 'category_id' => $this->taxi->id, 'spent_on' => '2026-11-16'];

    $this->post(route('portal.expenses.pending.store', [$this->slug]), $form)->assertSessionHasNoErrors();
    $this->post(route('portal.expenses.pending.store', [$this->slug]), $form)->assertSessionHasNoErrors();

    expect(ExpenseDraft::query()->sole()->id)->toBe($id);
});

it('goes to the request that has an expense the page sends again once it was sent', function (): void {
    $request = ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $line = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->taxi->id]);

    $this->post(route('portal.expenses.pending.store', [$this->slug]), ['id' => $line->id, 'amount' => '350.50', 'category_id' => $this->taxi->id, 'spent_on' => '2026-11-16'])
        ->assertRedirect(route('portal.expenses.requests.show', [$this->slug, $request->id]))
        ->assertInertiaFlash('toast.message', 'Ese gasto ya está en su solicitud.');
    expect(ExpenseDraft::query()->count())->toBe(0);
});

it('says in usted what is wrong, on its field, and keeps nothing', function (array $form, string $field, string $message): void {
    $this->post(route('portal.expenses.pending.store', [$this->slug]), [...['amount' => '350.50', 'category_id' => $this->taxi->id, 'spent_on' => '2026-11-16'], ...$form])
        ->assertSessionHasErrors([$field => $message]);
    expect(ExpenseDraft::query()->count())->toBe(0);
})->with([
    'an id that is not one' => [['id' => 'taxi'], 'id', 'El campo id debe ser un UUID válido.'],
    'no amount' => [['amount' => ''], 'amount', 'Escriba un monto mayor a cero, en pesos, como 1500.50.'],
    'a day after today' => [['spent_on' => '2026-11-19'], 'spent_on', 'El día del gasto no puede ser después de hoy.'],
]);

it('says Gastos is off in the person\'s center, and keeps nothing', function (): void {
    $this->ana->forceFill(['work_center_id' => WorkCenter::factory()->for($this->tenant)->create()->id])->save();

    $this->post(route('portal.expenses.pending.store', [$this->slug]), ['amount' => '350.50', 'category_id' => $this->taxi->id, 'spent_on' => '2026-11-16'])
        ->assertSessionHasErrors(['request' => 'Gastos está apagado en su centro. Sus gastos se guardan sin cambios hasta que lo vuelvan a prender.']);
});

it('changes an expense, puts its receipt and drops it, saying each', function (): void {
    $draft = portalDraftsKept();

    $this->post(route('portal.expenses.pending.update', [$this->slug, $draft->id]), ['amount' => '420.00', 'description' => 'Al aeropuerto'])
        ->assertRedirect(route('portal.expenses.show', [$this->slug]))
        ->assertInertiaFlash('toast.message', 'Guardamos los cambios del gasto.');
    expect($draft->fresh()?->only(['amount_cents', 'description']))->toBe(['amount_cents' => 420_00, 'description' => 'Al aeropuerto']);

    $this->post(route('portal.expenses.pending.receipt', [$this->slug, $draft->id]), ['receipt' => portalDraftsPhoto()])
        ->assertRedirect(route('portal.expenses.show', [$this->slug]))
        ->assertInertiaFlash('toast.message', 'Agregamos el comprobante.');
    expect($draft->fresh()?->photo_path)->not->toBeNull();

    $this->post(route('portal.expenses.pending.remove', [$this->slug, $draft->id]))
        ->assertRedirect(route('portal.expenses.show', [$this->slug]))
        ->assertInertiaFlash('toast.message', 'Borramos el gasto.');
    expect(ExpenseDraft::query()->count())->toBe(0);
});

it('says why it cannot change it or put its receipt, on its field', function (): void {
    $draft = portalDraftsKept();

    $this->post(route('portal.expenses.pending.update', [$this->slug, $draft->id]), ['spent_on' => '2026-11-19'])->assertSessionHasErrors(['spent_on' => 'El día del gasto no puede ser después de hoy.']);
    $this->post(route('portal.expenses.pending.update', [$this->slug, $draft->id]), ['amount' => 'mucho'])->assertSessionHasErrors(['amount' => 'Escriba un monto mayor a cero, en pesos, como 1500.50.']);
    $this->post(route('portal.expenses.pending.receipt', [$this->slug, $draft->id]), [])->assertSessionHasErrors(['receipt' => 'Agregue la foto o el PDF del comprobante, o el XML de la factura.']);
    $this->post(route('portal.expenses.pending.receipt', [$this->slug, $draft->id]), ['invoice' => new UploadedFile(expenseInvoice(['Total="10403.2"' => 'Total="100.00"']), 'factura.xml', 'text/xml', null, true)])
        ->assertSessionHasErrors(['amount' => 'El monto de este gasto pasa del total de la factura.']);
    $this->ana->forceFill(['work_center_id' => WorkCenter::factory()->for($this->tenant)->create()->id])->save();
    $this->post(route('portal.expenses.pending.remove', [$this->slug, $draft->id]))->assertSessionHasErrors(['request']);

    expect($draft->fresh()?->amount_cents)->toBe(350_00);
});

it('moves an expense to the person\'s advance whose money was given, and goes to it', function (): void {
    $advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $draft = portalDraftsKept(photo_path: 'receipts/ticket.jpg', receipt_sha256: str_repeat('a', 64));

    $this->post(route('portal.expenses.pending.move', [$this->slug, $draft->id]), ['request_id' => $advance->id, 'paid_with' => 'company_card'])
        ->assertRedirect(route('portal.expenses.requests.show', [$this->slug, $advance->id]))
        ->assertInertiaFlash('toast.message', 'Pasamos el gasto a su anticipo.');
    expect(ExpenseLine::query()->sole()->request_id)->toBe($advance->id);
});

it('moves an expense past the policy with its receipt without asking why: it is asked once the proof is sent (P14)', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $draft = portalDraftsKept(photo_path: 'receipts/ticket.jpg', receipt_sha256: str_repeat('a', 64));

    $this->post(route('portal.expenses.pending.move', [$this->slug, $draft->id]), ['request_id' => $advance->id, 'overrun_reason' => ''])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('portal.expenses.requests.show', [$this->slug, $advance->id]));
    expect(ExpenseLine::query()->sole()->only(['exceeds_policy', 'overrun_reason']))->toBe(['exceeds_policy' => true, 'overrun_reason' => null]);
});

it('says why it cannot move it, on its field', function (): void {
    $advance = ExpenseRequest::factory()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $draft = portalDraftsKept(photo_path: 'receipts/ticket.jpg', receipt_sha256: str_repeat('a', 64));

    $this->post(route('portal.expenses.pending.move', [$this->slug, $draft->id]), ['request_id' => $advance->id])->assertSessionHasErrors(['request_id' => 'Este anticipo ya no admite gastos: ya se envió a revisión.']);
    $this->post(route('portal.expenses.pending.move', [$this->slug, $draft->id]), [])->assertSessionHasErrors(['request_id' => 'Elija el anticipo.']);
    expect(ExpenseDraft::query()->count())->toBe(1);
});

it('asks for the reimbursement of what the person keeps, and goes to the request', function (): void {
    $taxi = portalDraftsKept(photo_path: 'receipts/ticket.jpg', receipt_sha256: str_repeat('a', 64));

    $this->post(route('portal.expenses.reimbursements.store', [$this->slug]), ['pending_ids' => [$taxi->id], 'reason' => 'Visita a Monterrey'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('portal.expenses.requests.show', [$this->slug, ExpenseRequest::query()->sole()->id]))
        ->assertInertiaFlash('toast.message', 'Enviamos su solicitud de reembolso.');
});

it('says what keeps each expense from going, by its id, and what is wrong with the rest', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $waiting = portalDraftsKept(amount_cents: 100_00);
    $past = portalDraftsKept(photo_path: 'receipts/ticket.jpg', receipt_sha256: str_repeat('a', 64));

    $this->post(route('portal.expenses.reimbursements.store', [$this->slug]), ['pending_ids' => [$waiting->id, $past->id], 'reason' => 'Visita a Monterrey'])
        ->assertSessionHasErrors([
            "pending.{$waiting->id}.receipt" => 'Este gasto aún no tiene comprobante. Agréguelo para pedirlo.',
            "pending.{$past->id}.overrun_reason" => 'Este gasto pasa de lo que permite su política. Cuéntenos por qué se pasó.',
        ]);
    $this->post(route('portal.expenses.reimbursements.store', [$this->slug]), ['pending_ids' => [], 'reason' => 'Visita a Monterrey'])->assertSessionHasErrors(['pending_ids' => 'Elija al menos un gasto para pedir su reembolso.']);
    $this->post(route('portal.expenses.reimbursements.store', [$this->slug]), ['pending_ids' => [(string) Str::uuid()], 'reason' => 'Visita a Monterrey'])->assertSessionHasErrors(['pending_ids' => 'Uno de los gastos ya no está en sus gastos por enviar. Recargue la lista.']);
    expect(ExpenseRequest::query()->count())->toBe(0);
});

it('gives the photo of an expense the person keeps, and nothing of an expense of somebody else', function (): void {
    Storage::disk('fake-expense_files')->put('receipts/ticket.jpg', 'los bytes');
    $mine = portalDraftsKept(photo_path: 'receipts/ticket.jpg');
    $theirs = portalDraftsKept(photo_path: 'receipts/ticket.jpg', employee_id: Employee::factory()->create(['tenant_id' => $this->tenant->id])->id);

    expect($this->get(route('portal.expenses.pending.file', [$this->slug, $mine->id, 'kind' => 'photo']))->assertOk()->streamedContent())->toBe('los bytes');
    $this->get(route('portal.expenses.pending.file', [$this->slug, $mine->id, 'kind' => 'xml']))->assertNotFound();
    $this->get(route('portal.expenses.pending.file', [$this->slug, $theirs->id, 'kind' => 'photo']))->assertNotFound();
});

it('does not know an expense of somebody else', function (string $name): void {
    $theirs = portalDraftsKept(employee_id: Employee::factory()->create(['tenant_id' => $this->tenant->id])->id);

    $this->post(route($name, [$this->slug, $theirs->id]), ['amount' => '1.00', 'receipt' => portalDraftsPhoto(), 'request_id' => (string) Str::uuid()])->assertNotFound();
    expect($theirs->fresh()?->amount_cents)->toBe(350_00);
})->with(['portal.expenses.pending.update', 'portal.expenses.pending.receipt', 'portal.expenses.pending.move', 'portal.expenses.pending.remove']);
