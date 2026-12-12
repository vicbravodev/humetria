<?php

declare(strict_types=1);

use App\Modules\Expenses\Enums\LinePhase;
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
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Support\SoftDeviceKey;

mutates(AppAdvancesController::class, DraftRefusals::class);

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
