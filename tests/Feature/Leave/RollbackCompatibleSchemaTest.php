<?php

declare(strict_types=1);

use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * A promotion that rolls back changes the images, never the schema (docs/operations/despliegue.md §3): the code of the
 * night before writes leave requests without knowing `working_dates` nor `assigned_on`. Raw SQL: the app of today
 * cannot write as that code does.
 */

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $this->request = LeaveRequest::factory()->approved()->create([
        'tenant_id' => $this->tenant->id, 'starts_on' => '2026-11-09', 'ends_on' => '2026-11-11', 'working_days' => 3,
        'working_dates' => ['2026-11-09', '2026-11-10', '2026-11-11'], 'requested_on' => '2026-11-02', 'assigned_on' => '2026-11-04',
    ]);
});

function rollbackRow(string $id): object
{
    return DB::table('leave_requests')->where('id', $id)->sole();
}

it('takes a request that says nothing of when it reached its manager, as the day it was asked', function (): void {
    $row = (array) rollbackRow($this->request->id);
    $id = (string) Str::uuid7();
    unset($row['assigned_on']);

    DB::table('leave_requests')->insert([...$row, 'id' => $id, 'working_dates' => null, 'starts_on' => '2026-12-07', 'ends_on' => '2026-12-09']);

    expect(rollbackRow($id)->assigned_on)->toBe('2026-11-02');
});

it('keeps the day it was given for it', function (): void {
    expect(rollbackRow($this->request->id)->assigned_on)->toBe('2026-11-04');
});

it('forgets the days it counted when its count is cut without them, so no reader trusts a stale list', function (): void {
    DB::table('leave_requests')->where('id', $this->request->id)->update(['ends_on' => '2026-11-10', 'working_days' => 2]);

    expect(rollbackRow($this->request->id))->working_days->toEqual(2)->working_dates->toBeNull();
});

it('keeps the days counted when they are cut along with the count, or when neither changes', function (): void {
    DB::table('leave_requests')->where('id', $this->request->id)->update(['ends_on' => '2026-11-10', 'working_days' => 2, 'working_dates' => '["2026-11-09","2026-11-10"]']);
    DB::table('leave_requests')->where('id', $this->request->id)->update(['note' => 'x']);

    expect(json_decode((string) rollbackRow($this->request->id)->working_dates))->toBe(['2026-11-09', '2026-11-10']);
});

it('still refuses a list of days that does not match the count it is written with', function (): void {
    DB::table('leave_requests')->where('id', $this->request->id)->update(['working_dates' => '["2026-11-09"]']);
})->throws(QueryException::class, 'leave_requests_working_dates_counted');
