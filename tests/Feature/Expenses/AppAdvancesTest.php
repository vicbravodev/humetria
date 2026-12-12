<?php

declare(strict_types=1);

use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\PaidWith;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Http\Controllers\AppAdvancesController;
use App\Modules\Expenses\Http\Requests\DraftRefusals;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpensePolicyCap;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\AdvanceBalance;
use App\Modules\Expenses\Support\OpenAdvances;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\SoftDeviceKey;

mutates(AppAdvancesController::class, DraftRefusals::class, AdvanceBalance::class, OpenAdvances::class);

/* Advances in the app (plan §8, contract docs/api/gastos.md §4): asked for with the portal's fields and a recent proof that
 * it is the person; what was spent added to it as it is spent, with or without its receipt; its proof sent with a recent
 * proof, every line that cannot go said by its id. */
beforeEach(function (): void {
    draftsCompany();
    Queue::fake();
    $this->key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'public_key' => (new SoftDeviceKey)->publicKey()]);
    $this->token = AppSessions::open($this->key)['token'];
});

/** @param  array<string, mixed>  $body */
function appAdvancesPostJson(string $path, array $body = []): TestResponse
{
    return test()->postJson('/api/worker/v1/companies/'.test()->tenant->slug.'/expenses/'.$path, $body, ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token]);
}

/** @return array<string, mixed> */
function appAdvanceAsked(array $with = []): array
{
    return ['reason' => 'Visita a la planta de Monterrey', 'starts_on' => '2026-11-20', 'ends_on' => '2026-11-22', 'lines' => [['category_id' => test()->hotel->id, 'amount' => '4000'], ['category_id' => test()->taxi->id, 'amount' => '350.50']], ...$with];
}

it('asks for an advance with the fields of the portal: several lines, a project and its days', function (): void {
    $project = ExpenseProject::factory()->create(['tenant_id' => $this->tenant->id]);

    $id = appAdvancesPostJson('advances', appAdvanceAsked(['project_id' => $project->id, 'kind' => 'reimbursement']))
        ->assertCreated()->assertHeader('Cache-Control', 'no-store, private')->json('id');

    $advance = ExpenseRequest::query()->findOrFail($id);
    expect($advance->only(['kind', 'employee_id', 'project_id', 'amount_cents', 'reason']))->toBe(['kind' => RequestKind::Advance, 'employee_id' => $this->ana->id, 'project_id' => $project->id, 'amount_cents' => 4_350_50, 'reason' => 'Visita a la planta de Monterrey'])
        ->and([$advance->starts_on->toDateString(), $advance->ends_on->toDateString()])->toBe(['2026-11-20', '2026-11-22'])
        ->and(ExpenseLine::query()->where('request_id', $id)->orderBy('amount_cents')->get()->map(fn (ExpenseLine $line): array => [$line->phase, $line->category_id, $line->amount_cents])->all())->toBe([
            [LinePhase::Estimate, $this->taxi->id, 350_50],
            [LinePhase::Estimate, $this->hotel->id, 4_000_00],
        ]);
});

it('keeps why a line goes past the policy, and asks for it on its line', function (?string $why, int $status): void {
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $policy->id, 'category_id' => $this->taxi->id, 'max_cents' => 300_00]);

    $response = appAdvancesPostJson('advances', appAdvanceAsked(['lines' => [['category_id' => $this->hotel->id, 'amount' => '4000'], ['category_id' => $this->taxi->id, 'amount' => '350.50', 'overrun_reason' => $why]]]))->assertStatus($status);

    $status === 201
        ? expect(ExpenseLine::query()->where('category_id', $this->taxi->id)->sole()->overrun_reason)->toBe($why)
        : $response->assertExactJson(['code' => 'expense_refused', 'fields' => ['lines.1.overrun_reason' => 'Este gasto pasa de lo que permite su política. Cuéntenos por qué se pasó.']]);
})->with([
    'with why' => ['Era de noche', 201],
    'without' => [null, 422],
]);

it('says by field what was sent wrong, as the portal does', function (array $with, string $field, string $message): void {
    appAdvancesPostJson('advances', appAdvanceAsked($with))->assertUnprocessable()->assertJson(['code' => 'expense_refused', 'fields' => [$field => $message]]);
    expect(ExpenseRequest::query()->count())->toBe(0);
})->with([
    'no lines' => [['lines' => []], 'lines', 'Agregue al menos un concepto con su monto.'],
    'no category' => [['lines' => [['amount' => '100']]], 'lines.0.category_id', 'Elija la categoría de este concepto.'],
    'the last day before the first' => [['ends_on' => '2026-11-19'], 'ends_on', 'El campo fecha de fin debe ser una fecha posterior o igual a fecha de inicio.'],
]);

it('says the person has an advance still open where the company blocks another', function (): void {
    ExpenseSetting::query()->updateOrCreate(['tenant_id' => $this->tenant->id], ['block_open_advances' => true]);
    ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    appAdvancesPostJson('advances', appAdvanceAsked())->assertUnprocessable()->assertExactJson(['code' => 'expense_refused', 'fields' => ['request' => 'Tiene un anticipo abierto: en aprobación, sin comprobar o por devolver. Resuélvalo antes de pedir otro.']]);
});

it('asks for no advance where the person\'s center has Gastos off, and says it is frozen', function (): void {
    ExpenseCenter::query()->delete();

    appAdvancesPostJson('advances', appAdvanceAsked())->assertUnprocessable()->assertExactJson(['code' => 'center_disabled', 'fields' => ['request' => DraftRefusals::FROZEN]]);
});

it('asks for a recent proof that it is the person to ask for an advance', function (): void {
    $this->travel(6)->minutes();

    appAdvancesPostJson('advances', appAdvanceAsked())->assertForbidden()->assertExactJson(['code' => 'proof_required']);
    expect(ExpenseRequest::query()->count())->toBe(0);
});

/** @param  array<string, mixed>  $body */
function appAdvancesPost(string $path, array $body = []): TestResponse
{
    return test()->post('/api/worker/v1/companies/'.test()->tenant->slug.'/expenses/'.$path, $body, ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token, 'Accept' => 'application/json']);
}

/** Ana's advance of $5,000 whose money was given. */
function appAdvanceReleased(): ExpenseRequest
{
    return ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'amount_cents' => 5_000_00, 'released_cents' => 5_000_00]);
}

/** @return array<string, mixed> */
function appSpent(array $with = []): array
{
    return ['amount' => '350', 'category_id' => test()->taxi->id, 'spent_on' => '2026-11-17', 'description' => 'Del aeropuerto', ...$with];
}

it('adds what was spent to the advance under the id the phone gave it, with its receipt or none yet', function (array $with, array $receipts): void {
    $advance = appAdvanceReleased();
    $id = (string) Str::uuid();

    $line = appAdvancesPost("requests/{$advance->id}/lines", appSpent(['id' => $id, ...$with]))->assertCreated()->assertHeader('Cache-Control', 'no-store, private')->json('line');

    expect($line)->toMatchArray(['id' => $id, 'amount' => '350.00', 'receipts' => $receipts])
        ->and(ExpenseLine::query()->whereKey($id)->sole()->only(['request_id', 'paid_with']))->toBe(['request_id' => $advance->id, 'paid_with' => PaidWith::CompanyCard]);
})->with([
    'with the photo of its ticket' => [['paid_with' => 'company_card', 'receipt' => new UploadedFile(dirname(__DIR__, 2).'/Fixtures/photo.jpg', 'ticket.jpg', null, null, true)], ['photo']],
    'without its receipt yet' => [['paid_with' => 'company_card'], []],
]);

it('gives back what it added under the same id, with the session alone, past the time of a proof', function (): void {
    $advance = appAdvanceReleased();
    $id = (string) Str::uuid();
    appAdvancesPost("requests/{$advance->id}/lines", appSpent(['id' => $id]))->assertCreated();
    $this->travel(10)->minutes();

    appAdvancesPost("requests/{$advance->id}/lines", appSpent(['id' => $id, 'amount' => '999']))->assertOk()->assertJsonPath('line.amount', '350.00');
    expect(ExpenseLine::query()->where('request_id', $advance->id)->count())->toBe(1);
});

it('adds nothing to an advance already sent, nor past its last line', function (Closure $advance, string $message): void {
    appAdvancesPost("requests/{$advance()->id}/lines", appSpent())->assertUnprocessable()->assertExactJson(['code' => 'expense_refused', 'fields' => ['request' => $message]]);
})->with([
    'sent for review' => [fn () => tap(appAdvanceReleased())->update(['status' => RequestStatus::InReview]), 'Este anticipo ya no admite gastos: ya se envió a revisión.'],
    'full' => [fn () => tap(appAdvanceReleased(), fn (ExpenseRequest $advance) => ExpenseLine::factory()->actual()->count(20)->create(['tenant_id' => test()->tenant->id, 'request_id' => $advance->id, 'category_id' => test()->taxi->id])), 'Una comprobación lleva a lo más 20 gastos.'],
]);

it('says by field what is wrong with what was spent', function (array $with, string $field, string $message): void {
    $advance = appAdvanceReleased();

    appAdvancesPost("requests/{$advance->id}/lines", appSpent($with))->assertUnprocessable()->assertExactJson(['code' => 'expense_refused', 'fields' => [$field => $message]]);
})->with([
    'no category without an invoice' => [['category_id' => null], 'category_id', 'Elija la categoría de este gasto.'],
    'paid some other way' => [['paid_with' => 'cash'], 'paid_with', 'Elija cómo lo pagó.'],
    'after today' => [['spent_on' => '2026-11-19'], 'spent_on', 'El día del gasto no puede ser después de hoy.'],
]);

it('adds what was spent while the person\'s center has Gastos off: the advance is still to be proven (C-19)', function (): void {
    ExpenseCenter::query()->delete();
    $advance = appAdvanceReleased();

    appAdvancesPost("requests/{$advance->id}/lines", appSpent())->assertCreated();
});

// P14: what the phone kept without signal is never left out for lack of why it goes past; that is asked with the proof.
it('adds what was spent past the policy with its receipt and without why, which the proof then asks by its id', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $advance = appAdvanceReleased();
    $id = (string) Str::uuid();

    appAdvancesPost("requests/{$advance->id}/lines", appSpent(['id' => $id, 'receipt' => new UploadedFile(dirname(__DIR__, 2).'/Fixtures/photo.jpg', 'ticket.jpg', null, null, true)]))->assertCreated();

    expect(ExpenseLine::query()->whereKey($id)->sole()->only(['exceeds_policy', 'overrun_reason']))->toBe(['exceeds_policy' => true, 'overrun_reason' => null]);
    appAdvancesPostJson("requests/{$advance->id}/proof")->assertUnprocessable()->assertExactJson(['code' => 'expense_refused', 'fields' => [
        "lines.{$id}.overrun_reason" => 'Este gasto pasa de lo que permite su política. Cuéntenos por qué se pasó.',
    ]]);
});

it('does not know the advance of somebody else, nor a line of hers elsewhere', function (): void {
    $other = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id]);
    $elsewhere = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => appAdvanceReleased()->id, 'category_id' => $this->taxi->id]);

    appAdvancesPost("requests/{$other->id}/lines", appSpent())->assertNotFound()->assertExactJson(['code' => 'not_found']);
    appAdvancesPost('requests/'.appAdvanceReleased()->id.'/lines', appSpent(['id' => $elsewhere->id]))->assertNotFound()->assertExactJson(['code' => 'not_found']);
});

it('sends the proof of the advance, with why each line goes past the policy by its id', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $advance = appAdvanceReleased();
    $line = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id, 'amount_cents' => 350_00, 'photo_path' => 'receipts/t.jpg']);

    appAdvancesPostJson("requests/{$advance->id}/proof", ['overrun_reasons' => [$line->id => 'Era de noche']])->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertExactJson(['id' => $advance->id]);

    expect($advance->refresh()->status)->toBe(RequestStatus::InReview)
        ->and($line->refresh()->overrun_reason)->toBe('Era de noche');
});

it('says on its line each one still without its receipt or past the policy without why, all at once', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $advance = appAdvanceReleased();
    $past = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id, 'amount_cents' => 350_00, 'spent_on' => '2026-11-09', 'photo_path' => 'receipts/t.jpg']);
    $waiting = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id, 'amount_cents' => 100_00, 'spent_on' => '2026-11-10']);

    appAdvancesPostJson("requests/{$advance->id}/proof")->assertUnprocessable()->assertExactJson(['code' => 'expense_refused', 'fields' => [
        "lines.{$past->id}.overrun_reason" => 'Este gasto pasa de lo que permite su política. Cuéntenos por qué se pasó.',
        "lines.{$waiting->id}.receipt" => 'Este gasto aún no tiene comprobante. Agréguelo para enviar la comprobación.',
    ]]);
});

it('says why the proof cannot go, or the advance cannot be given back whole', function (string $path, Closure $advance, string $message): void {
    appAdvancesPostJson("requests/{$advance()->id}/{$path}")->assertUnprocessable()->assertExactJson(['code' => 'expense_refused', 'fields' => ['request' => $message]]);
})->with([
    'a proof without what was spent' => ['proof', fn () => appAdvanceReleased(), 'Agregue al menos un gasto antes de enviar la comprobación.'],
    'a proof already sent' => ['proof', fn () => tap(appAdvanceReleased())->update(['status' => RequestStatus::InReview]), 'Este anticipo ya no admite gastos: ya se envió a revisión.'],
    'nothing spent after adding some' => ['nothing-spent', fn () => tap(appAdvanceReleased(), fn (ExpenseRequest $advance) => ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'request_id' => $advance->id, 'category_id' => test()->taxi->id])), 'Ya agregó gastos. Quítelos o envíe la comprobación.'],
]);

it('says the person spent nothing of the advance: all of it is to be returned', function (): void {
    $advance = appAdvanceReleased();

    appAdvancesPostJson("requests/{$advance->id}/nothing-spent")->assertOk()->assertExactJson(['id' => $advance->id]);
    expect($advance->refresh()->status)->toBe(RequestStatus::Approved);
});

it('asks for a recent proof to send the proof or say nothing was spent, and knows no advance of somebody else', function (string $path): void {
    $other = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id]);
    appAdvancesPostJson("requests/{$other->id}/{$path}")->assertNotFound()->assertExactJson(['code' => 'not_found']);

    $advance = appAdvanceReleased();
    $this->travel(6)->minutes();

    appAdvancesPostJson("requests/{$advance->id}/{$path}")->assertForbidden()->assertExactJson(['code' => 'proof_required']);
    expect($advance->refresh()->status)->toBe(RequestStatus::Released);
})->with(['proof', 'nothing-spent']);

/** @return array<string, string> */
function appAdvancesHeaders(): array
{
    return ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token, 'Accept' => 'application/json'];
}

it('gives a file of the receipt of a line of the person\'s request, of an advance or a reimbursement, kept by nobody on the way', function (Closure $request, string $kind, string $column, string $path, string $type): void {
    Storage::disk('fake-expense_files')->put($path, 'los bytes');
    $line = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request()->id, 'category_id' => $this->taxi->id, $column => $path]);

    $file = $this->get('/api/worker/v1/companies/'.$this->tenant->slug."/expenses/requests/{$line->request_id}/lines/{$line->id}/file?kind={$kind}", appAdvancesHeaders())
        ->assertOk()
        ->assertHeader('Content-Type', $type)
        ->assertHeader('Content-Disposition', 'attachment; filename="comprobante-'.substr($line->id, 0, 8).'.'.pathinfo($path, PATHINFO_EXTENSION).'"');

    expect($file->streamedContent())->toBe('los bytes')
        ->and($file->headers->get('Cache-Control'))->toContain('no-store');
})->with([
    'the photo of a line of an advance' => [fn () => appAdvanceReleased(), 'photo', 'photo_path', 'receipts/ticket.jpg', 'image/jpeg'],
    'the PDF of a line of a reimbursement' => [fn () => ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id]), 'pdf', 'pdf_path', 'receipts/factura.pdf', 'application/pdf'],
]);

it('gives no kind the line does not have, nor a line of another request, nor of somebody else\'s', function (string $kind, Closure $where): void {
    Storage::disk('fake-expense_files')->put('receipts/ticket.jpg', 'los bytes');
    $line = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => appAdvanceReleased()->id, 'category_id' => $this->taxi->id, 'photo_path' => 'receipts/ticket.jpg']);
    [$request, $found] = $where($line);

    $this->get('/api/worker/v1/companies/'.$this->tenant->slug."/expenses/requests/{$request}/lines/{$found}/file?kind={$kind}", appAdvancesHeaders())->assertNotFound()->assertExactJson(['code' => 'not_found']);
})->with([
    'a PDF it does not have' => ['pdf', fn (ExpenseLine $line): array => [$line->request_id, $line->id]],
    'no kind' => ['', fn (ExpenseLine $line): array => [$line->request_id, $line->id]],
    'under another request of hers' => ['photo', fn (ExpenseLine $line): array => [appAdvanceReleased()->id, $line->id]],
    'of somebody else' => ['photo', fn (ExpenseLine $line): array => tap([$line->request_id, $line->id], fn () => ExpenseRequest::query()->whereKey($line->request_id)->update(['employee_id' => App\Modules\Organization\Models\Employee::factory()->create(['tenant_id' => test()->tenant->id])->id]))],
]);
function appAdvanceDetail(string $id): TestResponse
{
    return test()->getJson('/api/worker/v1/companies/'.test()->tenant->slug."/expenses/requests/{$id}", appAdvancesHeaders())->assertOk();
}

it('says of an advance being proven how much was given, how much the person proved of it and what is left', function (): void {
    $advance = appAdvanceReleased();
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id, 'amount_cents' => 1_200_00, 'photo_path' => 'receipts/t.jpg']);
    // Still waiting for its receipt: spent of the advance all the same.
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id, 'amount_cents' => 300_00]);
    // Paid by the company: none of the advance's money went into it.
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id, 'amount_cents' => 900_00, 'paid_with' => PaidWith::CompanyCard, 'photo_path' => 'receipts/c.jpg']);
    // Rejected by accounting: proves nothing.
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id, 'amount_cents' => 700_00, 'status' => LineStatus::Rejected, 'rejection_reason' => 'Ilegible', 'photo_path' => 'receipts/r.jpg']);

    expect(appAdvanceDetail($advance->id)->json('balance'))->toBe(['released' => '5000.00', 'proven' => '1500.00', 'left' => '3500.00', 'outcome' => null, 'outcomeAmount' => null, 'shortfallId' => null]);
});

it('never says less than nothing is left to prove of an advance spent past what was given', function (): void {
    $advance = appAdvanceReleased();
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id, 'amount_cents' => 5_000_01, 'photo_path' => 'receipts/t.jpg']);

    expect(appAdvanceDetail($advance->id)->json('balance'))->toMatchArray(['proven' => '5000.01', 'left' => '0.00']);
});

it('lets the person send the proof once every line spent of it has its receipt, and says how many still wait for theirs', function (array $receipts, bool $proof, int $missing): void {
    $advance = appAdvanceReleased();
    // An estimate is not spent: it never waits for a receipt.
    ExpenseLine::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id]);

    foreach ($receipts as $receipt) {
        ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id, 'photo_path' => $receipt]);
    }

    expect(appAdvanceDetail($advance->id)->json())->toMatchArray(['canSubmitProof' => $proof, 'missingReceipts' => $missing]);
})->with([
    'nothing spent yet' => [[], false, 0],
    'every line with its receipt' => [['receipts/a.jpg', 'receipts/b.jpg'], true, 0],
    'one still without it' => [['receipts/a.jpg', null], false, 1],
    'two without it' => [[null, null], false, 2],
]);

it('offers saying nothing was spent only of an advance being proven with nothing spent added to it', function (Closure $advance, bool $nothing): void {
    expect(appAdvanceDetail($advance()->id)->json('canDeclareNothing'))->toBe($nothing);
})->with([
    'nothing added' => [fn () => appAdvanceReleased(), true],
    'only what was estimated' => [fn () => tap(appAdvanceReleased(), fn (ExpenseRequest $advance) => ExpenseLine::factory()->create(['tenant_id' => test()->tenant->id, 'request_id' => $advance->id, 'category_id' => test()->taxi->id])), true],
    'something spent, even without its receipt' => [fn () => tap(appAdvanceReleased(), fn (ExpenseRequest $advance) => ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'request_id' => $advance->id, 'category_id' => test()->taxi->id])), false],
    'its money not given yet' => [fn () => ExpenseRequest::factory()->status(RequestStatus::AwaitingAccounting)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id]), false],
    'already sent to review' => [fn () => ExpenseRequest::factory()->status(RequestStatus::InReview)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'released_cents' => 5_000_00]), false],
]);

it('says how an advance ended: what to return, what is paid back, or proven to the cent', function (Closure $close, array $balance): void {
    $advance = appAdvanceReleased();
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id, 'amount_cents' => 4_000_00, 'accepted_cents' => 3_800_00, 'status' => LineStatus::Accepted, 'photo_path' => 'receipts/t.jpg']);
    // Once closed, what still waited for accounting no longer counts: only what it accepted.
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id, 'amount_cents' => 100_00, 'photo_path' => 'receipts/p.jpg']);
    $close($advance);

    $shortfall = ExpenseRequest::query()->where('parent_request_id', $advance->id)->value('id');
    expect(appAdvanceDetail($advance->id)->json('balance'))->toBe([...$balance, 'shortfallId' => $shortfall]);
})->with([
    'to return what was left over' => [fn (ExpenseRequest $advance) => $advance->update(['status' => RequestStatus::Approved]), ['released' => '5000.00', 'proven' => '3800.00', 'left' => '1200.00', 'outcome' => 'return', 'outcomeAmount' => '1200.00']],
    'returned' => [fn (ExpenseRequest $advance) => $advance->update(['status' => RequestStatus::Settled, 'settled_at' => now(), 'returned_cents' => 1_200_00]), ['released' => '5000.00', 'proven' => '3800.00', 'left' => '1200.00', 'outcome' => 'return', 'outcomeAmount' => '1200.00']],
    'paid back what it did not cover' => [function (ExpenseRequest $advance): void {
        $advance->update(['status' => RequestStatus::Settled, 'settled_at' => now(), 'released_cents' => 3_000_00]);
        ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'parent_request_id' => $advance->id, 'amount_cents' => 800_00]);
    }, ['released' => '3000.00', 'proven' => '3800.00', 'left' => '0.00', 'outcome' => 'pay', 'outcomeAmount' => '800.00']],
    'proven to the cent' => [fn (ExpenseRequest $advance) => $advance->update(['status' => RequestStatus::Settled, 'settled_at' => now(), 'released_cents' => 3_800_00]), ['released' => '3800.00', 'proven' => '3800.00', 'left' => '0.00', 'outcome' => 'exact', 'outcomeAmount' => null]],
]);

it('says what is being proven while accounting reviews it, without an outcome yet', function (): void {
    $advance = appAdvanceReleased();
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id, 'amount_cents' => 4_000_00, 'accepted_cents' => 3_800_00, 'status' => LineStatus::Accepted, 'photo_path' => 'receipts/t.jpg']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id, 'amount_cents' => 100_00, 'photo_path' => 'receipts/p.jpg']);
    $advance->update(['status' => RequestStatus::InReview]);

    expect(appAdvanceDetail($advance->id)->json('balance'))->toBe(['released' => '5000.00', 'proven' => '3900.00', 'left' => '1100.00', 'outcome' => null, 'outcomeAmount' => null, 'shortfallId' => null]);
});

it('gives no balance of a reimbursement, nor of an advance whose money was not given yet', function (Closure $request): void {
    expect(appAdvanceDetail($request()->id)->json())->toHaveKey('balance', null);
})->with([
    'a reimbursement' => [fn () => ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id])],
    'an advance waiting for accounting' => [fn () => ExpenseRequest::factory()->status(RequestStatus::AwaitingAccounting)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id])],
]);

function appExpensesHome(): TestResponse
{
    return test()->getJson('/api/worker/v1/companies/'.test()->tenant->slug.'/expenses', appAdvancesHeaders())->assertOk();
}

it('names on the first page each advance of the person being proven, with what is left of it to prove, the nearest day first', function (): void {
    $later = appAdvanceReleased();
    $later->update(['reason' => 'Congreso en Guadalajara', 'proof_due_on' => '2026-12-04']);
    $sooner = appAdvanceReleased();
    $sooner->update(['reason' => 'Visita a la planta de Monterrey', 'proof_due_on' => '2026-12-01']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $sooner->id, 'category_id' => $this->taxi->id, 'amount_cents' => 1_200_00, 'photo_path' => 'receipts/t.jpg']);
    // Still waiting for its receipt: spent of the advance all the same.
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $sooner->id, 'category_id' => $this->taxi->id, 'amount_cents' => 300_00]);
    // Neither what the company paid, nor what accounting rejected, nor what was only estimated.
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $sooner->id, 'category_id' => $this->taxi->id, 'amount_cents' => 900_00, 'paid_with' => PaidWith::CompanyCard, 'photo_path' => 'receipts/c.jpg']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $sooner->id, 'category_id' => $this->taxi->id, 'amount_cents' => 700_00, 'status' => LineStatus::Rejected, 'rejection_reason' => 'Ilegible', 'photo_path' => 'receipts/r.jpg']);
    ExpenseLine::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $sooner->id, 'category_id' => $this->taxi->id, 'amount_cents' => 5_000_00]);
    // Spent past what was given: nothing left, never less.
    $spent = appAdvanceReleased();
    $spent->update(['reason' => 'Feria en Querétaro', 'proof_due_on' => '2026-12-04']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $spent->id, 'category_id' => $this->taxi->id, 'amount_cents' => 5_000_01, 'photo_path' => 'receipts/s.jpg']);
    // Not being proven: waiting for its money, sent to review, or of somebody else.
    ExpenseRequest::factory()->status(RequestStatus::AwaitingAccounting)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    ExpenseRequest::factory()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'released_cents' => 5_000_00]);
    ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => App\Modules\Organization\Models\Employee::factory()->create(['tenant_id' => $this->tenant->id])->id, 'released_cents' => 5_000_00]);

    expect(appExpensesHome()->json('openAdvances'))->toBe([
        ['id' => $sooner->id, 'reason' => 'Visita a la planta de Monterrey', 'released' => '5000.00', 'left' => '3500.00', 'proofDueOn' => '2026-12-01'],
        ...collect([$later, $spent])->sortBy([['created_at', 'asc'], ['id', 'asc']])->map(fn (ExpenseRequest $advance): array => ['id' => $advance->id, 'reason' => $advance->reason, 'released' => '5000.00', 'left' => $advance->is($spent) ? '0.00' : '5000.00', 'proofDueOn' => '2026-12-04'])->values()->all(),
    ]);
});

it('names no advance being proven when the person has none', function (): void {
    expect(appExpensesHome()->json('openAdvances'))->toBe([]);
});

it('says whether the person can ask for an advance: Gastos on in their center, and no advance of theirs still open where the company blocks another', function (Closure $given, bool $can): void {
    $given();

    expect(appExpensesHome()->json('canAskAdvance'))->toBe($can);
})->with([
    'nothing in the way' => [fn () => null, true],
    'Gastos off in their center' => [fn () => ExpenseCenter::query()->delete(), false],
    'an advance open where the company blocks another' => [function (): void {
        ExpenseSetting::query()->updateOrCreate(['tenant_id' => test()->tenant->id], ['block_open_advances' => true]);
        ExpenseRequest::factory()->status(RequestStatus::AwaitingManager)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id]);
    }, false],
    'an advance open where the company allows another' => [fn () => ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id]), true],
    'only a reimbursement open, or an advance closed, where the company blocks another' => [function (): void {
        ExpenseSetting::query()->updateOrCreate(['tenant_id' => test()->tenant->id], ['block_open_advances' => true]);
        ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id]);
        ExpenseRequest::factory()->status(RequestStatus::Settled)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'settled_at' => now()]);
    }, true],
    'an advance of somebody else open where the company blocks another' => [function (): void {
        ExpenseSetting::query()->updateOrCreate(['tenant_id' => test()->tenant->id], ['block_open_advances' => true]);
        ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => test()->tenant->id, 'employee_id' => App\Modules\Organization\Models\Employee::factory()->create(['tenant_id' => test()->tenant->id])->id]);
    }, true],
]);

it('says how many business days after its last day an advance has to be proven, as the company rules it', function (): void {
    expect(appExpensesHome()->json('proofBusinessDays'))->toBe(10);

    ExpenseSetting::query()->updateOrCreate(['tenant_id' => $this->tenant->id], ['proof_business_days' => 7]);

    expect(appExpensesHome()->json('proofBusinessDays'))->toBe(7);
});
