<?php

declare(strict_types=1);

use App\Modules\Expenses\Actions\CancelRequest;
use App\Modules\Expenses\Actions\RouteRequests;
use App\Modules\Expenses\Actions\UndoPayment;
use App\Modules\Expenses\Actions\UndoReceiptReview;
use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\OverdueResolution;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Jobs\ExpenseDecided;
use App\Modules\Expenses\Jobs\ExpenseProofReminder;
use App\Modules\Expenses\Jobs\ExpenseReceiptRejected;
use App\Modules\Expenses\Jobs\ExpenseToApprove;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Notifications\ExpenseDecided as ExpenseDecidedMail;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Models\SentNotice;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(ExpenseToApprove::class, ExpenseDecided::class, ExpenseProofReminder::class, ExpenseReceiptRejected::class);

/*
 * The notices of Gastos reach the person by mail, as always, and also by WhatsApp when the company reaches them there
 * (decision 1): a notice with the company and the amount, whose button opens their expenses (or their team's).
 */

beforeEach(function (): void {
    $this->travelTo('2026-11-20 18:00:00');
    workIn($this->tenant = whatsAppFirstCompany(['trade_name' => 'Autopartes Demo', 'slug' => 'autopartes']));
    $this->boss = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'beto@autopartes.test', 'mobile' => '+528186875760']);
    $this->ana = Employee::factory()->reportingTo($this->boss)->create(['email' => 'ana@autopartes.test', 'mobile' => '+528186875767']);
    Notification::fake();
    Queue::fake();
});

/** @param  array<string, mixed>  $attributes */
function anaExpense(RequestStatus $status, array $attributes = [], bool $reimbursement = false): ExpenseRequest
{
    $factory = ExpenseRequest::factory();

    return ($reimbursement ? $factory->reimbursement() : $factory)->status($status)
        ->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'approver_employee_id' => test()->boss->id, 'amount_cents' => 4_200_50, ...$attributes]);
}

function sentNotice(): SentNotice
{
    return SentNotice::query()->sole();
}

it('tells the manager a request is theirs to answer, with its amount, and opens the requests of their team', function (): void {
    $request = anaExpense(RequestStatus::AwaitingManager);

    app()->call([new ExpenseToApprove($this->tenant->id, $request->id, $this->boss->id), 'handle']);

    expect(whatsAppNotices())->toBe([['expense_to_approve_v1', $this->boss->id, ['Autopartes Demo', '$4,200.50']]])
        ->and(sentNotice()->route_name)->toBe('portal.expenses.team.show')
        ->and(sentNotice()->subject_id)->toBe($request->id);
});

it('a manager who no longer has the step is told nothing', function (): void {
    $request = anaExpense(RequestStatus::AwaitingManager);
    $other = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'mobile' => '+528186875761']);

    app()->call([new ExpenseToApprove($this->tenant->id, $request->id, $other->id), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertNothingSent();
});

it('tells the person what became of their request, with its amount, and opens their expenses', function (RequestStatus $status, bool $reimbursement, array $attributes, string $template, array $words): void {
    $request = anaExpense($status, $attributes, $reimbursement);

    app()->call([new ExpenseDecided($this->tenant->id, $request->id, $status), 'handle']);

    expect(whatsAppNotices())->toBe([[$template, $this->ana->id, ['Autopartes Demo', ...$words]]])
        ->and(sentNotice()->route_name)->toBe('portal.expenses.show')
        ->and(sentNotice()->subject_id)->toBe($request->id);
    Notification::assertSentOnDemandTimes(ExpenseDecidedMail::class, 1);
})->with([
    'rejected' => [RequestStatus::Rejected, false, [], 'expense_rejected_v1', ['$4,200.50']],
    'advance released' => [RequestStatus::Released, false, ['released_cents' => 4_000_00], 'expense_advance_released_v1', ['$4,000.00', 'miércoles 25 de noviembre']],
    'reimbursement approved' => [RequestStatus::Approved, true, [], 'expense_approved_v1', ['$4,200.50']],
    'reimbursement paid' => [RequestStatus::Settled, true, [], 'expense_paid_v1', ['$4,200.50']],
]);

it('tells the person, by mail too, that their reimbursement was paid, with what was paid of it', function (): void {
    $request = anaExpense(RequestStatus::Settled, reimbursement: true);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'amount_cents' => 1_245_00, 'accepted_cents' => 1_000_00, 'status' => LineStatus::Accepted, 'photo_path' => 'receipts/a.jpg']);

    app()->call([new ExpenseDecided($this->tenant->id, $request->id, RequestStatus::Settled), 'handle']);

    expect(whatsAppNotices())->toBe([['expense_paid_v1', $this->ana->id, ['Autopartes Demo', '$3,955.50']]]);
    Notification::assertSentOnDemand(ExpenseDecidedMail::class, function (ExpenseDecidedMail $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $message = $mail->toMail($notifiable);

        return $message->subject === 'Su reembolso fue pagado'
            && str_contains((string) $message->render(), "Contabilidad registró el pago de \$3,955.50\u{A0}MXN de su reembolso de \$4,200.50\u{A0}MXN.");
    });
});

it('tells the person, by mail, that all of their reimbursement was paid', function (): void {
    $request = anaExpense(RequestStatus::Settled, reimbursement: true);

    app()->call([new ExpenseDecided($this->tenant->id, $request->id, RequestStatus::Settled), 'handle']);

    Notification::assertSentOnDemand(ExpenseDecidedMail::class, fn (ExpenseDecidedMail $mail, array $channels, AnonymousNotifiable $notifiable): bool => str_contains((string) $mail->toMail($notifiable)->render(), "Contabilidad registró el pago de su reembolso de \$4,200.50\u{A0}MXN."));
});

/** An advance of Ana of $5,000.00 given, of which accounting accepted $4,200.00: she owes $800.00. */
function anaOwesOfAdvance(RequestStatus $status = RequestStatus::Approved): ExpenseRequest
{
    $advance = anaExpense($status, ['amount_cents' => 5_000_00, 'released_cents' => 5_000_00]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'request_id' => $advance->id, 'amount_cents' => 4_200_00, 'status' => LineStatus::Accepted, 'photo_path' => 'receipts/a.jpg']);

    return $advance;
}

it('tells the person what they owe of their advance once its proof was accepted', function (): void {
    $advance = anaOwesOfAdvance();

    app()->call([new ExpenseDecided($this->tenant->id, $advance->id, RequestStatus::Approved), 'handle']);

    expect(whatsAppNotices())->toBe([['expense_return_due_v1', $this->ana->id, ['$800.00', 'Autopartes Demo']]])
        ->and(sentNotice()->route_name)->toBe('portal.expenses.show');
    Notification::assertSentOnDemandTimes(ExpenseDecidedMail::class, 1);
});

it('tells the person who cancelled a given advance, by mail and WhatsApp, what they owe, besides accounting', function (): void {
    $advance = anaOwesOfAdvance(RequestStatus::InReview);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'amount_cents' => 800_00, 'status' => LineStatus::Rejected, 'rejection_reason' => 'No es de este viaje.', 'photo_path' => 'receipts/b.jpg']);

    resolve(CancelRequest::class)->handle($advance->id, Decider::requester($this->ana->id));

    Queue::assertPushed(ExpenseDecided::class, 1);
    Queue::assertPushed(ExpenseDecided::class, fn (ExpenseDecided $job): bool => $job->requestId === $advance->id && $job->status === RequestStatus::Approved && $job->cancelled);

    app()->call([new ExpenseDecided($this->tenant->id, $advance->id, RequestStatus::Approved, cancelled: true), 'handle']);

    expect(whatsAppNotices())->toBe([['expense_return_due_v1', $this->ana->id, ['$800.00', 'Autopartes Demo']]]);
    Notification::assertSentOnDemand(ExpenseDecidedMail::class, function (ExpenseDecidedMail $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $message = $mail->toMail($notifiable);

        return $message->subject === 'Debe devolver parte de su anticipo'
            && str_contains((string) $message->render(), "Usted canceló su anticipo de \$5,000.00\u{A0}MXN. Debe devolver \$800.00\u{A0}MXN.");
    });
});

it('tells the person how their advance was settled', function (array $attributes, string $how): void {
    $advance = anaExpense(RequestStatus::Settled, ['amount_cents' => 5_000_00, 'released_cents' => 4_000_00, ...$attributes]);

    app()->call([new ExpenseDecided($this->tenant->id, $advance->id, RequestStatus::Settled), 'handle']);

    expect(whatsAppNotices())->toBe([['expense_settled_v1', $this->ana->id, ['$4,000.00', 'Autopartes Demo', $how]]])
        ->and(sentNotice()->route_name)->toBe('portal.expenses.show');
    Notification::assertSentOnDemandTimes(ExpenseDecidedMail::class, 1);
})->with([
    'proven to the cent' => [[], 'comprobación completa'],
    'cancelled proven to the cent' => [['returned_cents' => 0], 'comprobación completa'],
    'returned' => [['returned_cents' => 800_00], 'devolución'],
    'overdue, returned' => [['overdue_at' => '2026-11-19 06:50:00', 'overdue_resolution' => OverdueResolution::Returned, 'returned_cents' => 4_000_00], 'devolución'],
    'overdue, by payroll' => [['overdue_at' => '2026-11-19 06:50:00', 'overdue_resolution' => OverdueResolution::Payroll], 'descuento por nómina'],
    'overdue, as income' => [['overdue_at' => '2026-11-19 06:50:00', 'overdue_resolution' => OverdueResolution::Income], 'registro como ingreso'],
]);

it('pays a reimbursement approved up to its cap: the notice says what is paid', function (): void {
    $request = anaExpense(RequestStatus::Approved, reimbursement: true);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'amount_cents' => 1_245_00, 'accepted_cents' => 1_000_00, 'status' => LineStatus::Accepted, 'photo_path' => 'receipts/a.jpg']);

    app()->call([new ExpenseDecided($this->tenant->id, $request->id, RequestStatus::Approved), 'handle']);

    expect(whatsAppNotices())->toBe([['expense_approved_v1', $this->ana->id, ['Autopartes Demo', '$3,955.50']]]);
});

it('the person who has no email gets the WhatsApp', function (): void {
    $this->ana->update(['email' => null]);
    $request = anaExpense(RequestStatus::Rejected);

    app()->call([new ExpenseDecided($this->tenant->id, $request->id, RequestStatus::Rejected), 'handle']);

    expect(whatsAppNotices())->toBe([['expense_rejected_v1', $this->ana->id, ['Autopartes Demo', '$4,200.50']]]);
    Notification::assertNotSentTo(new AnonymousNotifiable, ExpenseDecidedMail::class);
});

it('a request that moved on since, or a person who left, is told nothing', function (): void {
    $request = anaExpense(RequestStatus::Rejected);
    app()->call([new ExpenseDecided($this->tenant->id, $request->id, RequestStatus::Released), 'handle']);
    $this->ana->update(['deactivated_at' => now()]);
    app()->call([new ExpenseDecided($this->tenant->id, $request->id, RequestStatus::Rejected), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertNothingSent();
});

it('tells the person nothing of a decision accounting undid before the notice went out, nor of the undo (C-29)', function (Closure $decide): void {
    $carla = accountantOf($this->tenant);
    [$job, $undo] = $decide($carla);

    $undo();
    app()->call([$job, 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertNothingSent();
    Queue::assertNothingPushed();
})->with([
    'a reimbursement paid' => [function ($carla): array {
        $request = anaExpense(RequestStatus::Settled, [], true);

        return [new ExpenseDecided(test()->tenant->id, $request->id, RequestStatus::Settled), fn () => resolve(UndoPayment::class)->handle($request->id, Decider::accountant($carla->id), 'Se marcó antes de tiempo.')];
    }],
    'a receipt rejected' => [function ($carla): array {
        $request = anaExpense(RequestStatus::InReview, [], true);
        $line = ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'request_id' => $request->id, 'status' => LineStatus::Rejected, 'rejection_reason' => 'Ilegible', 'photo_path' => 'receipts/a.jpg', 'reviewed_at' => now()]);

        return [new ExpenseReceiptRejected(test()->tenant->id, $line->id), fn () => resolve(UndoReceiptReview::class)->handle($line->id, Decider::accountant($carla->id), 'Sí se lee.')];
    }],
]);

it('reminds the person of the proof of their advance, and tells them when it is overdue', function (bool $overdue, array $attributes, string $template, array $words): void {
    $request = anaExpense(RequestStatus::Released, ['released_cents' => 4_000_00, ...$attributes]);

    app()->call([new ExpenseProofReminder($this->tenant->id, $request->id, $overdue), 'handle']);

    expect(whatsAppNotices())->toBe([[$template, $this->ana->id, $words]])
        ->and(sentNotice()->route_name)->toBe('portal.expenses.show')
        ->and(sentNotice()->subject_id)->toBe($request->id);
})->with([
    'due soon' => [false, [], 'expense_proof_due_v1', ['$4,000.00', 'Autopartes Demo', 'miércoles 25 de noviembre']],
    'overdue' => [true, ['overdue_at' => '2026-11-26 06:50:00'], 'expense_proof_overdue_v1', ['$4,000.00', 'Autopartes Demo']],
]);

it('tells the person a receipt was rejected, about the line', function (): void {
    $request = anaExpense(RequestStatus::InReview);
    $line = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'status' => LineStatus::Rejected, 'rejection_reason' => 'Ilegible', 'photo_path' => 'receipts/a.jpg']);

    app()->call([new ExpenseReceiptRejected($this->tenant->id, $line->id), 'handle']);

    expect(whatsAppNotices())->toBe([['expense_receipt_rejected_v1', $this->ana->id, ['Autopartes Demo']]])
        ->and(sentNotice()->route_name)->toBe('portal.expenses.show')
        ->and(sentNotice()->subject_id)->toBe($line->id);
});

it('holds the reminders of the nightly routine until 8 in the morning', function (): void {
    workIn($tenant = Tenant::factory()->create());
    $director = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $boss = Employee::factory()->reportingTo($director)->create();
    $ana = Employee::factory()->reportingTo($boss)->create();
    $made = ['tenant_id' => $tenant->id, 'employee_id' => $ana->id];
    ExpenseRequest::factory()->status(RequestStatus::Released)->create([...$made, 'proof_due_on' => '2026-11-09']);
    ExpenseRequest::factory()->status(RequestStatus::Released)->create([...$made, 'proof_due_on' => '2026-11-03']);
    $waiting = ExpenseRequest::factory()->create([...$made, 'approver_employee_id' => $boss->id, 'step_started_on' => '2026-11-04']);
    $boss->forceFill(['deactivated_at' => now(), 'terminated_on' => '2026-11-04'])->save();
    // Thursday 5 November 2026, 00:50 in Mexico City.
    $this->travelTo('2026-11-05 06:50:00');

    resolve(RouteRequests::class)->handle();

    $eight = CarbonImmutable::parse('2026-11-05 08:00:00', 'America/Mexico_City')->getTimestamp();
    $held = fn ($job): bool => $job->delay instanceof DateTimeInterface && $job->delay->getTimestamp() === $eight;
    Queue::assertPushed(ExpenseProofReminder::class, fn (ExpenseProofReminder $job): bool => ! $job->overdue && $held($job));
    Queue::assertPushed(ExpenseProofReminder::class, fn (ExpenseProofReminder $job): bool => $job->overdue && $held($job));
    Queue::assertPushed(ExpenseToApprove::class, fn (ExpenseToApprove $job): bool => $job->requestId === $waiting->id && $job->managerId === $director->id && $held($job));
});

it('does not hold what a person moves, even at night', function (): void {
    $this->travelTo('2026-11-05 06:50:00');
    $request = anaExpense(RequestStatus::AwaitingManager);

    resolve(App\Modules\Expenses\Support\ExpenseNotifier::class)->moved($request);

    Queue::assertPushed(ExpenseToApprove::class, fn (ExpenseToApprove $job): bool => $job->delay === null);
});
