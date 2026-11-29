<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Jobs\ExpenseNeedsOwner;
use App\Modules\Expenses\Jobs\ExpenseOverdueAlert;
use App\Modules\Expenses\Jobs\ExpenseProofReminder;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Notifications\ExpenseNeedsOwner as ExpenseNeedsOwnerMail;
use App\Modules\Expenses\Notifications\ExpenseOverdueAlert as ExpenseOverdueAlertMail;
use App\Modules\Expenses\Notifications\ExpenseProofReminder as ExpenseProofReminderMail;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

mutates(ExpenseProofReminder::class, ExpenseProofReminderMail::class, ExpenseOverdueAlert::class, ExpenseOverdueAlertMail::class, ExpenseNeedsOwner::class, ExpenseNeedsOwnerMail::class);

// The emails of the daily routine (diseño §5.4 and §5.6): jobs that read the request again when they run, so one that
// changed in between tells nobody what is no longer true. Never with the reason.

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create(['trade_name' => 'Autopartes Demo', 'slug' => 'autopartes']));
    $this->travelTo('2026-11-20 06:50:00');
    Notification::fake();
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Solís', 'email' => 'ana@autopartes.test']);
});

/**
 * An advance of Ana of $4,200.50, given and to be proven by Wednesday 25 November.
 *
 * @param  array<string, mixed>  $attributes
 */
function advanceToProve(array $attributes = []): ExpenseRequest
{
    return ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'amount_cents' => 4_200_50, 'released_cents' => 4_200_50, 'reason' => 'Visita al cliente de Saltillo', ...$attributes]);
}

it('runs after the commit and is retried twice, a minute and five minutes later', function (string $job): void {
    $instance = (new ReflectionClass($job))->newInstanceWithoutConstructor();

    expect($instance)->toBeInstanceOf(ShouldQueueAfterCommit::class)
        ->and($instance->tries)->toBe(3)
        ->and($instance->backoff)->toBe([60, 300]);
})->with([ExpenseProofReminder::class, ExpenseOverdueAlert::class, ExpenseNeedsOwner::class]);

it('reminds the person, as usted, of the day their proof is due', function (): void {
    $request = advanceToProve();

    ExpenseProofReminder::dispatchSync($this->tenant->id, $request->id, false);

    Notification::assertSentOnDemand(ExpenseProofReminderMail::class, function (ExpenseProofReminderMail $mail, array $channels, AnonymousNotifiable $notifiable) use ($request): bool {
        $message = $mail->toMail($notifiable);

        expect($notifiable->routes['mail'])->toBe('ana@autopartes.test')
            ->and($message->subject)->toBe('Compruebe su anticipo antes del miércoles 25 de noviembre')
            ->and($message->actionUrl)->toBe(route('portal.expenses.requests.show', ['tenant' => 'autopartes', 'request' => $request->id]))
            ->and((string) $message->render())->toContain('Hola, Ana Solís')->toContain("Su anticipo de \$4,200.50\u{A0}MXN debe comprobarse a más tardar el miércoles 25 de noviembre.")->not->toContain('Saltillo');

        return true;
    });
});

it('tells the person, as usted, that their advance went past its day', function (): void {
    advanceToProve(['overdue_at' => now()]);

    ExpenseProofReminder::dispatchSync($this->tenant->id, ExpenseRequest::query()->sole()->id, true);

    Notification::assertSentOnDemand(ExpenseProofReminderMail::class, function (ExpenseProofReminderMail $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $message = $mail->toMail($notifiable);

        expect($message->subject)->toBe('Su anticipo venció sin comprobar')
            ->and((string) $message->render())->toContain("El plazo para comprobar su anticipo de \$4,200.50\u{A0}MXN venció el miércoles 25 de noviembre.");

        return true;
    });
});

it('tells the person and accounting of an advance in review past its day that waits on the person, until a receipt is replaced', function (): void {
    $carla = memberOf($this->tenant, TenantRole::Accounting);
    $request = advanceToProve(['status' => RequestStatus::InReview, 'overdue_at' => now()]);
    $line = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'status' => LineStatus::Rejected, 'rejection_reason' => 'La foto no se lee.']);

    ExpenseProofReminder::dispatchSync($this->tenant->id, $request->id, true);
    ExpenseOverdueAlert::dispatchSync($this->tenant->id, $request->id, $carla->id);

    Notification::assertSentOnDemandTimes(ExpenseProofReminderMail::class, 1);
    Notification::assertSentOnDemandTimes(ExpenseOverdueAlertMail::class, 1);

    $line->update(['status' => LineStatus::Pending, 'rejection_reason' => null]);
    ExpenseProofReminder::dispatchSync($this->tenant->id, $request->id, true);
    ExpenseOverdueAlert::dispatchSync($this->tenant->id, $request->id, $carla->id);

    Notification::assertSentOnDemandTimes(ExpenseProofReminderMail::class, 1);
    Notification::assertSentOnDemandTimes(ExpenseOverdueAlertMail::class, 1);
});

it('reminds nobody of an advance proven since, no longer overdue, or of a person without email or who left', function (Closure $arrange, bool $overdue): void {
    $request = advanceToProve(['overdue_at' => $overdue ? now() : null]);
    $arrange($request);

    ExpenseProofReminder::dispatchSync($this->tenant->id, $request->id, $overdue);

    Notification::assertNothingSent();
})->with([
    'proof sent' => [fn (ExpenseRequest $request) => $request->update(['status' => RequestStatus::InReview]), false],
    'overdue since the reminder' => [fn (ExpenseRequest $request) => $request->update(['overdue_at' => now()]), false],
    'resolved' => [fn (ExpenseRequest $request) => $request->update(['status' => RequestStatus::Settled, 'settled_at' => now(), 'overdue_resolution' => 'payroll']), true],
    'without email' => [fn () => test()->ana->update(['email' => null]), false],
    'left' => [fn () => test()->ana->forceFill(['deactivated_at' => now(), 'terminated_on' => '2026-11-19'])->save(), false],
]);

it('tells the person and accounting, in words of its own, that an advance past its day waits on a rejected receipt being replaced', function (): void {
    $carla = memberOf($this->tenant, TenantRole::Accounting);
    $request = advanceToProve(['status' => RequestStatus::InReview, 'overdue_at' => now()]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'status' => LineStatus::Rejected, 'rejection_reason' => 'La foto no se lee.']);

    ExpenseProofReminder::dispatchSync($this->tenant->id, $request->id, true);
    ExpenseOverdueAlert::dispatchSync($this->tenant->id, $request->id, $carla->id);

    Notification::assertSentOnDemand(ExpenseProofReminderMail::class, function (ExpenseProofReminderMail $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $message = $mail->toMail($notifiable);

        expect($message->subject)->toBe('Su anticipo venció con un comprobante por reemplazar')
            ->and((string) $message->render())->toContain("El plazo para comprobar su anticipo de \$4,200.50\u{A0}MXN venció el miércoles 25 de noviembre y tiene un comprobante rechazado sin reemplazar.")
            ->toContain('Reemplácelo o quítelo desde su portal')->not->toContain('súbalos cuanto antes')->not->toContain('La foto no se lee.');

        return true;
    });
    Notification::assertSentOnDemand(ExpenseOverdueAlertMail::class, function (ExpenseOverdueAlertMail $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $html = (string) $mail->toMail($notifiable)->render();

        expect($html)->toContain("El anticipo de \$4,200.50\u{A0}MXN de Ana Solís venció el miércoles 25 de noviembre con un comprobante rechazado que no ha reemplazado.")
            ->not->toContain('venció sin comprobar');

        return true;
    });
});

it('tells someone of accounting, tuteando, that an advance went past its day, never with the reason', function (): void {
    $carla = memberOf($this->tenant, TenantRole::Accounting);
    $carla->forceFill(['name' => 'Carla Paz', 'email' => 'carla@autopartes.test'])->save();
    $request = advanceToProve(['overdue_at' => now()]);

    ExpenseOverdueAlert::dispatchSync($this->tenant->id, $request->id, $carla->id);

    Notification::assertSentOnDemand(ExpenseOverdueAlertMail::class, function (ExpenseOverdueAlertMail $mail, array $channels, AnonymousNotifiable $notifiable) use ($request): bool {
        $message = $mail->toMail($notifiable);

        expect($notifiable->routes['mail'])->toBe('carla@autopartes.test')
            ->and($message->subject)->toBe("Venció el anticipo de \$4,200.50\u{A0}MXN de Ana Solís")
            ->and($message->actionUrl)->toBe(route('tenant.expenses.requests.show', ['autopartes', $request->id]))
            ->and((string) $message->render())->toContain('Hola, Carla Paz')->toContain('Registra cómo se resolvió')->not->toContain('Saltillo');

        return true;
    });
});

it('tells accounting nothing of an advance resolved since, or when they no longer approve or asked for it', function (Closure $arrange): void {
    $carla = memberOf($this->tenant, TenantRole::Accounting);
    $request = advanceToProve(['overdue_at' => now()]);
    $arrange($request, $carla);

    ExpenseOverdueAlert::dispatchSync($this->tenant->id, $request->id, $carla->id);

    Notification::assertNothingSent();
})->with([
    'resolved' => [fn (ExpenseRequest $request) => $request->update(['status' => RequestStatus::Settled, 'settled_at' => now(), 'overdue_resolution' => 'income'])],
    'asked for it' => [fn (ExpenseRequest $request, User $carla) => test()->ana->update(['email' => $carla->email])],
    'no longer approves' => [fn (ExpenseRequest $request, User $carla) => DB::table('model_has_roles')->where('model_id', $carla->id)->delete()],
]);

it('tells the owner, tuteando, what accounting has not resolved, never with the reason', function (): void {
    $owner = ownerOf($this->tenant);
    $owner->forceFill(['name' => 'Olga Ríos', 'email' => 'olga@autopartes.test'])->save();
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'amount_cents' => 4_200_50, 'reason' => 'Visita al cliente de Saltillo']);

    ExpenseNeedsOwner::dispatchSync($this->tenant->id, $request->id, RequestStatus::InReview, $owner->id);

    Notification::assertSentOnDemand(ExpenseNeedsOwnerMail::class, function (ExpenseNeedsOwnerMail $mail, array $channels, AnonymousNotifiable $notifiable) use ($request): bool {
        $message = $mail->toMail($notifiable);

        expect($notifiable->routes['mail'])->toBe('olga@autopartes.test')
            ->and($message->subject)->toBe("Contabilidad no ha resuelto el reembolso de \$4,200.50\u{A0}MXN de Ana Solís")
            ->and($message->actionUrl)->toBe(route('tenant.expenses.requests.show', ['autopartes', $request->id]))
            ->and((string) $message->render())->toContain('Hola, Olga Ríos')->toContain('Como dueño puedes decidir en su lugar')->not->toContain('Saltillo');

        return true;
    });
});

it('tells the owner nothing of a request accounting decided since', function (): void {
    $owner = ownerOf($this->tenant);
    $request = ExpenseRequest::factory()->status(RequestStatus::AwaitingAccounting)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'kind' => RequestKind::Advance]);
    $request->update(['status' => RequestStatus::Rejected]);

    ExpenseNeedsOwner::dispatchSync($this->tenant->id, $request->id, RequestStatus::AwaitingAccounting, $owner->id);

    Notification::assertNothingSent();
});
