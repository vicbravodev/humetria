<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Organization\Actions\PurgeSignupRequests;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;

mutates(PurgeSignupRequests::class);

// Each night, the requests RH decided more than 30 days ago are erased, approved or rejected: an approved person lives on as
// an employee. What still waits is never erased. The bitácora of each company keeps how many, never who. It runs for every
// company, usable or not: data does not outlive its time because of a bill.

beforeEach(function (): void {
    $this->travelTo('2026-12-12 09:55:00');
    $this->tenant = Tenant::factory()->create();
    $this->link = SignupLink::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => WorkCenter::factory()->for($this->tenant)->create()->id]);
});

/** @param  array<string, mixed>  $state */
function decidedSignup(SignupLink $link, string $state, int $daysAgo): SignupRequest
{
    return SignupRequest::factory()->{$state}()->create(['tenant_id' => $link->tenant_id, 'signup_link_id' => $link->id, 'decided_at' => now()->subDays($daysAgo)]);
}

it('erases the requests decided 30 days ago or more and keeps the rest', function (): void {
    $oldApproved = decidedSignup($this->link, 'approved', 31);
    $oldRejected = decidedSignup($this->link, 'rejected', 45);
    $edge = decidedSignup($this->link, 'rejected', 30);
    $recent = decidedSignup($this->link, 'approved', 29);
    $waiting = SignupRequest::factory()->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $this->link->id, 'created_at' => now()->subDays(90)]);
    Log::spy();

    $purged = resolve(PurgeSignupRequests::class)->handle();

    expect($purged)->toBe(3)
        ->and(SignupRequest::query()->withoutGlobalScopes()->pluck('id')->sort()->values()->all())->toBe(collect([$recent->id, $waiting->id])->sort()->values()->all());
    expect(SignupRequest::query()->withoutGlobalScopes()->whereKey([$oldApproved->id, $oldRejected->id, $edge->id])->exists())->toBeFalse();
    Log::shouldHaveReceived('info')->with('signup_request.purged', ['count' => 3])->once();
});

it('writes one entry in each company\'s bitácora with how many, never who', function (): void {
    decidedSignup($this->link, 'approved', 40);
    decidedSignup($this->link, 'rejected', 40);
    $other = Tenant::factory()->suspended()->create();
    decidedSignup(SignupLink::factory()->create(['tenant_id' => $other->id, 'work_center_id' => WorkCenter::factory()->for($other)->create()->id]), 'rejected', 40);

    resolve(PurgeSignupRequests::class)->handle();

    $entries = AuditEntry::query()->where('event', 'signup_request.purged')->orderBy('tenant_id')->get();
    expect($entries)->toHaveCount(2)
        ->and($entries->pluck('metadata', 'tenant_id')->all())->toEqual([$this->tenant->id => ['count' => 2], $other->id => ['count' => 1]])
        ->and($entries->pluck('subject_id')->filter()->all())->toBe([])
        ->and($entries->pluck('actor_id')->filter()->all())->toBe([]);
});

it('writes nothing when there is nothing to erase, and running it again changes nothing', function (): void {
    decidedSignup($this->link, 'approved', 40);

    resolve(PurgeSignupRequests::class)->handle();
    expect(resolve(PurgeSignupRequests::class)->handle())->toBe(0)
        ->and(AuditEntry::query()->where('event', 'signup_request.purged')->count())->toBe(1);
});

it('erases the other companies\' requests even when one of them fails', function (): void {
    Exceptions::fake();
    $broken = Tenant::factory()->create(['id' => '00000000-0000-4000-8000-000000000001']);
    decidedSignup(SignupLink::factory()->create(['tenant_id' => $broken->id, 'work_center_id' => WorkCenter::factory()->for($broken)->create()->id]), 'approved', 40);
    $kept = decidedSignup($this->link, 'approved', 40);
    AuditEntry::creating(function (AuditEntry $entry) use ($broken): void {
        if ($entry->tenant_id === $broken->id) {
            throw new RuntimeException('boom');
        }
    });

    resolve(PurgeSignupRequests::class)->handle();

    Exceptions::assertReported(fn (RuntimeException $failure): bool => $failure->getMessage() === 'boom');
    expect(SignupRequest::query()->withoutGlobalScopes()->whereKey($kept->id)->exists())->toBeFalse()
        ->and(SignupRequest::query()->withoutGlobalScopes()->where('tenant_id', $broken->id)->exists())->toBeTrue();
});

it('keeps the days in the configuration', function (): void {
    config(['organization.signup.retention_days' => 60]);
    $kept = decidedSignup($this->link, 'approved', 45);

    expect(resolve(PurgeSignupRequests::class)->handle())->toBe(0)
        ->and(SignupRequest::query()->withoutGlobalScopes()->whereKey($kept->id)->exists())->toBeTrue();
});
