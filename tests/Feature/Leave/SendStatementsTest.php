<?php

declare(strict_types=1);

use App\Modules\Leave\Actions\SendStatements;
use App\Modules\Leave\Jobs\SendStatementReady;
use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeaveStatement;
use App\Modules\Leave\Notifications\StatementReady;
use App\Modules\Leave\Support\SendSummary;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\WorkerAccess\Models\SentNotice;
use App\Modules\WorkerAccess\Models\WorkerAccessLink;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Notifications\WorkerInvitation;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(SendStatements::class, SendStatementReady::class, StatementReady::class, SendSummary::class);

/*
 * What «Enviar constancia» does for each person: whoever already has a key is told their statement is ready (never a new
 * access link); whoever has none is invited to their portal; whoever has a key and nothing to confirm gets nothing.
 */

beforeEach(function (): void {
    workIn($this->tenant = whatsAppFirstCompany(['trade_name' => 'Autopartes Demo', 'slug' => 'autopartes']));
    $this->travelTo('2026-11-02 18:00:00');
    Notification::fake();
    Queue::fake();
    $this->rh = memberOf($this->tenant, TenantRole::Hr);
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Solís', 'email' => 'ana@autopartes.test', 'mobile' => '+528186875767']);
});

function withKey(Employee $person): Employee
{
    WorkerCredential::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id]);

    return $person;
}

function pendingStatement(Employee $person, array $attributes = []): LeaveStatement
{
    $year = 1 + LeaveEntitlement::query()->where('employee_id', $person->id)->count();
    $period = LeaveEntitlement::factory()->create([
        'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'years_of_service' => $year, 'anniversary_on' => (2023 + $year).'-03-15',
    ]);

    return LeaveStatement::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'leave_entitlement_id' => $period->id, 'acknowledged_at' => null, ...$attributes]);
}

function sendStatements(Employee ...$people): array
{
    return get_object_vars(resolve(SendStatements::class)->handle(array_values(array_map(fn (Employee $person): string => $person->id, $people)), test()->rh->id));
}

it('tells whoever has a key that their oldest statement is ready, and issues no access link', function (): void {
    withKey($this->ana);
    $oldest = pendingStatement($this->ana, ['issued_at' => '2025-03-15 12:00:00']);
    pendingStatement($this->ana, ['issued_at' => '2026-03-15 12:00:00']);

    expect(sendStatements($this->ana))->toBe(['notified' => 1, 'invited' => 0, 'covered' => 0, 'unreached' => 0])
        ->and(WorkerAccessLink::query()->count())->toBe(0);
    Queue::assertPushed(SendStatementReady::class, 1);
    Queue::assertPushed(SendStatementReady::class, fn (SendStatementReady $job): bool => $job->tenantId === $this->tenant->id && $job->statementId === $oldest->id);
    Notification::assertNothingSent();
});

it('invites whoever has no key, with or without a statement', function (bool $statement): void {
    if ($statement) {
        pendingStatement($this->ana);
    }

    expect(sendStatements($this->ana))->toBe(['notified' => 0, 'invited' => 1, 'covered' => 0, 'unreached' => 0]);
    Notification::assertSentOnDemandTimes(WorkerInvitation::class, 1);
    Queue::assertNotPushed(SendStatementReady::class);
})->with([true, false]);

it('sends nothing to whoever has a key and nothing to confirm', function (): void {
    withKey($this->ana);
    pendingStatement($this->ana, ['acknowledged_at' => now()]);

    expect(sendStatements($this->ana))->toBe(['notified' => 0, 'invited' => 0, 'covered' => 1, 'unreached' => 0])
        ->and(WorkerAccessLink::query()->count())->toBe(0);
    Notification::assertNothingSent();
    Queue::assertNotPushed(SendStatementReady::class);
});

it('invites whoever only has a revoked key', function (): void {
    WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'revoked_at' => now()]);

    expect(sendStatements($this->ana)['invited'])->toBe(1);
});

it('counts as unreached whoever nothing gets to, and leaves out who left and strangers', function (): void {
    $silent = withKey(Employee::factory()->create(['tenant_id' => $this->tenant->id, 'email' => null, 'mobile' => null]));
    pendingStatement($silent);
    $noMail = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'email' => null, 'mobile' => null]);
    $gone = withKey(Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id]));
    pendingStatement($gone);
    $stranger = Employee::factory()->create();

    expect(sendStatements($silent, $noMail, $gone, $stranger))->toBe(['notified' => 0, 'invited' => 0, 'covered' => 0, 'unreached' => 2]);
    Queue::assertNotPushed(SendStatementReady::class);
    Notification::assertNothingSent();
});

it('reaches by WhatsApp alone only once the template is approved', function (bool $approved): void {
    config(['whatsapp.templates.enabled' => $approved ? ['leave_statement_ready_v1'] : []]);
    $this->ana->update(['email' => null]);
    pendingStatement(withKey($this->ana));

    expect(sendStatements($this->ana)[$approved ? 'notified' : 'unreached'])->toBe(1);
})->with([true, false]);

it('logs the counts and who asked', function (): void {
    pendingStatement(withKey($this->ana));
    Log::spy();

    sendStatements($this->ana);

    Log::shouldHaveReceived('info')->withArgs(fn (string $event, array $context = []): bool => $event === 'leave.statements_sent' && $context === ['notified' => 1, 'invited' => 0, 'covered' => 0, 'unreached' => 0, 'user_id' => $this->rh->id]);
});

it('mails the link of the statement and queues the WhatsApp once Meta approved it', function (): void {
    config(['whatsapp.templates.enabled' => ['leave_statement_ready_v1']]);
    $statement = pendingStatement($this->ana);

    app()->call([new SendStatementReady($this->tenant->id, $statement->id), 'handle']);

    Notification::assertSentOnDemand(StatementReady::class, function (StatementReady $mail, array $channels, AnonymousNotifiable $notifiable) use ($statement): bool {
        $message = $mail->toMail($notifiable);

        return $notifiable->routes === ['mail' => 'ana@autopartes.test'] && $message->subject === 'Su constancia de vacaciones está lista'
            && $message->actionText === 'Ver mi constancia' && $message->actionUrl === route('portal.vacations.statements.show', ['autopartes', $statement->id])
            && str_contains(implode(' ', $message->introLines), 'Autopartes Demo') && $mail->mailBag() === App\Modules\Billing\Contracts\MailBag::ESSENTIAL;
    });
    expect(whatsAppNotices())->toBe([['leave_statement_ready_v1', $this->ana->id, ['Autopartes Demo']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('portal.vacations.show')
        ->and(SentNotice::query()->sole()->subject_id)->toBe($statement->id);
});

it('says nothing of a statement already confirmed, gone, or of someone who left', function (string $case): void {
    $statement = pendingStatement($this->ana, $case === 'confirmed' ? ['acknowledged_at' => now()] : []);

    if ($case === 'left') {
        $this->ana->update(['deactivated_at' => now()]);
    }

    app()->call([new SendStatementReady($this->tenant->id, $case === 'gone' ? (string) Illuminate\Support\Str::uuid() : $statement->id), 'handle']);

    Notification::assertNothingSent();
})->with(['confirmed', 'gone', 'left']);

it('retries the mail twice, after the commit', function (): void {
    $job = new SendStatementReady('t', 's');

    expect($job->tries)->toBe(3)->and($job->backoff)->toBe([60, 300])->and($job)->toBeInstanceOf(ShouldQueueAfterCommit::class);
});

it('tells RH on screen what went to each', function (): void {
    pendingStatement(withKey($this->ana));
    $beto = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'beto@autopartes.test']);
    $caro = withKey(Employee::factory()->create(['tenant_id' => $this->tenant->id]));
    $dani = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'email' => null, 'mobile' => null]);

    $this->actingAs($this->rh)->post(route('tenant.vacations.balances.links', $this->tenant), ['employees' => [$this->ana->id, $beto->id, $caro->id, $dani->id]])
        ->assertRedirect()
        ->assertInertiaFlash('toast.message', 'Se avisó a 1 persona que su constancia está lista. Se envió 1 enlace para crear su acceso, porque aún no lo tiene. 1 ya tiene acceso y nada por confirmar. 1 sin correo: no se le envió nada.');
});

it('words several people, and says when there was nothing to send', function (): void {
    $people = [withKey($this->ana), withKey(Employee::factory()->create(['tenant_id' => $this->tenant->id]))];

    $this->actingAs($this->rh)->post(route('tenant.vacations.balances.links', $this->tenant), ['employees' => array_column($people, 'id')])
        ->assertInertiaFlash('toast.message', '2 ya tienen acceso y nada por confirmar.');
    $this->actingAs($this->rh)->post(route('tenant.vacations.balances.links', $this->tenant), ['employees' => [Employee::factory()->create()->id]])
        ->assertInertiaFlash('toast.message', 'No se envió nada.');

    array_map(fn (Employee $person) => pendingStatement($person), $people);
    $silent = array_map(fn (): string => Employee::factory()->create(['tenant_id' => $this->tenant->id, 'email' => null, 'mobile' => null])->id, [1, 2]);

    $this->actingAs($this->rh)->post(route('tenant.vacations.balances.links', $this->tenant), ['employees' => [...array_column($people, 'id'), ...$silent]])
        ->assertInertiaFlash('toast.message', 'Se avisó a 2 personas que su constancia está lista. 2 sin correo: no se les envió nada.');
});

it('says several invitations went to whoever has no access yet', function (): void {
    $people = [$this->ana->id, Employee::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'beto@autopartes.test'])->id];

    $this->actingAs($this->rh)->post(route('tenant.vacations.balances.links', $this->tenant), ['employees' => $people])
        ->assertInertiaFlash('toast.message', 'Se enviaron 2 enlaces para crear su acceso, porque aún no lo tienen.');
});
