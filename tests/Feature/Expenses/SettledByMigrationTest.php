<?php

declare(strict_types=1);

use App\Modules\Expenses\Enums\OverdueResolution;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// How a request was settled (C-29): what accounting may undo of it reads it. The requests settled before it are read from
// what they kept: a reimbursement was paid, an overdue advance resolved, a return confirmed, an advance proven, and one
// settled with nothing returned was cancelled by the person (CancelRequest), never to be undone.

const SETTLED_BY_MIGRATION = 'migrations/2027_03_09_100002_add_settled_by_to_expense_requests.php';

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create());
});

it('reads how each request settled before it was settled, and leaves the rest without one', function (): void {
    $settled = fn (array $attributes = [], bool $reimbursement = false) => ($reimbursement ? ExpenseRequest::factory()->reimbursement() : ExpenseRequest::factory())
        ->status(RequestStatus::Settled)->create(['tenant_id' => $this->tenant->id, ...$attributes]);
    $paid = $settled(reimbursement: true);
    $overdue = $settled(['overdue_at' => '2026-11-26 07:00:00', 'overdue_resolution' => OverdueResolution::Returned, 'returned_cents' => 4_200_00]);
    $returned = $settled(['returned_cents' => 800_00]);
    $cancelled = $settled(['returned_cents' => 0]);
    $proven = $settled();
    $open = ExpenseRequest::factory()->status(RequestStatus::Approved)->create(['tenant_id' => $this->tenant->id]);
    $migration = require database_path(SETTLED_BY_MIGRATION);

    $migration->down();
    $migration->up();

    expect(DB::table('expense_requests')->pluck('settled_by', 'id')->all())->toEqual([
        $paid->id => 'paid', $overdue->id => 'overdue', $returned->id => 'returned', $cancelled->id => 'cancelled', $proven->id => 'proven', $open->id => null,
    ]);
});

it('keeps how it was settled only of a settled request, and only one of the five ways', function (string $status, string $settledBy): void {
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Settled)->create(['tenant_id' => $this->tenant->id]);

    expect(fn () => DB::table('expense_requests')->where('id', $request->id)->update(['status' => $status, 'settled_by' => $settledBy]))->toThrow(QueryException::class);
})->with([
    'approved' => ['approved', 'paid'],
    'unknown' => ['settled', 'forgiven'],
]);
