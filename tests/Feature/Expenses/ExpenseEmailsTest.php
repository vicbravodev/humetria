<?php

declare(strict_types=1);

use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Jobs\ExpenseToApprove;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Notifications\ExpenseToApprove as ExpenseToApproveMail;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;

mutates(ExpenseToApprove::class, ExpenseToApproveMail::class);

// The email to the manager whose it is to answer (H05): a job, queued once the request is saved, that reads the request again
// when it runs, so one that changed in between tells nobody what is no longer true.

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create(['trade_name' => 'Autopartes Demo', 'slug' => 'autopartes']));
    $this->travelTo('2026-11-02 18:00:00');
    Notification::fake();
    $this->boss = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Beto Ruiz', 'email' => 'beto@autopartes.test']);
    $this->ana = Employee::factory()->reportingTo($this->boss)->create(['name' => 'Ana Solís']);
});

function expenseWaitingFor(Employee $manager, RequestStatus $status = RequestStatus::AwaitingManager): ExpenseRequest
{
    return ExpenseRequest::factory()->status($status)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'approver_employee_id' => $manager->id, 'amount_cents' => 4_200_50, 'reason' => 'Visita al cliente de Saltillo']);
}

it('runs after the commit and is retried twice, a minute and five minutes later', function (): void {
    $instance = (new ReflectionClass(ExpenseToApprove::class))->newInstanceWithoutConstructor();

    expect($instance)->toBeInstanceOf(ShouldQueueAfterCommit::class)
        ->and($instance->tries)->toBe(3)
        ->and($instance->backoff)->toBe([60, 300]);
});

it('tells the manager whose it is, as usted, with the kind and the amount and never the reason', function (): void {
    $request = expenseWaitingFor($this->boss);

    ExpenseToApprove::dispatchSync($this->tenant->id, $request->id, $this->boss->id);

    Notification::assertSentOnDemand(ExpenseToApproveMail::class, function (ExpenseToApproveMail $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $message = $mail->toMail($notifiable);
        $html = (string) $message->render();

        expect($notifiable->routes['mail'])->toBe('beto@autopartes.test')
            ->and($message->subject)->toBe('Ana Solís pidió un anticipo de $4,200.50')
            ->and($message->actionUrl)->toBe(route('portal.expenses.show', 'autopartes'))
            ->and($html)->toContain('Hola, Beto Ruiz')->toContain('Le toca a usted revisarlo.')->not->toContain('Saltillo');

        return true;
    });
});

it('tells nobody when the request moved on before the email went out', function (RequestStatus $status): void {
    $request = expenseWaitingFor($this->boss, $status);

    ExpenseToApprove::dispatchSync($this->tenant->id, $request->id, $this->boss->id);

    Notification::assertNothingSent();
})->with([RequestStatus::AwaitingAccounting, RequestStatus::Rejected, RequestStatus::Cancelled]);

it('tells nobody when another manager has it now, or the manager has no email or left', function (Closure $manager): void {
    $request = expenseWaitingFor(Employee::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'otro@autopartes.test']));
    $request->forceFill(['approver_employee_id' => $manager()->id])->save();

    ExpenseToApprove::dispatchSync($this->tenant->id, $request->id, $this->boss->id);

    Notification::assertNothingSent();
})->with([
    'another manager' => [fn () => Employee::factory()->create(['tenant_id' => test()->tenant->id, 'email' => 'dora@autopartes.test'])],
    'no email' => [fn () => tap(test()->boss, fn (Employee $boss) => $boss->forceFill(['email' => null])->save())],
    'left' => [fn () => tap(test()->boss, fn (Employee $boss) => $boss->forceFill(['deactivated_at' => now(), 'terminated_on' => '2026-11-01'])->save())],
]);

it('tells nobody about a request that no longer exists', function (): void {
    ExpenseToApprove::dispatchSync($this->tenant->id, '00000000-0000-4000-8000-000000000000', $this->boss->id);

    Notification::assertNothingSent();
});

it('tells nobody when the person who asked can no longer be read, rather than naming the manager as them', function (): void {
    $request = expenseWaitingFor($this->boss);
    $roster = resolve(Roster::class);
    $this->mock(Roster::class, fn (MockInterface $mock) => $mock->shouldReceive('findMany')->andReturnUsing(fn (array $ids): array => array_diff_key($roster->findMany($ids), [$this->ana->id => true])));

    ExpenseToApprove::dispatchSync($this->tenant->id, $request->id, $this->boss->id);

    Notification::assertNothingSent();
});
