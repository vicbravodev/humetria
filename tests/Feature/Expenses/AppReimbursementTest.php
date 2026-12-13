<?php

declare(strict_types=1);

use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Http\Controllers\AppExpensesController;
use App\Modules\Expenses\Http\Requests\DraftRefusals;
use App\Modules\Expenses\Http\Requests\SendReimbursementRequest;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\SoftDeviceKey;

mutates(AppExpensesController::class, SendReimbursementRequest::class, DraftRefusals::class);

/* The person asks from the app to be reimbursed for expenses they keep (contract docs/api/gastos.md §3): with a recent proof
 * that it is them, every expense checked at once, each refusal by the id of its expense. */
beforeEach(function (): void {
    draftsCompany();
    Queue::fake();
    $this->key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'public_key' => (new SoftDeviceKey)->publicKey()]);
    $this->token = AppSessions::open($this->key)['token'];
});

/** An expense Ana keeps with the photo of a ticket of its own, a taxi of $350, with what else is given. */
function appReimbursementKept(array $attributes = []): ExpenseDraft
{
    return ExpenseDraft::factory()->ticket(hash('sha256', (string) Str::uuid()))->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'category_id' => test()->taxi->id, 'amount_cents' => 350_00, ...$attributes]);
}

/** @param  array<string, mixed>  $body */
function appReimbursementSend(array $body): TestResponse
{
    return test()->postJson('/api/worker/v1/companies/'.test()->tenant->slug.'/expenses/requests', $body, ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token]);
}

it('asks for the expenses the person picked in one reimbursement, and they leave what they keep', function (): void {
    $taxi = appReimbursementKept(['spent_on' => '2026-11-12']);
    $meal = appReimbursementKept(['spent_on' => '2026-11-10']);
    $project = ExpenseProject::factory()->create(['tenant_id' => $this->tenant->id]);

    $sent = appReimbursementSend(['pending_ids' => [$taxi->id, $meal->id], 'reason' => 'Visita a Monterrey', 'project_id' => $project->id])
        ->assertCreated()
        ->assertHeader('Cache-Control', 'no-store, private');

    $request = ExpenseRequest::query()->sole();
    expect($sent->json())->toBe(['id' => $request->id])
        ->and($request->only(['employee_id', 'reason', 'project_id', 'amount_cents']))->toBe(['employee_id' => $this->ana->id, 'reason' => 'Visita a Monterrey', 'project_id' => $project->id, 'amount_cents' => 700_00])
        ->and(ExpenseLine::query()->where('request_id', $request->id)->pluck('id')->sort()->values()->all())->toBe(collect([$taxi->id, $meal->id])->sort()->values()->all())
        ->and(ExpenseDraft::query()->count())->toBe(0);
});

it('takes why each expense went past the policy by its id', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $taxi = appReimbursementKept();

    appReimbursementSend(['pending_ids' => [$taxi->id], 'reason' => 'Visita a Monterrey', 'overrun_reasons' => [$taxi->id => 'Era de noche']])->assertCreated();

    expect(ExpenseLine::query()->sole()->overrun_reason)->toBe('Era de noche');
});

it('says what keeps each expense from going, every one at once and by its id', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $waiting = appReimbursementKept(['receipt_sha256' => null, 'photo_path' => null, 'amount_cents' => 100_00]);
    $past = appReimbursementKept();
    $archived = appReimbursementKept(['amount_cents' => 100_00, 'category_id' => ExpenseCategory::factory()->archived()->create(['tenant_id' => $this->tenant->id])->id]);

    appReimbursementSend(['pending_ids' => [$waiting->id, $past->id, $archived->id], 'reason' => 'Visita a Monterrey'])
        ->assertUnprocessable()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJson(['code' => 'expense_refused', 'fields' => [
            "pending.{$waiting->id}.receipt" => 'Este gasto aún no tiene comprobante. Agréguelo para pedirlo.',
            "pending.{$past->id}.overrun_reason" => 'Este gasto pasa de lo que permite su política. Cuéntenos por qué se pasó.',
            "pending.{$archived->id}.category_id" => 'Esa categoría ya no está disponible. Elija otra.',
        ]]);
    expect(ExpenseRequest::query()->count())->toBe(0)
        ->and(ExpenseDraft::query()->count())->toBe(3);
});

it('says by field what was sent wrong', function (Closure $body, string $field, string $message): void {
    $refused = appReimbursementSend($body())->assertUnprocessable()->assertJsonPath('code', 'expense_refused');

    // Keyed by the whole name of the field, dots and all.
    expect($refused->json('fields')[$field] ?? null)->toBe($message)
        ->and(ExpenseRequest::query()->count())->toBe(0);
})->with([
    'no expenses' => [fn () => ['pending_ids' => [], 'reason' => 'Visita a Monterrey'], 'pending_ids', 'Elija al menos un gasto para pedir su reembolso.'],
    'more than 20' => [fn () => ['pending_ids' => array_map(fn () => (string) Str::uuid(), range(1, 21)), 'reason' => 'Visita a Monterrey'], 'pending_ids', 'Una solicitud lleva a lo más 20 gastos.'],
    'one that is not an id' => [fn () => ['pending_ids' => ['taxi'], 'reason' => 'Visita a Monterrey'], 'pending_ids.0', 'Uno de los gastos ya no está en sus gastos por enviar. Recargue la lista.'],
    'one twice' => [fn () => ['pending_ids' => [$id = (string) Str::uuid(), $id], 'reason' => 'Visita a Monterrey'], 'pending_ids.1', 'Uno de los gastos ya no está en sus gastos por enviar. Recargue la lista.'],
    'no reason' => [fn () => ['pending_ids' => [(string) Str::uuid()], 'reason' => ''], 'reason', 'Cuéntenos para qué fueron estos gastos.'],
    'a reason too short' => [fn () => ['pending_ids' => [(string) Str::uuid()], 'reason' => 'Taxi'], 'reason', 'El campo motivo debe tener al menos 5 caracteres.'],
    'a project that is not one' => [fn () => ['pending_ids' => [(string) Str::uuid()], 'reason' => 'Visita a Monterrey', 'project_id' => 'planta'], 'project_id', 'El campo proyecto debe ser un UUID válido.'],
    'a reason past the policy too long' => [fn () => ['pending_ids' => ['0b6f9c2e-7d1a-4c3b-9e8f-1a2b3c4d5e6f'], 'reason' => 'Visita a Monterrey', 'overrun_reasons' => ['0b6f9c2e-7d1a-4c3b-9e8f-1a2b3c4d5e6f' => str_repeat('a', 501)]], 'overrun_reasons.0b6f9c2e-7d1a-4c3b-9e8f-1a2b3c4d5e6f', 'Escriba por qué se pasó en a lo más 500 caracteres.'],
]);

it('says why it cannot ask for them', function (Closure $body, string $field, string $message): void {
    appReimbursementSend($body())->assertUnprocessable()->assertExactJson(['code' => 'expense_refused', 'fields' => [$field => $message]]);
})->with([
    'an expense of somebody else' => [fn () => ['pending_ids' => [ExpenseDraft::factory()->create(['tenant_id' => test()->tenant->id, 'category_id' => test()->taxi->id])->id], 'reason' => 'Visita a Monterrey'], 'pending_ids', 'Uno de los gastos ya no está en sus gastos por enviar. Recargue la lista.'],
    'a project no longer there' => [fn () => ['pending_ids' => [appReimbursementKept()->id], 'reason' => 'Visita a Monterrey', 'project_id' => ExpenseProject::factory()->create(['tenant_id' => test()->tenant->id, 'archived_at' => now()])->id], 'project_id', 'Ese proyecto ya no está disponible. Elija otro.'],
]);

it('asks for nothing where the person\'s center has Gastos off, and says it is frozen', function (): void {
    $taxi = appReimbursementKept();
    $this->ana->forceFill(['work_center_id' => WorkCenter::factory()->for($this->tenant)->create()->id])->save();

    appReimbursementSend(['pending_ids' => [$taxi->id], 'reason' => 'Visita a Monterrey'])->assertUnprocessable()->assertJsonPath('code', 'center_disabled');
});

it('asks for a recent proof that it is the person', function (): void {
    $taxi = appReimbursementKept();
    $this->travel(6)->minutes();

    appReimbursementSend(['pending_ids' => [$taxi->id], 'reason' => 'Visita a Monterrey'])->assertForbidden()->assertExactJson(['code' => 'proof_required']);
    expect(ExpenseDraft::query()->count())->toBe(1);
});

/* What the person does with a request they asked for: cancel it, and change the receipt of a line or take a line off, with a
 * recent proof (it may close the request, or send it back to accounting). */

function appReimbursementPost(string $path, array $body = []): TestResponse
{
    return test()->post('/api/worker/v1/companies/'.test()->tenant->slug.'/expenses/'.$path, $body, ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token, 'Accept' => 'application/json']);
}

/** Ana's advance whose money was given, with a line of what she spent: a taxi with the photo of its ticket. */
function appReimbursementAdvance(): ExpenseLine
{
    $advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id]);

    return ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'request_id' => $advance->id, 'category_id' => test()->taxi->id, 'amount_cents' => 350_00, 'photo_path' => 'receipts/old.jpg', 'receipt_sha256' => hash('sha256', (string) Str::uuid())]);
}

it('cancels a request of the person', function (): void {
    $request = ExpenseRequest::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    appReimbursementPost("requests/{$request->id}/cancel")->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertExactJson(['id' => $request->id]);
    expect($request->fresh()?->status)->toBe(RequestStatus::Cancelled);
});

it('says a request can no longer be cancelled', function (): void {
    $request = ExpenseRequest::factory()->status(RequestStatus::Settled)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    appReimbursementPost("requests/{$request->id}/cancel")->assertUnprocessable()->assertExactJson(['code' => 'expense_refused', 'fields' => ['request' => 'Esta solicitud ya no se puede cancelar.']]);
});

it('changes the receipt of a line of the person\'s advance', function (): void {
    $line = appReimbursementAdvance();

    $changed = appReimbursementPost("requests/{$line->request_id}/lines/{$line->id}/receipt", ['receipt' => new UploadedFile(draftsFixture('policy.pdf'), 'ticket.pdf', 'application/pdf', null, true)])
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private');

    expect($changed->json('line'))->toMatchArray(['id' => $line->id, 'receipts' => ['pdf'], 'amount' => '350.00'])
        ->and($line->fresh()?->photo_path)->toBeNull();
});

it('asks why of a rejected receipt changed past the policy, and keeps the one sent', function (array $with, int $status, ?string $kept): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $line = appReimbursementAdvance();
    ExpenseRequest::query()->whereKey($line->request_id)->update(['status' => RequestStatus::InReview]);
    $line->forceFill(['status' => LineStatus::Rejected, 'rejection_reason' => 'No se lee.'])->save();

    $response = appReimbursementPost("requests/{$line->request_id}/lines/{$line->id}/receipt", ['receipt' => new UploadedFile(draftsFixture('policy.pdf'), 'ticket.pdf', 'application/pdf', null, true), ...$with])->assertStatus($status);

    $status === 200 ?: $response->assertExactJson(['code' => 'expense_refused', 'fields' => ['overrun_reason' => 'Este gasto pasa de lo que permite su política. Cuéntenos por qué se pasó.']]);
    expect($line->fresh()?->overrun_reason)->toBe($kept);
})->with([
    'without why' => [[], 422, null],
    'with why' => [['overrun_reason' => 'Era de noche'], 200, 'Era de noche'],
]);

it('puts its receipt on a line of the person\'s advance kept without one, and then the proof can be sent', function (): void {
    $advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $line = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id, 'amount_cents' => 350_00]);

    appReimbursementPost("requests/{$advance->id}/lines/{$line->id}/receipt", ['receipt' => new UploadedFile(draftsFixture('photo.jpg'), 'ticket.jpg', null, null, true)])
        ->assertOk()->assertJsonPath('line.receipts', ['photo']);

    expect($this->getJson('/api/worker/v1/companies/'.$this->tenant->slug."/expenses/requests/{$advance->id}", ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.$this->token])->json())
        ->toMatchArray(['missingReceipts' => 0, 'canSubmitProof' => true]);
});

it('changes the receipt of a line of a reimbursement rejected in review, or takes it off, and nothing rejected is left', function (string $what): void {
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $rejected = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->taxi->id, 'amount_cents' => 350_00, 'status' => LineStatus::Rejected, 'rejection_reason' => 'El ticket no se lee', 'photo_path' => 'receipts/old.jpg', 'receipt_sha256' => hash('sha256', (string) Str::uuid())]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->taxi->id, 'photo_path' => 'receipts/other.jpg', 'receipt_sha256' => hash('sha256', (string) Str::uuid())]);

    $what === 'receipt'
        ? appReimbursementPost("requests/{$request->id}/lines/{$rejected->id}/receipt", ['receipt' => new UploadedFile(draftsFixture('photo.jpg'), 'ticket.jpg', null, null, true)])->assertOk()->assertJsonPath('line.status', 'pending')
        : appReimbursementPost("requests/{$request->id}/lines/{$rejected->id}/remove")->assertNoContent();

    expect(ExpenseLine::query()->where('request_id', $request->id)->where('status', LineStatus::Rejected)->exists())->toBeFalse();
})->with(['receipt', 'remove']);

it('says why it cannot change the receipt of a line', function (Closure $line, array $with, string $field, string $message): void {
    $found = $line();

    appReimbursementPost("requests/{$found->request_id}/lines/{$found->id}/receipt", $with)->assertUnprocessable()->assertExactJson(['code' => 'expense_refused', 'fields' => [$field => $message]]);
})->with([
    'nothing sent' => [fn () => appReimbursementAdvance(), [], 'receipt', 'Agregue la foto o el PDF del comprobante, o el XML de la factura.'],
    'of a request already in review' => [fn () => tap(appReimbursementAdvance(), fn (ExpenseLine $line) => ExpenseRequest::query()->whereKey($line->request_id)->update(['status' => RequestStatus::InReview])), ['receipt' => new UploadedFile(dirname(__DIR__, 2).'/Fixtures/photo.jpg', 'ticket.jpg', null, null, true)], 'request', 'Esta solicitud ya no admite cambios.'],
]);

it('takes a line off the person\'s advance', function (): void {
    $line = appReimbursementAdvance();

    appReimbursementPost("requests/{$line->request_id}/lines/{$line->id}/remove")->assertNoContent();
    expect($line->fresh())->toBeNull();
});

it('says why it cannot take a line off', function (RequestStatus $status, string $message): void {
    $request = ExpenseRequest::factory()->reimbursement()->status($status)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $line = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->taxi->id, 'status' => LineStatus::Rejected, 'rejection_reason' => 'El ticket no se lee']);

    appReimbursementPost("requests/{$request->id}/lines/{$line->id}/remove")->assertUnprocessable()->assertExactJson(['code' => 'expense_refused', 'fields' => ['request' => $message]]);
})->with([
    'its only line, rejected in review' => [RequestStatus::InReview, 'Es el único gasto. Si ya no aplica, cancele la solicitud.'],
    'a request already approved' => [RequestStatus::Approved, 'Esta solicitud ya no admite cambios.'],
]);

it('does not know a line of another request, nor a request of somebody else', function (string $what): void {
    $line = appReimbursementAdvance();
    $other = appReimbursementAdvance();
    $theirs = ExpenseRequest::factory()->create(['tenant_id' => $this->tenant->id]);
    $path = match ($what) {
        'receipt' => "requests/{$other->request_id}/lines/{$line->id}/receipt",
        'remove' => "requests/{$other->request_id}/lines/{$line->id}/remove",
        'cancel' => "requests/{$theirs->id}/cancel",
    };

    appReimbursementPost($path, ['receipt' => new UploadedFile(draftsFixture('photo.jpg'), 'ticket.jpg', null, null, true)])->assertNotFound()->assertExactJson(['code' => 'not_found']);
    expect($line->fresh()?->photo_path)->toBe('receipts/old.jpg')
        ->and($theirs->fresh()?->status)->not->toBe(RequestStatus::Cancelled);
})->with(['receipt', 'remove', 'cancel']);

it('asks for a recent proof to cancel, to change a receipt and to take a line off', function (): void {
    $line = appReimbursementAdvance();
    $this->travel(6)->minutes();

    appReimbursementPost("requests/{$line->request_id}/cancel")->assertForbidden()->assertExactJson(['code' => 'proof_required']);
    appReimbursementPost("requests/{$line->request_id}/lines/{$line->id}/receipt", ['receipt' => new UploadedFile(draftsFixture('photo.jpg'), 'ticket.jpg', null, null, true)])->assertForbidden();
    appReimbursementPost("requests/{$line->request_id}/lines/{$line->id}/remove")->assertForbidden();
    expect($line->fresh()?->photo_path)->toBe('receipts/old.jpg');
});
