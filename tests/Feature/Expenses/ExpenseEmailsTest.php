<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Expenses\Enums\ApprovalDecision;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Jobs\ExpenseDecided;
use App\Modules\Expenses\Jobs\ExpenseReceiptRejected;
use App\Modules\Expenses\Jobs\ExpenseToAccounting;
use App\Modules\Expenses\Jobs\ExpenseToApprove;
use App\Modules\Expenses\Models\ExpenseApproval;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Notifications\ExpenseDecided as ExpenseDecidedMail;
use App\Modules\Expenses\Notifications\ExpenseReceiptRejected as ExpenseReceiptRejectedMail;
use App\Modules\Expenses\Notifications\ExpenseToApprove as ExpenseToApproveMail;
use App\Modules\Expenses\Notifications\ExpenseToRelease;
use App\Modules\Expenses\Support\ExpenseNotifier;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;

mutates(ExpenseToApprove::class, ExpenseToApproveMail::class, ExpenseToAccounting::class, ExpenseToRelease::class, ExpenseDecided::class, ExpenseDecidedMail::class, ExpenseReceiptRejected::class, ExpenseReceiptRejectedMail::class);
mutates(ExpenseNotifier::class);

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

it('runs after the commit and is retried twice, a minute and five minutes later', function (string $job): void {
    $instance = (new ReflectionClass($job))->newInstanceWithoutConstructor();

    expect($instance)->toBeInstanceOf(ShouldQueueAfterCommit::class)
        ->and($instance->tries)->toBe(3)
        ->and($instance->backoff)->toBe([60, 300]);
})->with([ExpenseToApprove::class, ExpenseToAccounting::class, ExpenseDecided::class]);

it('tells the manager whose it is, as usted, with the kind and the amount and never the reason', function (): void {
    $request = expenseWaitingFor($this->boss);

    ExpenseToApprove::dispatchSync($this->tenant->id, $request->id, $this->boss->id);

    Notification::assertSentOnDemand(ExpenseToApproveMail::class, function (ExpenseToApproveMail $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $message = $mail->toMail($notifiable);
        $html = (string) $message->render();

        expect($notifiable->routes['mail'])->toBe('beto@autopartes.test')
            ->and($message->subject)->toBe("Ana Solís pidió un anticipo de \$4,200.50\u{A0}MXN")
            ->and($message->actionUrl)->toBe(route('portal.expenses.team.show', 'autopartes'))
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

/**
 * A request of Ana that left her managers: with accounting to be released, or in review.
 */
function expenseWithAccounting(RequestKind $kind = RequestKind::Advance): ExpenseRequest
{
    return ExpenseRequest::factory()->state(['kind' => $kind])->status(RequestStatus::withAccounting($kind))->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'amount_cents' => 4_200_50, 'reason' => 'Visita al cliente de Saltillo']);
}

it('tells someone of accounting, tuteando, that an advance is theirs to release, never with the reason', function (): void {
    $carla = memberOf($this->tenant, TenantRole::Accounting);
    $carla->forceFill(['name' => 'Carla Paz', 'email' => 'carla@autopartes.test'])->save();
    $request = expenseWithAccounting();

    ExpenseToAccounting::dispatchSync($this->tenant->id, $request->id, RequestStatus::AwaitingAccounting, $carla->id);

    Notification::assertSentOnDemand(ExpenseToRelease::class, function (ExpenseToRelease $mail, array $channels, AnonymousNotifiable $notifiable) use ($request): bool {
        $message = $mail->toMail($notifiable);
        $html = (string) $message->render();

        expect($notifiable->routes['mail'])->toBe('carla@autopartes.test')
            ->and($message->subject)->toBe("Libera el anticipo de \$4,200.50\u{A0}MXN de Ana Solís")
            ->and($message->actionUrl)->toBe(route('tenant.expenses.requests.show', ['autopartes', $request->id]))
            ->and($html)->toContain('Hola, Carla Paz')->toContain('Te toca liberar el dinero o rechazarlo.')->not->toContain('Saltillo');

        return true;
    });
});

it('tells accounting that a reimbursement is theirs to review', function (): void {
    $carla = memberOf($this->tenant, TenantRole::Accounting);
    $request = expenseWithAccounting(RequestKind::Reimbursement);

    ExpenseToAccounting::dispatchSync($this->tenant->id, $request->id, RequestStatus::InReview, $carla->id);

    Notification::assertSentOnDemand(ExpenseToRelease::class, function (ExpenseToRelease $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $message = $mail->toMail($notifiable);

        expect($message->subject)->toBe("Revisa el reembolso de \$4,200.50\u{A0}MXN de Ana Solís")
            ->and((string) $message->render())->toContain('Te toca revisar sus comprobantes.');

        return true;
    });
});

it('tells accounting, tuteando, that the person cancelled their advance and owes what was not proven, to confirm its return', function (): void {
    $carla = memberOf($this->tenant, TenantRole::Accounting);
    $request = ExpenseRequest::factory()->status(RequestStatus::Approved)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'amount_cents' => 4_200_50, 'released_cents' => 4_200_50, 'released_at' => now(), 'proof_due_on' => '2026-11-25', 'reason' => 'Visita al cliente de Saltillo']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'amount_cents' => 1_200_00, 'status' => LineStatus::Accepted]);

    ExpenseToAccounting::dispatchSync($this->tenant->id, $request->id, RequestStatus::Approved, $carla->id);

    Notification::assertSentOnDemand(ExpenseToRelease::class, function (ExpenseToRelease $mail, array $channels, AnonymousNotifiable $notifiable) use ($request): bool {
        $message = $mail->toMail($notifiable);

        expect($message->subject)->toBe("Ana Solís canceló su anticipo y debe devolver \$3,000.50\u{A0}MXN")
            ->and($message->actionUrl)->toBe(route('tenant.expenses.requests.show', ['autopartes', $request->id]))
            ->and((string) $message->render())->toContain("Ana Solís canceló su anticipo de \$4,200.50\u{A0}MXN y debe devolver \$3,000.50\u{A0}MXN, lo que no se comprobó.")
            ->toContain('Confirma la devolución cuando la recibas.')->not->toContain('Saltillo');

        return true;
    });
});

it('tells accounting nothing when the request moved on, the person no longer approves, or asked for it themself', function (Closure $arrange): void {
    $carla = memberOf($this->tenant, TenantRole::Accounting);
    $request = expenseWithAccounting();
    $arrange($request, $carla);

    ExpenseToAccounting::dispatchSync($this->tenant->id, $request->id, RequestStatus::AwaitingAccounting, $carla->id);

    Notification::assertNothingSent();
})->with([
    'released already' => [fn (ExpenseRequest $request) => $request->forceFill(['status' => RequestStatus::Released, 'released_cents' => 1, 'released_at' => now(), 'proof_due_on' => '2026-11-25'])->save()],
    'no longer accounting' => [fn (ExpenseRequest $request, User $carla) => DB::table('model_has_roles')->where('model_id', $carla->id)->delete()],
    'asked for it' => [function (ExpenseRequest $request, User $carla): void {
        $carla->forceFill(['email' => 'Ana@Autopartes.test'])->save();
        test()->ana->forceFill(['email' => 'ana@autopartes.test'])->save();
    }],
]);

it('tells the person their request was rejected, with the reason they are owed', function (): void {
    test()->ana->forceFill(['email' => 'ana@autopartes.test'])->save();
    $request = ExpenseRequest::factory()->status(RequestStatus::Rejected)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'amount_cents' => 4_200_50]);
    ExpenseApproval::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'approver_employee_id' => $this->boss->id, 'decision' => ApprovalDecision::Rejected, 'reason' => 'Sin presupuesto este mes.']);

    ExpenseDecided::dispatchSync($this->tenant->id, $request->id, RequestStatus::Rejected);

    Notification::assertSentOnDemand(ExpenseDecidedMail::class, function (ExpenseDecidedMail $mail, array $channels, AnonymousNotifiable $notifiable) use ($request): bool {
        $message = $mail->toMail($notifiable);

        expect($notifiable->routes['mail'])->toBe('ana@autopartes.test')
            ->and($message->subject)->toBe('Su solicitud fue rechazada')
            ->and($message->actionUrl)->toBe(route('portal.expenses.requests.show', ['tenant' => 'autopartes', 'request' => $request->id]))
            ->and((string) $message->render())->toContain('Hola, Ana Solís')->toContain("Su solicitud de anticipo de \$4,200.50\u{A0}MXN fue rechazada.")->toContain('Motivo: Sin presupuesto este mes.');

        return true;
    });
});

it('tells the person the money of their advance was released', function (): void {
    test()->ana->forceFill(['email' => 'ana@autopartes.test'])->save();
    $request = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'amount_cents' => 4_200_50, 'released_cents' => 4_200_50]);

    ExpenseDecided::dispatchSync($this->tenant->id, $request->id, RequestStatus::Released);

    Notification::assertSentOnDemand(ExpenseDecidedMail::class, function (ExpenseDecidedMail $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $message = $mail->toMail($notifiable);

        expect($message->subject)->toBe('Su anticipo fue liberado')
            ->and((string) $message->render())->toContain("Contabilidad liberó su anticipo de \$4,200.50\u{A0}MXN.")->not->toContain('Motivo');

        return true;
    });
});

it('tells the person what was given of their advance when accounting released less than was approved', function (): void {
    test()->ana->forceFill(['email' => 'ana@autopartes.test'])->save();
    $request = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'amount_cents' => 4_200_50, 'released_cents' => 3_000_00]);

    ExpenseDecided::dispatchSync($this->tenant->id, $request->id, RequestStatus::Released);

    Notification::assertSentOnDemand(ExpenseDecidedMail::class, fn (ExpenseDecidedMail $mail, array $channels, AnonymousNotifiable $notifiable): bool => str_contains((string) $mail->toMail($notifiable)->render(), "Contabilidad liberó su anticipo de \$3,000.00\u{A0}MXN."));
});

it('tells the person nothing when the request moved on, or they have no email or left', function (Closure $arrange): void {
    test()->ana->forceFill(['email' => 'ana@autopartes.test'])->save();
    $request = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $arrange($request);

    ExpenseDecided::dispatchSync($this->tenant->id, $request->id, RequestStatus::Released);

    Notification::assertNothingSent();
})->with([
    'moved on' => [fn (ExpenseRequest $request) => $request->forceFill(['status' => RequestStatus::Settled, 'settled_at' => now()])->save()],
    'no email' => [fn () => test()->ana->forceFill(['email' => null])->save()],
    'left' => [fn () => test()->ana->forceFill(['deactivated_at' => now(), 'terminated_on' => '2026-11-01'])->save()],
    'unreadable' => [function (): void {
        $roster = resolve(Roster::class);
        test()->mock(Roster::class, fn (MockInterface $mock) => $mock->shouldReceive('find')->andReturnUsing(fn (string $id) => $id === test()->ana->id ? null : $roster->find($id)));
    }],
]);

it('tells accounting, and the owner only when nobody else approves as accounting', function (bool $withAccountant): void {
    $owner = ownerOf($this->tenant);
    $carla = $withAccountant ? memberOf($this->tenant, TenantRole::Accounting) : null;
    Queue::fake();

    resolve(ExpenseNotifier::class)->moved(expenseWithAccounting());

    Queue::assertPushed(ExpenseToAccounting::class, 1);
    Queue::assertPushed(ExpenseToAccounting::class, fn (ExpenseToAccounting $job): bool => $job->userId === ($carla ?? $owner)->id);
})->with(['with an accountant' => [true], 'the owner alone' => [false]]);

it('tells the owner nothing when, by the time it runs, someone of accounting approves', function (): void {
    $owner = ownerOf($this->tenant);
    memberOf($this->tenant, TenantRole::Accounting);
    $request = expenseWithAccounting();

    ExpenseToAccounting::dispatchSync($this->tenant->id, $request->id, RequestStatus::AwaitingAccounting, $owner->id);

    Notification::assertNothingSent();
});

it('tells the owner when the only one of accounting is who asked, since nobody else can decide it', function (): void {
    $owner = ownerOf($this->tenant);
    $owner->forceFill(['email' => 'olga@autopartes.test'])->save();
    $carla = memberOf($this->tenant, TenantRole::Accounting);
    $carla->forceFill(['email' => 'ana@autopartes.test'])->save();
    test()->ana->forceFill(['email' => 'ana@autopartes.test'])->save();
    $request = expenseWithAccounting();
    Queue::fake();

    resolve(ExpenseNotifier::class)->moved($request);

    Queue::assertPushed(ExpenseToAccounting::class, 1);
    Queue::assertPushed(ExpenseToAccounting::class, fn (ExpenseToAccounting $job): bool => $job->userId === $owner->id);

    // The queue is faked to count the jobs: this one runs by hand, as the worker would.
    app()->call([new ExpenseToAccounting($this->tenant->id, $request->id, RequestStatus::AwaitingAccounting, $owner->id), 'handle']);

    Notification::assertSentOnDemand(ExpenseToRelease::class, fn (ExpenseToRelease $mail, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'olga@autopartes.test');
});

// Final ruling #6: the owner who asked, with nobody else approving as accounting, is the one who decides it: they are told.
it('tells the owner who asked when nobody else approves as accounting', function (): void {
    $owner = ownerOf($this->tenant);
    $owner->forceFill(['email' => 'ana@autopartes.test'])->save();
    test()->ana->forceFill(['email' => 'ana@autopartes.test'])->save();
    Queue::fake();

    resolve(ExpenseNotifier::class)->moved(expenseWithAccounting());

    Queue::assertPushed(ExpenseToAccounting::class, 1);
    Queue::assertPushed(ExpenseToAccounting::class, fn (ExpenseToAccounting $job): bool => $job->userId === $owner->id);
});

it('tells the person every receipt of their reimbursement was accepted', function (): void {
    test()->ana->forceFill(['email' => 'ana@autopartes.test'])->save();
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'amount_cents' => 3_350_00]);

    ExpenseDecided::dispatchSync($this->tenant->id, $request->id, RequestStatus::Approved);

    Notification::assertSentOnDemand(ExpenseDecidedMail::class, function (ExpenseDecidedMail $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $message = $mail->toMail($notifiable);

        expect($message->subject)->toBe('Su reembolso fue aprobado')
            ->and((string) $message->render())->toContain("Contabilidad aceptó los comprobantes de su reembolso de \$3,350.00\u{A0}MXN. Queda pendiente su pago.")->not->toContain('Motivo');

        return true;
    });
});

it('tells the person how much of their reimbursement was recognized when a receipt was accepted up to its cap', function (): void {
    test()->ana->forceFill(['email' => 'ana@autopartes.test'])->save();
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'amount_cents' => 1_545_00]);
    $meals = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $meals->id, 'amount_cents' => 1_245_00, 'accepted_cents' => 1_000_00, 'status' => LineStatus::Accepted, 'photo_path' => 'receipts/a.jpg']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $meals->id, 'amount_cents' => 300_00, 'status' => LineStatus::Accepted, 'photo_path' => 'receipts/b.jpg']);

    ExpenseDecided::dispatchSync($this->tenant->id, $request->id, RequestStatus::Approved);

    Notification::assertSentOnDemand(ExpenseDecidedMail::class, function (ExpenseDecidedMail $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        expect((string) $mail->toMail($notifiable)->render())
            ->toContain("Contabilidad aceptó \$1,300.00\u{A0}MXN de su reembolso de \$1,545.00\u{A0}MXN: un comprobante pasaba del tope de su política y se aceptó hasta el tope. Queda pendiente su pago.");

        return true;
    });
});

/** The hotel of Ana's reimbursement, $3,000, rejected by accounting. */
function rejectedReceipt(): ExpenseLine
{
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id]);

    return ExpenseLine::factory()->actual()->create([
        'tenant_id' => test()->tenant->id, 'request_id' => $request->id, 'amount_cents' => 3_000_00, 'status' => LineStatus::Rejected, 'rejection_reason' => 'La factura es de otra fecha.',
        'category_id' => ExpenseCategory::factory()->create(['tenant_id' => test()->tenant->id, 'name' => 'Hospedaje'])->id,
    ]);
}

it('tells the person, as usted, which receipt accounting rejected and why, to replace it or take it out', function (): void {
    test()->ana->forceFill(['email' => 'ana@autopartes.test'])->save();
    $line = rejectedReceipt();

    ExpenseReceiptRejected::dispatchSync($this->tenant->id, $line->id);

    Notification::assertSentOnDemand(ExpenseReceiptRejectedMail::class, function (ExpenseReceiptRejectedMail $mail, array $channels, AnonymousNotifiable $notifiable) use ($line): bool {
        $message = $mail->toMail($notifiable);

        expect($notifiable->routes['mail'])->toBe('ana@autopartes.test')
            ->and($message->subject)->toBe('Contabilidad rechazó un comprobante')
            ->and($message->actionUrl)->toBe(route('portal.expenses.requests.show', ['tenant' => 'autopartes', 'request' => $line->request_id]))
            ->and((string) $message->render())->toContain('Hola, Ana Solís')->toContain("Contabilidad rechazó el comprobante de Hospedaje por \$3,000.00\u{A0}MXN.")
            ->toContain('Motivo: La factura es de otra fecha.')->toContain('Puede reemplazarlo o quitar ese gasto.');

        return true;
    });
});

it('tells the person nothing of a receipt replaced or taken out since, or when they have no email or left', function (Closure $arrange): void {
    test()->ana->forceFill(['email' => 'ana@autopartes.test'])->save();
    $line = rejectedReceipt();
    $arrange($line);

    ExpenseReceiptRejected::dispatchSync($this->tenant->id, $line->id);

    Notification::assertNothingSent();
})->with([
    'replaced' => [fn (ExpenseLine $line) => $line->forceFill(['status' => LineStatus::Pending, 'rejection_reason' => null])->save()],
    'taken out' => [fn (ExpenseLine $line) => $line->delete()],
    'no email' => [fn () => test()->ana->forceFill(['email' => null])->save()],
    'left' => [fn () => test()->ana->forceFill(['deactivated_at' => now(), 'terminated_on' => '2026-11-01'])->save()],
]);

/**
 * Ana's advance of $5,000 whose proof was accepted, in `$status`, with what she proved.
 */
function provenAdvance(RequestStatus $status, int $proven, array $attributes = []): ExpenseRequest
{
    test()->ana->forceFill(['email' => 'ana@autopartes.test'])->save();
    $advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'amount_cents' => 5_000_00]);
    $advance->forceFill(['released_cents' => 5_000_00, 'status' => $status, 'settled_at' => $status === RequestStatus::Settled ? now() : null, ...$attributes])->save();
    ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'request_id' => $advance->id, 'amount_cents' => $proven, 'status' => LineStatus::Accepted]);

    return $advance;
}

function decidedMail(string $requestId, RequestStatus $status): string
{
    ExpenseDecided::dispatchSync(test()->tenant->id, $requestId, $status);
    $rendered = '';

    Notification::assertSentOnDemand(ExpenseDecidedMail::class, function (ExpenseDecidedMail $mail, array $channels, AnonymousNotifiable $notifiable) use (&$rendered): bool {
        $message = $mail->toMail($notifiable);
        $rendered = $message->subject.' | '.$message->render();

        return $notifiable->routes['mail'] === 'ana@autopartes.test';
    });

    return $rendered;
}

it('tells the person how much of their advance they owe once its proof was accepted', function (): void {
    $advance = provenAdvance(RequestStatus::Approved, 4_200_00);

    expect(decidedMail($advance->id, RequestStatus::Approved))->toContain('Debe devolver parte de su anticipo |')
        ->toContain("Contabilidad aceptó la comprobación de su anticipo de \$5,000.00\u{A0}MXN. Debe devolver \$800.00\u{A0}MXN.")
        ->toContain('Contabilidad confirmará cuando lo reciba.');
});

it('tells the person who spent nothing of their advance that they owe all of it', function (): void {
    test()->ana->forceFill(['email' => 'ana@autopartes.test'])->save();
    $advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'amount_cents' => 5_000_00]);
    $advance->forceFill(['status' => RequestStatus::Approved, 'released_cents' => 5_000_00])->save();

    expect(decidedMail($advance->id, RequestStatus::Approved))->toContain('Debe devolver su anticipo |')
        ->toContain("Registramos que no gastó su anticipo de \$5,000.00\u{A0}MXN. Debe devolver \$5,000.00\u{A0}MXN.")
        ->toContain('Contabilidad confirmará cuando lo reciba.')
        ->not->toContain('aceptó');
});

// C-27: spent all of it with the company card or wallet, the person owes all of it, but did spend it.
it('never tells the person who spent their advance on what the company paid that they spent nothing', function (): void {
    $advance = provenAdvance(RequestStatus::Approved, 4_200_00);
    ExpenseLine::query()->where('request_id', $advance->id)->update(['paid_with' => 'company_card']);

    expect(decidedMail($advance->id, RequestStatus::Approved))->toContain('Debe devolver su anticipo |')
        ->toContain("Contabilidad aceptó la comprobación de su anticipo de \$5,000.00\u{A0}MXN. Debe devolver \$5,000.00\u{A0}MXN.")
        ->not->toContain('no gastó');
});

it('tells the person their advance was settled, with what they returned', function (): void {
    $advance = provenAdvance(RequestStatus::Settled, 4_200_00, ['returned_cents' => 800_00]);

    expect(decidedMail($advance->id, RequestStatus::Settled))->toContain('Su anticipo quedó liquidado |')
        ->toContain("Su anticipo de \$5,000.00\u{A0}MXN quedó liquidado.")
        ->toContain("Contabilidad confirmó que devolvió \$800.00\u{A0}MXN.")
        ->not->toContain('Faltaron');
});

it('tells the person their advance was settled and the missing part is reimbursed apart', function (): void {
    $advance = provenAdvance(RequestStatus::Settled, 5_600_00);
    ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'approver_employee_id' => $this->boss->id, 'parent_request_id' => $advance->id, 'amount_cents' => 600_00]);

    expect(decidedMail($advance->id, RequestStatus::Settled))->toContain("Faltaron \$600.00\u{A0}MXN: se los reembolsaremos en una solicitud aparte. Le avisaremos cuando esté aprobada.")
        ->not->toContain('devolvió');
});
