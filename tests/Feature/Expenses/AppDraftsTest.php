<?php

declare(strict_types=1);

use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Exceptions\UnreadableCfdi;
use App\Modules\Expenses\Http\Controllers\AppDraftsController;
use App\Modules\Expenses\Http\Requests\DraftReceiptRequest;
use App\Modules\Expenses\Http\Requests\DraftRefusals;
use App\Modules\Expenses\Http\Requests\DraftRequest;
use App\Modules\Expenses\Http\Requests\DraftUpdateRequest;
use App\Modules\Expenses\Http\Requests\InvoiceReadRequest;
use App\Modules\Expenses\Http\Requests\MoveDraftRequest;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\SoftDeviceKey;

mutates(AppDraftsController::class, DraftRequest::class, DraftRefusals::class, InvoiceReadRequest::class, DraftUpdateRequest::class, DraftReceiptRequest::class, MoveDraftRequest::class);

/* What the person keeps to ask for later from the app («Por enviar», contract docs/api/gastos.md §3): under the id the phone
 * gave it, once; with its receipt or none yet; only theirs. Only the session: the face was asked for before. */
beforeEach(function (): void {
    draftsCompany();
    $this->key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'public_key' => (new SoftDeviceKey)->publicKey()]);
    $this->token = AppSessions::open($this->key)['token'];
});

/**
 * Keeps an expense from the app: a taxi of $350.50 on Monday 16 November, with what else is sent.
 *
 * @param  array<string, mixed>  $with
 */
function appDraftsKeep(array $with = []): TestResponse
{
    return test()->post('/api/worker/v1/companies/'.test()->tenant->slug.'/expenses/pending', [
        'id' => (string) Str::uuid(),
        'amount' => '350.50',
        'category_id' => test()->taxi->id,
        'spent_on' => '2026-11-16',
        ...$with,
    ], ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token, 'Accept' => 'application/json']);
}

function appDraftsPhoto(): UploadedFile
{
    return new UploadedFile(draftsFixture('photo.jpg'), 'ticket.jpg', null, null, true);
}

it('keeps the photo of a ticket under the id the phone gave it, as the person\'s, whoever the body says it is of', function (): void {
    $id = (string) Str::uuid();
    $other = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id]);

    $kept = appDraftsKeep(['id' => $id, 'employee_id' => $other->id, 'description' => 'Al aeropuerto', 'receipt' => appDraftsPhoto()])
        ->assertCreated()
        ->assertHeader('Cache-Control', 'no-store, private');

    $draft = ExpenseDraft::query()->sole();
    expect($kept->json('pending'))->toBe(['id' => $id, 'category' => 'Taxis', 'categoryId' => $this->taxi->id, 'amount' => '350.50', 'spentOn' => '2026-11-16', 'description' => 'Al aeropuerto', 'exceedsPolicy' => false, 'overrunReason' => null, 'receipt' => 'photo', 'invoice' => null])
        ->and($draft->id)->toBe($id)
        ->and($draft->employee_id)->toBe($this->ana->id)
        ->and($draft->photo_path)->not->toBeNull()
        ->and($draft->pdf_path)->toBeNull();
});

it('keeps one with no receipt yet', function (): void {
    expect(appDraftsKeep()->assertCreated()->json('pending.receipt'))->toBeNull()
        ->and(ExpenseDraft::query()->sole()->amount_cents)->toBe(350_50);
});

it('keeps an invoice with its PDF, in the category the invoice says when none is chosen', function (): void {
    $kept = appDraftsKeep([
        'category_id' => '',
        'amount' => '10403.20',
        'invoice' => new UploadedFile(expenseInvoice(), 'factura.xml', 'text/xml', null, true),
        'receipt' => new UploadedFile(draftsFixture('policy.pdf'), 'factura.pdf', 'application/pdf', null, true),
    ])->assertCreated();

    $draft = ExpenseDraft::query()->sole();
    expect($kept->json('pending.category'))->toBe('Hospedaje')
        ->and($kept->json('pending.receipt'))->toBe('xml')
        ->and($kept->json('pending.invoice.total'))->toBe('10403.20')
        ->and($draft->pdf_path)->not->toBeNull()
        ->and($draft->photo_path)->toBeNull();
});

it('gives back what it kept when the phone sends the same id again, and keeps it once', function (): void {
    $id = (string) Str::uuid();
    appDraftsKeep(['id' => $id])->assertCreated();

    $again = appDraftsKeep(['id' => $id, 'amount' => '999'])->assertOk();

    expect($again->json('pending.id'))->toBe($id)
        ->and($again->json('pending.amount'))->toBe('350.50')
        ->and(ExpenseDraft::query()->count())->toBe(1);
});

it('says which request has an expense already sent, and keeps nothing', function (): void {
    $request = ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $line = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->taxi->id]);

    appDraftsKeep(['id' => $line->id])
        ->assertStatus(409)
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJson(['code' => 'already_sent', 'requestId' => $request->id]);
    expect(ExpenseDraft::query()->count())->toBe(0);
});

it('does not know the id of an expense of somebody else', function (): void {
    $other = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id]);
    $theirs = ExpenseDraft::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $other->id, 'category_id' => $this->taxi->id]);

    appDraftsKeep(['id' => $theirs->id])->assertNotFound()->assertExactJson(['code' => 'not_found']);
});

it('says by field what was sent wrong', function (array $with, string $field, string $message): void {
    appDraftsKeep($with)
        ->assertUnprocessable()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('code', 'expense_refused')
        ->assertJsonPath("fields.{$field}", $message);
    expect(ExpenseDraft::query()->count())->toBe(0);
})->with([
    'no id' => [['id' => ''], 'id', 'El campo id es obligatorio.'],
    'an id that is not one' => [['id' => 'taxi-1'], 'id', 'El campo id debe ser un UUID válido.'],
    'no amount' => [['amount' => ''], 'amount', 'Escriba un monto mayor a cero, en pesos, como 1500.50.'],
    'no category and no invoice' => [['category_id' => ''], 'category_id', 'Elija la categoría de este gasto.'],
    'no day' => [['spent_on' => ''], 'spent_on', 'Escriba el día del gasto.'],
    'a day in another shape' => [['spent_on' => '16/11/2026'], 'spent_on', 'El campo día del gasto debe tener el formato Y-m-d.'],
    'a description too long' => [['description' => str_repeat('a', 501)], 'description', 'El campo descripción no debe tener más de 500 caracteres.'],
    'an overrun too long' => [['overrun_reason' => str_repeat('a', 501)], 'overrun_reason', 'El campo por qué se pasó no debe tener más de 500 caracteres.'],
    'a queue that is not yes or no' => [['from_queue' => 'quizá'], 'from_queue', 'El campo por subir debe ser verdadero o falso.'],
    'a receipt that is not a file' => [['receipt' => 'ticket'], 'receipt', 'El comprobante debe ser una foto JPG o PNG, o un PDF.'],
    'an invoice that is not a file' => [['invoice' => 'factura'], 'invoice', 'El archivo no es un CFDI válido.'],
]);

it('says a receipt or an invoice weighs more than it takes', function (string $field, UploadedFile $file, string $message): void {
    config(['expenses.max_xml_kb' => 2, 'expenses.max_photo_kb' => 1024, 'expenses.max_document_kb' => 2048]);

    appDraftsKeep([$field => $file])->assertUnprocessable()->assertJsonPath("fields.{$field}", $message);
})->with([
    'a receipt' => ['receipt', fn () => UploadedFile::fake()->create('ticket.pdf', 2049, 'application/pdf'), 'El comprobante debe pesar menos de 1 MB si es foto, o de 2 MB si es PDF.'],
    'an invoice' => ['invoice', fn () => UploadedFile::fake()->create('factura.xml', 3, 'text/xml'), 'El archivo pasa de 2 KB.'],
]);

it('says by field why it cannot keep it', function (Closure $before, array $with, string $field, string $message): void {
    $before();

    appDraftsKeep($with)->assertUnprocessable()->assertExactJson(['code' => 'expense_refused', 'fields' => [$field => $message]]);
})->with([
    'a day after today' => [fn () => null, ['spent_on' => '2026-11-19'], 'spent_on', 'El día del gasto no puede ser después de hoy.'],
    'an invoice another person keeps' => [
        fn () => ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => test()->tenant->id, 'category_id' => test()->hotel->id]),
        ['amount' => '100', 'invoice' => new UploadedFile(expenseInvoice(), 'factura.xml', 'text/xml', null, true)],
        'invoice',
        'Esta factura ya está en los gastos por enviar de otra persona. Si es un error, pida a contabilidad que la busque por su folio o UUID. Solo esa persona puede quitarla.',
    ],
    'an XML that is not an invoice' => [fn () => null, ['invoice' => UploadedFile::fake()->createWithContent('f.xml', '<nota/>')], 'invoice', 'El archivo no es un CFDI válido.'],
    'fifty kept already' => [
        fn () => ExpenseDraft::factory()->count(ExpenseDraft::MOST_PENDING)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'category_id' => test()->taxi->id]),
        [],
        'request',
        'Ya tiene 50 gastos por enviar. Pida el reembolso de algunos o borre los que ya no apliquen.',
    ],
]);

it('keeps nothing where the person\'s center has Gastos off, and says it is frozen', function (): void {
    $this->ana->forceFill(['work_center_id' => WorkCenter::factory()->for($this->tenant)->create()->id])->save();

    appDraftsKeep()->assertUnprocessable()->assertExactJson(['code' => 'center_disabled', 'fields' => ['request' => 'Gastos está apagado en su centro. Sus gastos se guardan sin cambios hasta que lo vuelvan a prender.']]);
    expect(ExpenseDraft::query()->count())->toBe(0);
});

it('keeps one that waited on the phone without signal, long after the face was asked for, and logs that it did', function (): void {
    Log::spy();
    $this->travel(6)->minutes();

    $kept = appDraftsKeep(['from_queue' => '1'])->assertCreated();

    Log::shouldHaveReceived('info')->with('expenses.draft_captured', ['draft_id' => $kept->json('pending.id'), 'employee_id' => $this->ana->id, 'has_receipt' => false, 'exceeds_policy' => false, 'from_queue' => true]);
});

it('logs one kept right away as not from the queue', function (): void {
    Log::spy();

    $kept = appDraftsKeep()->assertCreated();

    Log::shouldHaveReceived('info')->with('expenses.draft_captured', ['draft_id' => $kept->json('pending.id'), 'employee_id' => $this->ana->id, 'has_receipt' => false, 'exceeds_policy' => false, 'from_queue' => false]);
});

it('says each reason it cannot keep one on its field, in words the person reads', function (string $reason, string $field, string $message): void {
    $answer = DraftRefusals::app(new RequestRefused($reason, null, $reason === 'invoice_unreadable' ? new UnreadableCfdi('no_stamp') : null));

    expect($answer->getStatusCode())->toBe(422)
        ->and($answer->headers->get('Cache-Control'))->toContain('no-store')
        ->and($answer->getData(true))->toBe(['code' => 'expense_refused', 'fields' => [$field => $message]]);
})->with([
    'no day' => ['spent_on_missing', 'spent_on', 'Escriba el día del gasto.'],
    'nothing spent' => ['amount_not_positive', 'amount', 'Escriba un monto mayor a cero, en pesos, como 1500.50.'],
    'more than the invoice' => ['invoice_short', 'amount', 'El monto de este gasto pasa del total de la factura.'],
    'no category in the invoice' => ['category_missing', 'category_id', 'No encontramos la categoría en la factura. Elíjala.'],
    'a category no longer there' => ['category_unavailable', 'category_id', 'Esa categoría ya no está disponible. Elija otra.'],
    'an invoice to another company' => ['invoice_other_company', 'invoice', 'La factura no está a nombre de la empresa.'],
    'an invoice already asked for' => ['invoice_used', 'invoice', 'Esta factura ya se presentó en otro gasto.'],
    'an invoice the person keeps' => ['invoice_pending', 'invoice', 'Esta factura ya está en sus gastos por enviar.'],
    'an invoice that weighs too much' => ['invoice_too_large', 'invoice', 'El archivo pasa de 1 MB.'],
    'an invoice that is not one' => ['invoice_unreadable', 'invoice', 'La factura no está timbrada.'],
    'a ticket already somewhere' => ['receipt_used', 'receipt', 'Este comprobante ya está en otro gasto.'],
    'a ticket that is not a photo or a PDF' => ['receipt_unreadable', 'receipt', 'El comprobante debe ser una foto JPG o PNG, o un PDF.'],
    'a ticket that weighs too much' => ['receipt_too_large', 'receipt', 'El comprobante debe pesar menos de 8 MB si es foto, o de 20 MB si es PDF.'],
    'no receipt yet' => ['receipt_missing', 'receipt', 'Este gasto aún no tiene comprobante. Agréguelo para pedirlo.'],
    'past the policy with no why' => ['overrun_reason_missing', 'overrun_reason', 'Este gasto pasa de lo que permite su política. Cuéntenos por qué se pasó.'],
    'none picked' => ['no_lines', 'pending_ids', 'Elija al menos un gasto para pedir su reembolso.'],
    'too many picked' => ['too_many_lines', 'pending_ids', 'Una solicitud lleva a lo más 20 gastos.'],
    'one no longer kept' => ['draft_gone', 'pending_ids', 'Uno de los gastos ya no está en sus gastos por enviar. Recargue la lista.'],
    'a project no longer there' => ['project_unavailable', 'project_id', 'Ese proyecto ya no está disponible. Elija otro.'],
    'a request past cancelling' => ['not_cancellable', 'request', 'Esta solicitud ya no se puede cancelar.'],
    'a request closed to changes' => ['line_closed', 'request', 'Esta solicitud ya no admite cambios.'],
    'a line of what was estimated' => ['line_estimate', 'request', 'Esta solicitud ya no admite cambios.'],
    'its only line' => ['last_line', 'request', 'Es el único gasto. Si ya no aplica, cancele la solicitud.'],
    'one it has no words for' => ['overlaps', 'request', 'No fue posible guardar su gasto. Avise a Recursos Humanos.'],
]);

/** Reads an invoice from the app before the person keeps it, with what is sent. */
function appDraftsRead(array $with): TestResponse
{
    return test()->post('/api/worker/v1/companies/'.test()->tenant->slug.'/expenses/invoices/read', $with, ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token, 'Accept' => 'application/json']);
}

it('reads an invoice to the company before it is kept, and keeps nothing', function (): void {
    appDraftsRead(['invoice' => new UploadedFile(expenseInvoice(), 'factura.xml', 'text/xml', null, true)])
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJson(['issuer' => 'HOTEL DE PRUEBA', 'issuedOn' => '2026-11-20', 'total' => '10403.20', 'categoryId' => $this->hotel->id, 'forCompany' => true]);

    expect(ExpenseDraft::query()->count())->toBe(0)
        ->and(Storage::disk('fake-expense_files')->allFiles())->toBe([]);
});

it('names the issuer of an invoice that leaves out its name by its RFC, and gives no category when none fits', function (): void {
    // Two categories that know no SAT key: neither is a guess.
    ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Otros']);
    $invoice = expenseInvoice(['Nombre="HOTEL DE PRUEBA" ' => '', 'ClaveProdServ="90111800"' => 'ClaveProdServ="50192100"', 'ClaveProdServ="90101501"' => 'ClaveProdServ="50192100"']);

    appDraftsRead(['invoice' => new UploadedFile($invoice, 'factura.xml', 'text/xml', null, true)])
        ->assertOk()
        ->assertJsonPath('issuer', 'AAA010101AAA')
        ->assertJsonPath('categoryId', null);
});

it('says why it cannot read an invoice, on the invoice', function (Closure $before, Closure $invoice, string $message): void {
    $before();

    appDraftsRead(['invoice' => $invoice()])->assertUnprocessable()->assertExactJson(['code' => 'expense_refused', 'fields' => ['invoice' => $message]]);
})->with([
    'none sent' => [fn () => null, fn () => null, 'Agregue el XML de la factura.'],
    'one that weighs too much' => [fn () => config(['expenses.max_xml_kb' => 2]), fn () => UploadedFile::fake()->create('factura.xml', 3, 'text/xml'), 'El archivo pasa de 2 KB.'],
    'to another company' => [fn () => null, fn () => new UploadedFile(expenseInvoice(['XAXX010101000' => 'BBB010101BBB']), 'factura.xml', 'text/xml', null, true), 'La factura no está a nombre de la empresa.'],
    'one the person keeps' => [
        fn () => ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'category_id' => test()->hotel->id]),
        fn () => new UploadedFile(expenseInvoice(), 'factura.xml', 'text/xml', null, true),
        'Esta factura ya está en sus gastos por enviar.',
    ],
]);

/** @return array<string, string> */
function appDraftsHeaders(): array
{
    return ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token, 'Accept' => 'application/json'];
}

/** An expense Ana keeps: a taxi of $350 on Monday 16 November, with no receipt yet, with what else is given. */
function appDraftsKept(mixed ...$with): ExpenseDraft
{
    return ExpenseDraft::factory()->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'category_id' => test()->taxi->id, 'amount_cents' => 350_00, 'spent_on' => '2026-11-16', 'description' => 'Al aeropuerto', ...$with]);
}

/**
 * What a dataset sends, with each file made only now.
 *
 * @param  array<string, mixed>  $with
 * @return array<string, mixed>
 */
function appDraftsSent(array $with): array
{
    return array_map(fn (mixed $value): mixed => $value instanceof Closure ? $value() : $value, $with);
}

function appDraftsPath(string $path): string
{
    return '/api/worker/v1/companies/'.test()->tenant->slug.'/expenses/'.$path;
}

it('changes what the person says of an expense they keep, and leaves the rest as it was', function (): void {
    $draft = appDraftsKept();

    $changed = $this->postJson(appDraftsPath("pending/{$draft->id}"), ['amount' => '420.00', 'spent_on' => '2026-11-17'], appDraftsHeaders())
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private');

    expect($changed->json('pending'))->toMatchArray(['id' => $draft->id, 'category' => 'Taxis', 'amount' => '420.00', 'spentOn' => '2026-11-17', 'description' => 'Al aeropuerto']);
});

it('changes the category, and takes off a description and a reason sent blank', function (): void {
    $draft = appDraftsKept(overrun_reason: 'Era de noche');

    $changed = $this->postJson(appDraftsPath("pending/{$draft->id}"), ['category_id' => $this->hotel->id, 'description' => '', 'overrun_reason' => ''], appDraftsHeaders())->assertOk();

    expect($changed->json('pending'))->toMatchArray(['categoryId' => $this->hotel->id, 'amount' => '350.00', 'spentOn' => '2026-11-16', 'description' => null, 'overrunReason' => null]);
});

it('writes why it went past the policy when the person changes it', function (): void {
    $draft = appDraftsKept();

    $this->postJson(appDraftsPath("pending/{$draft->id}"), ['overrun_reason' => 'Era de noche', 'description' => 'Al hotel'], appDraftsHeaders())
        ->assertOk()
        ->assertJsonPath('pending.overrunReason', 'Era de noche')
        ->assertJsonPath('pending.description', 'Al hotel');
});

it('says by field what is wrong with a change', function (array $change, string $field, string $message): void {
    $draft = appDraftsKept();

    $this->postJson(appDraftsPath("pending/{$draft->id}"), $change, appDraftsHeaders())->assertUnprocessable()->assertExactJson(['code' => 'expense_refused', 'fields' => [$field => $message]]);
    expect($draft->fresh()?->amount_cents)->toBe(350_00);
})->with([
    'an amount that is not one' => [['amount' => 'mucho'], 'amount', 'Escriba un monto mayor a cero, en pesos, como 1500.50.'],
    'a category that is not one' => [['category_id' => 'taxi'], 'category_id', 'El campo categoría debe ser un UUID válido.'],
    'a day in another shape' => [['spent_on' => '17/11/2026'], 'spent_on', 'El campo día del gasto debe tener el formato Y-m-d.'],
    'a day after today' => [['spent_on' => '2026-11-19'], 'spent_on', 'El día del gasto no puede ser después de hoy.'],
    'a description too long' => [['description' => str_repeat('a', 501)], 'description', 'El campo descripción no debe tener más de 500 caracteres.'],
    'a reason too long' => [['overrun_reason' => str_repeat('a', 501)], 'overrun_reason', 'El campo por qué se pasó no debe tener más de 500 caracteres.'],
]);

it('puts the receipt an expense waited for', function (): void {
    $draft = appDraftsKept();

    $this->post(appDraftsPath("pending/{$draft->id}/receipt"), ['receipt' => appDraftsPhoto()], appDraftsHeaders())
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('pending.id', $draft->id)
        ->assertJsonPath('pending.receipt', 'photo');
    expect($draft->fresh()?->photo_path)->not->toBeNull();
});

it('puts an invoice with its PDF as the receipt of an expense', function (): void {
    $draft = appDraftsKept(category_id: $this->hotel->id, amount_cents: 10_403_20);

    $this->post(appDraftsPath("pending/{$draft->id}/receipt"), [
        'invoice' => new UploadedFile(expenseInvoice(), 'factura.xml', 'text/xml', null, true),
        'receipt' => new UploadedFile(draftsFixture('policy.pdf'), 'factura.pdf', 'application/pdf', null, true),
    ], appDraftsHeaders())->assertOk()->assertJsonPath('pending.receipt', 'xml')->assertJsonPath('pending.invoice.issuer', 'HOTEL DE PRUEBA');
    expect($draft->fresh()?->pdf_path)->not->toBeNull();
});

it('says why it cannot put a receipt, on its field', function (array $with, string $field, string $message): void {
    $draft = appDraftsKept();

    $this->post(appDraftsPath("pending/{$draft->id}/receipt"), appDraftsSent($with), appDraftsHeaders())->assertUnprocessable()->assertExactJson(['code' => 'expense_refused', 'fields' => [$field => $message]]);
})->with([
    'nothing sent' => [[], 'receipt', 'Agregue la foto o el PDF del comprobante, o el XML de la factura.'],
    'a receipt that is not a file' => [['receipt' => 'ticket'], 'receipt', 'El comprobante debe ser una foto JPG o PNG, o un PDF.'],
    'an invoice that is not a file' => [['invoice' => 'factura'], 'invoice', 'El archivo no es un CFDI válido.'],
    'an invoice below the amount' => [['invoice' => fn () => new UploadedFile(expenseInvoice(['Total="10403.2"' => 'Total="100.00"']), 'factura.xml', 'text/xml', null, true)], 'amount', 'El monto de este gasto pasa del total de la factura.'],
]);

it('drops an expense the person keeps, with its receipt', function (): void {
    $draft = appDraftsKept();

    $this->postJson(appDraftsPath("pending/{$draft->id}/delete"), [], appDraftsHeaders())->assertNoContent();
    expect(ExpenseDraft::query()->count())->toBe(0);
});

it('does not know an expense of somebody else, to change it, put its receipt or drop it', function (string $path, array $with): void {
    $theirs = ExpenseDraft::factory()->create(['tenant_id' => $this->tenant->id, 'category_id' => $this->taxi->id]);

    $this->post(appDraftsPath(sprintf($path, $theirs->id)), appDraftsSent($with), appDraftsHeaders())->assertNotFound()->assertExactJson(['code' => 'not_found']);
    expect($theirs->fresh())->not->toBeNull();
})->with([
    'to change it' => ['pending/%s', ['amount' => '1.00']],
    'to put its receipt' => ['pending/%s/receipt', ['receipt' => fn () => appDraftsPhoto()]],
    'to drop it' => ['pending/%s/delete', []],
]);

it('changes nothing where the person\'s center has Gastos off, and says it is frozen', function (string $path, array $with): void {
    $draft = appDraftsKept();
    $this->ana->forceFill(['work_center_id' => WorkCenter::factory()->for($this->tenant)->create()->id])->save();

    $this->post(appDraftsPath(sprintf($path, $draft->id)), appDraftsSent($with), appDraftsHeaders())->assertUnprocessable()->assertJsonPath('code', 'center_disabled');
    expect($draft->fresh()?->amount_cents)->toBe(350_00);
})->with([
    'to change it' => ['pending/%s', ['amount' => '1.00']],
    'to put its receipt' => ['pending/%s/receipt', ['receipt' => fn () => appDraftsPhoto()]],
    'to drop it' => ['pending/%s/delete', []],
]);

it('gives the photo or the PDF of an expense the person keeps, as a file kept by nobody on the way', function (string $kind, string $column, string $path, string $type): void {
    Storage::disk('fake-expense_files')->put($path, 'los bytes');
    $draft = appDraftsKept(...[$column => $path]);

    $file = $this->get(appDraftsPath("pending/{$draft->id}/file?kind={$kind}"), appDraftsHeaders())
        ->assertOk()
        ->assertHeader('Content-Type', $type)
        ->assertHeader('Content-Disposition', 'attachment; filename="comprobante-'.substr($draft->id, 0, 8).'.'.pathinfo($path, PATHINFO_EXTENSION).'"');

    expect($file->streamedContent())->toBe('los bytes')
        ->and($file->headers->get('Cache-Control'))->toContain('no-store');
})->with([
    'its photo' => ['photo', 'photo_path', 'receipts/ticket.jpg', 'image/jpeg'],
    'its PDF' => ['pdf', 'pdf_path', 'receipts/factura.pdf', 'application/pdf'],
]);

it('gives no XML, no kind the expense does not have, and nothing of an expense of somebody else', function (string $kind, Closure $draft): void {
    Storage::disk('fake-expense_files')->put('receipts/invoice.xml', '<cfdi/>');
    Storage::disk('fake-expense_files')->put('receipts/ticket.jpg', 'los bytes');

    $this->get(appDraftsPath("pending/{$draft()->id}/file?kind={$kind}"), appDraftsHeaders())->assertNotFound()->assertExactJson(['code' => 'not_found']);
})->with([
    'its XML' => ['xml', fn () => ExpenseDraft::factory()->invoiced((string) Str::uuid())->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'category_id' => test()->hotel->id])],
    'a PDF it does not have' => ['pdf', fn () => appDraftsKept(photo_path: 'receipts/ticket.jpg')],
    'no kind' => ['', fn () => appDraftsKept(photo_path: 'receipts/ticket.jpg')],
    'the photo of another person\'s' => ['photo', fn () => appDraftsKept(photo_path: 'receipts/ticket.jpg', employee_id: Employee::factory()->create(['tenant_id' => test()->tenant->id])->id)],
]);

it('gives nothing when the kind is not a plain word', function (): void {
    Storage::disk('fake-expense_files')->put('receipts/ticket.jpg', 'los bytes');
    $draft = appDraftsKept(photo_path: 'receipts/ticket.jpg');

    $this->get(appDraftsPath("pending/{$draft->id}/file?kind[]=photo"), appDraftsHeaders())->assertNotFound();
});

/** Ana's advance whose money was given, waiting for what she spent. */
function appDraftsAdvance(mixed ...$with): ExpenseRequest
{
    return ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, ...$with]);
}

it('moves an expense the person keeps to their advance, as a line of what was spent under its id, with a recent proof', function (): void {
    $advance = appDraftsAdvance();
    $draft = appDraftsKept(photo_path: 'receipts/ticket.jpg', receipt_sha256: str_repeat('a', 64));

    $moved = $this->postJson(appDraftsPath("pending/{$draft->id}/move"), ['request_id' => $advance->id, 'paid_with' => 'company_card'], appDraftsHeaders())
        ->assertCreated()
        ->assertHeader('Cache-Control', 'no-store, private');

    expect($moved->json('line'))->toMatchArray(['id' => $draft->id, 'phase' => 'actual', 'category' => 'Taxis', 'amount' => '350.00', 'spentOn' => '2026-11-16', 'receipts' => ['photo'], 'paidWith' => 'company_card'])
        ->and(ExpenseLine::query()->sole()->request_id)->toBe($advance->id)
        ->and(ExpenseDraft::query()->count())->toBe(0);
});

it('takes why it went past the policy as it moves, and pays it with the person\'s own money when not said', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $advance = appDraftsAdvance();
    $draft = appDraftsKept(photo_path: 'receipts/ticket.jpg', receipt_sha256: str_repeat('a', 64));

    $this->postJson(appDraftsPath("pending/{$draft->id}/move"), ['request_id' => $advance->id, 'overrun_reason' => 'Era de noche'], appDraftsHeaders())
        ->assertCreated()
        ->assertJsonPath('line.overrunReason', 'Era de noche')
        ->assertJsonPath('line.paidWith', 'own');
});

it('moves what goes past the policy without why: it is asked once the proof is sent (P14)', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $advance = appDraftsAdvance();
    $draft = appDraftsKept(photo_path: 'receipts/ticket.jpg', receipt_sha256: str_repeat('a', 64));

    $this->postJson(appDraftsPath("pending/{$draft->id}/move"), ['request_id' => $advance->id], appDraftsHeaders())
        ->assertCreated()
        ->assertJsonPath('line.exceedsPolicy', true)
        ->assertJsonPath('line.overrunReason', null);
});

it('says by field what is wrong with moving it', function (Closure $body, string $field, string $message): void {
    $draft = appDraftsKept(photo_path: 'receipts/ticket.jpg', receipt_sha256: str_repeat('a', 64));

    $this->postJson(appDraftsPath("pending/{$draft->id}/move"), $body(), appDraftsHeaders())->assertUnprocessable()->assertExactJson(['code' => 'expense_refused', 'fields' => [$field => $message]]);
    expect(ExpenseDraft::query()->count())->toBe(1);
})->with([
    'no advance' => [fn () => [], 'request_id', 'Elija el anticipo.'],
    'an advance that is not one' => [fn () => ['request_id' => 'anticipo'], 'request_id', 'Elija el anticipo.'],
    'a way to pay that is not one' => [fn () => ['request_id' => appDraftsAdvance()->id, 'paid_with' => 'efectivo'], 'paid_with', 'Elija con qué lo pagó: su dinero, la tarjeta o el monedero de la empresa.'],
    'a reason too long' => [fn () => ['request_id' => appDraftsAdvance()->id, 'overrun_reason' => str_repeat('a', 501)], 'overrun_reason', 'El campo por qué se pasó no debe tener más de 500 caracteres.'],
    'an advance already sent to review' => [fn () => ['request_id' => appDraftsAdvance(status: RequestStatus::InReview)->id], 'request_id', 'Este anticipo ya no admite gastos: ya se envió a revisión.'],
]);

it('says an advance takes no more than 20 expenses', function (): void {
    $advance = appDraftsAdvance();
    ExpenseLine::factory()->actual()->count(20)->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id]);
    $draft = appDraftsKept(photo_path: 'receipts/ticket.jpg', receipt_sha256: str_repeat('a', 64));

    $this->postJson(appDraftsPath("pending/{$draft->id}/move"), ['request_id' => $advance->id], appDraftsHeaders())
        ->assertUnprocessable()
        ->assertExactJson(['code' => 'expense_refused', 'fields' => ['request_id' => 'Una comprobación lleva a lo más 20 gastos.']]);
});

it('does not know an advance or an expense of somebody else', function (bool $theirAdvance): void {
    $other = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $advance = appDraftsAdvance(...($theirAdvance ? ['employee_id' => $other->id] : []));
    $draft = appDraftsKept(...($theirAdvance ? [] : ['employee_id' => $other->id]));

    $this->postJson(appDraftsPath("pending/{$draft->id}/move"), ['request_id' => $advance->id], appDraftsHeaders())->assertNotFound()->assertExactJson(['code' => 'not_found']);
    expect(ExpenseDraft::query()->count())->toBe(1);
})->with(['their advance' => true, 'their expense' => false]);

it('asks for a recent proof that it is the person to move it', function (): void {
    $advance = appDraftsAdvance();
    $draft = appDraftsKept();
    $this->travel(6)->minutes();

    $this->postJson(appDraftsPath("pending/{$draft->id}/move"), ['request_id' => $advance->id], appDraftsHeaders())->assertForbidden()->assertExactJson(['code' => 'proof_required']);
    expect(ExpenseDraft::query()->count())->toBe(1);
});
