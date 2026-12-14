<?php

declare(strict_types=1);

use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Contracts\WorkerInvitations;
use App\Modules\WorkerAccess\Jobs\SendWorkerInvitation;
use App\Modules\WorkerAccess\Support\InvitationReach;
use App\Modules\WorkerAccess\Support\LinkInvitations;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

mutates(LinkInvitations::class, InvitationReach::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $plant = WorkCenter::factory()->for($this->tenant)->create();
    $center = ['tenant_id' => $this->tenant->id, 'work_center_id' => $plant->id];
    $this->ana = EmployeeFactory::new()->create([...$center, 'email' => 'ana@acme.test']);
    $this->bob = EmployeeFactory::new()->create([...$center, 'email' => null]);
    $this->carla = EmployeeFactory::new()->create([...$center, 'email' => 'carla@acme.test']);
    $this->gone = EmployeeFactory::new()->deactivated()->create([...$center, 'email' => 'ex@acme.test']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    Queue::fake();
    Log::spy();
});

it('queues one invitation for each person a channel reaches, and counts who it does not reach', function (): void {
    $done = resolve(WorkerInvitations::class)->queue([$this->ana->id, $this->bob->id, $this->carla->id], $this->hr->id);

    expect($done)->toBe(['queued' => 2, 'unreachable' => 1]);
    $queued = [];
    Queue::assertPushed(SendWorkerInvitation::class, function (SendWorkerInvitation $job) use (&$queued): bool {
        $queued[] = $job->employeeId;

        return $job->tenantId === $this->tenant->id && $job->userId === $this->hr->id;
    });
    expect($queued)->toEqualCanonicalizing([$this->ana->id, $this->carla->id]);
    Log::shouldHaveReceived('info')->with('worker_access.invitations_queued', ['queued' => 2, 'unreachable' => 1])->once();
});

it('queues nothing for whoever left or is not of the company', function (): void {
    $other = EmployeeFactory::new()->create(['tenant_id' => Tenant::factory()->create()->id, 'email' => 'otro@acme.test']);

    $done = resolve(WorkerInvitations::class)->queue([$this->gone->id, $other->id], $this->hr->id);

    expect($done)->toBe(['queued' => 0, 'unreachable' => 0]);
    Queue::assertNothingPushed();
});
