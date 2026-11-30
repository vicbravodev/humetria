<?php

declare(strict_types=1);

use App\Modules\Organization\Events\EmployeeDeactivated;
use App\Modules\Organization\Models\Employee;
use App\Modules\Surveys\Actions\CancelInvitation;
use App\Modules\Surveys\Enums\InvitationStatus;
use App\Modules\Surveys\Jobs\SendInvitations;
use App\Modules\Surveys\Listeners\CancelOnDeactivation;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Notifications\SurveyInvitation;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

mutates(CancelInvitation::class, CancelOnDeactivation::class);

/*
 * A person who stops working in the company while an application by roster of theirs is scheduled or open: their invitation
 * is cancelled, so nothing still in the queue reaches them, their link dies and no reminder goes to them. What they already
 * answered stays: nothing ties it to them in an anonymous survey.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-02 03:00:00', 'UTC'));
    Notification::fake();
    $this->tenant = surveysCompany();
    $this->owner = ownerOf($this->tenant);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->employee = staffOf($this->tenant, $this->plant, 1)->first();
    /** An invitation of the employee to an application of `$state`. */
    $this->invitationTo = fn (string $state, array $attributes = []): Invitation => Invitation::factory()->create([
        'tenant_id' => $this->tenant->id,
        'application_id' => Application::factory()->roster()->{$state}()->create(['tenant_id' => $this->tenant->id])->id,
        'employee_id' => $this->employee->id,
        'invitation_status' => InvitationStatus::Queued,
        'invitation_batch' => (string) Str::uuid(),
        'invited_at' => null,
        ...$attributes,
    ]);
});

it('cancels the invitation of someone deactivated before answering, of an open or a scheduled application, and logs it', function (): void {
    $open = ($this->invitationTo)('open');
    $scheduled = ($this->invitationTo)('scheduled');
    Log::spy();

    $this->actingAs($this->owner)->post(route('tenant.employees.deactivate', [$this->tenant, $this->employee->id]), departure())->assertRedirect();

    expect($open->refresh()->cancelled)->toBeTrue()
        ->and($scheduled->refresh()->cancelled)->toBeTrue();
    Log::shouldHaveReceived('info')->with('surveys.invitation_cancelled', ['employee_id' => $this->employee->id, 'invitations' => 2])->once();
});

it('sends nothing to them from a job already in the queue', function (): void {
    $invitation = ($this->invitationTo)('open');

    $this->actingAs($this->owner)->post(route('tenant.employees.deactivate', [$this->tenant, $this->employee->id]), departure())->assertRedirect();
    (new SendInvitations($invitation->application_id, (string) $invitation->invitation_batch, [$invitation->id]))->handle();

    Notification::assertSentOnDemandTimes(SurveyInvitation::class, 0);
    expect($invitation->refresh()->token_hash)->toBeNull();
});

it('cancels in the company of the event, whatever company was current', function (): void {
    $invitation = ($this->invitationTo)('open');
    workIn(Tenant::factory()->create());

    event(new EmployeeDeactivated($this->tenant->id, $this->employee->id, now()->toImmutable()));

    expect(Invitation::query()->withoutGlobalScopes()->whereKey($invitation->id)->sole()->cancelled)->toBeTrue();
});

it('keeps what someone already answered, and a closed application, as they were', function (): void {
    $answered = ($this->invitationTo)('open', ['answered' => true]);
    $closed = ($this->invitationTo)('closed');
    $alreadyCancelled = ($this->invitationTo)('open', ['cancelled' => true]);
    $colleague = Invitation::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $answered->application_id]);
    Log::spy();

    $this->actingAs($this->owner)->post(route('tenant.employees.deactivate', [$this->tenant, $this->employee->id]), departure())->assertRedirect();

    expect($answered->refresh()->cancelled)->toBeFalse()
        ->and($closed->refresh()->cancelled)->toBeFalse()
        ->and($colleague->refresh()->cancelled)->toBeFalse()
        ->and($alreadyCancelled->refresh()->cancelled)->toBeTrue();
    Log::shouldNotHaveReceived('info', ['surveys.invitation_cancelled', Mockery::any()]);
});

it('cancels nothing of another person with the same invitations', function (): void {
    $other = Employee::factory()->create(['tenant_id' => $this->tenant->id]);

    expect(resolve(CancelInvitation::class)->handle($other->id))->toBe(0)
        ->and(resolve(CancelInvitation::class)->handle($this->employee->id))->toBe(0);
    ($this->invitationTo)('open');
    expect(resolve(CancelInvitation::class)->handle($this->employee->id))->toBe(1);
});
