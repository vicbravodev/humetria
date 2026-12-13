<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Expenses\Jobs\ExpenseDraftsOnLeave;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Notifications\ExpenseDraftsOnLeave as ExpenseDraftsOnLeaveMail;
use App\Modules\Expenses\Support\ExpenseNotifier;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(ExpenseDraftsOnLeave::class, ExpenseDraftsOnLeaveMail::class, ExpenseNotifier::class);

/*
 * The notice to HR (whoever manages the organization) and accounting that a person left with expenses they kept to ask for
 * later and never asked for (plan «Por enviar», §5, P4): their name, how many, the total and the day they go, so the
 * company can count them in what it owes; never what they were. It reads everything again when it runs.
 */

beforeEach(function (): void {
    // Friday 20 November 2026, 01:10 in Mexico City: the nightly cleanup found that Ana left yesterday.
    $this->travelTo('2026-11-20 07:10:00');
    workIn($this->tenant = Tenant::factory()->create(['trade_name' => 'Autopartes Demo', 'slug' => 'autopartes']));
    $office = WorkCenter::factory()->for($this->tenant)->create();
    ExpenseCenter::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $office->id]);
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $office->id, 'name' => 'Ana Solís', 'email' => 'ana@autopartes.test',
        'deactivated_at' => '2026-11-19 20:00:00', 'terminated_on' => '2026-11-19']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    Notification::fake();
});

/**
 * An expense Ana kept, whose leaving HR and accounting were told of tonight.
 *
 * @param  array<string, mixed>  $attributes
 */
function keptOnLeave(int $cents, array $attributes = []): ExpenseDraft
{
    return ExpenseDraft::factory()->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'amount_cents' => $cents, 'description' => 'Taxi al aeropuerto de Saltillo',
        'touched_at' => '2026-11-10 18:00:00', 'leave_noticed_at' => '2026-11-20 07:10:00', ...$attributes]);
}

function tellOfAnasLeave(User $member): void
{
    ExpenseDraftsOnLeave::dispatchSync(test()->tenant->id, test()->ana->id, $member->id);
}

it('runs after the commit and is retried twice, a minute and five minutes later', function (): void {
    $job = new ExpenseDraftsOnLeave('tenant', 'person', 1);

    expect($job)->toBeInstanceOf(ShouldQueueAfterCommit::class)
        ->and($job->tries)->toBe(3)
        ->and($job->backoff)->toBe([60, 300]);
});

it('tells HR, as the panel does, the name, how many, the total and the day they go, never what they were', function (): void {
    keptOnLeave(350_00);
    keptOnLeave(1_200_50, ['photo_path' => 'receipts/ticket.jpg']);
    $hr = $this->hr;

    tellOfAnasLeave($hr);

    Notification::assertSentOnDemand(ExpenseDraftsOnLeaveMail::class, function (ExpenseDraftsOnLeaveMail $mail, array $channels, AnonymousNotifiable $notifiable) use ($hr): bool {
        $message = $mail->toMail($notifiable);
        $html = (string) $message->render();

        expect($notifiable->routes['mail'])->toBe($hr->email)
            ->and($channels)->toBe(['mail'])
            ->and($message->subject)->toBe('Ana Solís se dio de baja con 2 gastos por enviar')
            ->and($message->actionText)->toBe('Abrir el panel')
            ->and($message->actionUrl)->toBe(route('tenant.dashboard', 'autopartes'))
            ->and($html)->toContain("Hola, {$hr->name}")
            ->toContain("Ana Solís se dio de baja y tenía 2 gastos en «Por enviar», por \$1,550.50\u{A0}MXN en total, que no llegó a pedir.")
            ->toContain('Se borrarán con sus comprobantes el sábado 19 de diciembre y no se podrán recuperar. Si la empresa le debe algo, tenlo en cuenta en su finiquito.')
            ->not->toContain('Saltillo')->not->toContain('350.00')->not->toContain('1,200.50')->not->toContain('usted');

        return true;
    });
});

it('speaks of one expense as one', function (): void {
    keptOnLeave(350_00);

    tellOfAnasLeave($this->hr);

    Notification::assertSentOnDemand(ExpenseDraftsOnLeaveMail::class, function (ExpenseDraftsOnLeaveMail $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $message = $mail->toMail($notifiable);

        expect($message->subject)->toBe('Ana Solís se dio de baja con 1 gasto por enviar')
            ->and((string) $message->render())->toContain("Ana Solís se dio de baja y tenía 1 gasto en «Por enviar», por \$350.00\u{A0}MXN, que no llegó a pedir.")
            ->toContain('Se borrará con sus comprobantes el sábado 19 de diciembre y no se podrá recuperar.');

        return true;
    });
});

it('gives the day of the first one to go when they were told of at different nights', function (): void {
    // Left a month and a half ago, told when Gastos was back on: the 7 days rule, from the first night told.
    $this->ana->forceFill(['terminated_on' => '2026-10-01'])->save();
    keptOnLeave(350_00, ['leave_noticed_at' => '2026-11-19 07:10:00']);
    keptOnLeave(350_00);

    tellOfAnasLeave($this->hr);

    Notification::assertSentOnDemand(ExpenseDraftsOnLeaveMail::class, fn (ExpenseDraftsOnLeaveMail $mail, array $channels, AnonymousNotifiable $notifiable): bool => str_contains((string) $mail->toMail($notifiable)->render(), 'el jueves 26 de noviembre'));
});

it('tells accounting too', function (): void {
    keptOnLeave(350_00);
    $carla = accountantOf($this->tenant);

    tellOfAnasLeave($carla);

    Notification::assertSentOnDemand(ExpenseDraftsOnLeaveMail::class, fn (ExpenseDraftsOnLeaveMail $mail, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === $carla->email);
});

it('tells nobody what is no longer true when it runs', function (Closure $arrange): void {
    keptOnLeave(350_00);
    $member = $arrange() ?? $this->hr;

    tellOfAnasLeave($member);

    Notification::assertNothingSent();
})->with([
    'back at work' => [function (): void {
        test()->ana->forceFill(['deactivated_at' => null, 'terminated_on' => null])->save();
    }],
    'nothing told of' => [function (): void {
        ExpenseDraft::query()->update(['leave_noticed_at' => null]);
    }],
    'nothing kept' => [function (): void {
        ExpenseDraft::query()->delete();
    }],
    'company without Gastos' => [function (): void {
        resolve(CompanyModules::class)->syncPlan(test()->tenant->id, ['vacations'], CarbonImmutable::now(config()->string('app.display_timezone')));
    }],
    'work center without Gastos' => [function (): void {
        ExpenseCenter::query()->delete();
    }],
    'no longer one who is told' => [fn () => memberOf(test()->tenant, TenantRole::Viewer)],
    'the person who left' => [fn () => tap(memberOf(test()->tenant, TenantRole::Hr), fn (User $user) => $user->forceFill(['email' => 'ANA@autopartes.test'])->save())],
]);

it('tells each one who manages the organization and each one of accounting, once, never the person who left', function (): void {
    Queue::fake();
    $owner = ownerOf($this->tenant);
    $carla = accountantOf($this->tenant);
    $ana = memberOf($this->tenant, TenantRole::Hr);
    $ana->forceFill(['email' => 'ana@autopartes.test'])->save();
    $viewer = memberOf($this->tenant, TenantRole::Viewer);

    resolve(ExpenseNotifier::class)->draftsOnLeave($this->tenant->id, $this->ana->id);

    $told = Queue::pushed(ExpenseDraftsOnLeave::class)->map(fn (ExpenseDraftsOnLeave $job): array => [$job->tenantId, $job->employeeId, $job->userId, $job->delay])->all();
    expect($told)->toEqualCanonicalizing([
        [$this->tenant->id, $this->ana->id, $owner->id, null],
        [$this->tenant->id, $this->ana->id, $this->hr->id, null],
        [$this->tenant->id, $this->ana->id, $carla->id, null],
    ])->and(array_column($told, 2))->not->toContain($viewer->id);
});

it('tells the owner once when the owner is also the one left to approve as accounting', function (): void {
    Queue::fake();
    $owner = ownerOf($this->tenant);

    resolve(ExpenseNotifier::class)->draftsOnLeave($this->tenant->id, $this->ana->id);

    expect(Queue::pushed(ExpenseDraftsOnLeave::class)->map(fn (ExpenseDraftsOnLeave $job): int => $job->userId)->all())->toEqualCanonicalizing([$owner->id, $this->hr->id]);
});
