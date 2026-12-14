<?php

declare(strict_types=1);

use App\Modules\Expenses\Jobs\ExpenseDraftsPruneWarning;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Notifications\ExpenseDraftsPruneWarning as ExpenseDraftsPruneWarningMail;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\SentNotice;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

mutates(ExpenseDraftsPruneWarning::class, ExpenseDraftsPruneWarningMail::class);

/*
 * The warning to the person that the expenses they keep to ask for later and have not changed in almost 90 days are
 * dropped in 7 days (plan «Por enviar», §5, P5): by mail and, once Meta approves its template, by WhatsApp. It reads the
 * expenses again when it runs, at 8 in the morning: one the person revived since tells nothing.
 */

beforeEach(function (): void {
    // Friday 20 November 2026, 8 in the morning in Mexico City: the nightly cleanup warned at 01:10.
    $this->travelTo('2026-11-20 14:00:00');
    workIn($this->tenant = whatsAppFirstCompany(['trade_name' => 'Autopartes Demo', 'slug' => 'autopartes']));
    $office = WorkCenter::factory()->for($this->tenant)->create();
    ExpenseCenter::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $office->id]);
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $office->id, 'name' => 'Ana Solís', 'email' => 'ana@autopartes.test', 'mobile' => '+528186875767']);
    Notification::fake();
});

/**
 * An expense Ana keeps, untouched since Friday 28 August and warned today at 01:10 in Mexico City.
 *
 * @param  array<string, mixed>  $attributes
 */
function warnedDraft(array $attributes = []): ExpenseDraft
{
    return ExpenseDraft::factory()->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'description' => 'Taxi al aeropuerto de Saltillo',
        'touched_at' => '2026-08-28 18:00:00', 'prune_warned_at' => '2026-11-20 07:10:00', ...$attributes]);
}

function warnAna(): void
{
    ExpenseDraftsPruneWarning::dispatchSync(test()->tenant->id, test()->ana->id);
}

it('runs after the commit and is retried twice, a minute and five minutes later', function (): void {
    $job = new ExpenseDraftsPruneWarning('tenant', 'person');

    expect($job)->toBeInstanceOf(ShouldQueueAfterCommit::class)
        ->and($job->tries)->toBe(3)
        ->and($job->backoff)->toBe([60, 300]);
});

it('tells the person, as usted, how many expenses go and on what day, never what they were', function (): void {
    warnedDraft(['photo_path' => 'receipts/ticket.jpg']);
    warnedDraft();
    warnedDraft(['touched_at' => now(), 'prune_warned_at' => null]);

    warnAna();

    Notification::assertSentOnDemand(ExpenseDraftsPruneWarningMail::class, function (ExpenseDraftsPruneWarningMail $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $message = $mail->toMail($notifiable);

        expect($notifiable->routes['mail'])->toBe('ana@autopartes.test')
            ->and($channels)->toBe(['mail'])
            ->and($message->subject)->toBe('Sus gastos por enviar se borrarán el viernes 27 de noviembre')
            ->and($message->actionText)->toBe('Ver mis gastos')
            ->and($message->actionUrl)->toBe(route('portal.expenses.show', ['tenant' => 'autopartes']))
            ->and((string) $message->render())->toContain('Hola, Ana Solís')
            ->toContain('Tiene 2 gastos en «Por enviar» sin cambios desde hace casi 90 días, 1 sin comprobante.')
            ->toContain('Si no los pide ni los cambia, se borrarán el viernes 27 de noviembre y no se podrán recuperar.')
            ->not->toContain('Saltillo')->not->toContain('350');

        return true;
    });
});

it('speaks of one expense, and leaves out the count without receipt when every one has it', function (): void {
    warnedDraft(['pdf_path' => 'receipts/ticket.pdf']);

    warnAna();

    Notification::assertSentOnDemand(ExpenseDraftsPruneWarningMail::class, function (ExpenseDraftsPruneWarningMail $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        expect((string) $mail->toMail($notifiable)->render())
            ->toContain('Tiene 1 gasto en «Por enviar» sin cambios desde hace casi 90 días.')
            ->toContain('Si no lo pide ni lo cambia, se borrará el viernes 27 de noviembre y no se podrá recuperar.');

        return true;
    });
});

it('names the day of the expense that goes first', function (): void {
    warnedDraft(['photo_path' => 'receipts/b.jpg', 'touched_at' => '2026-08-28 18:00:00', 'prune_warned_at' => '2026-11-14 07:10:00']);
    // Warned the 14th, untouched since the 20th of August: it goes on Saturday 21 November, its 7 days after the warning.
    warnedDraft(['touched_at' => '2026-08-20 18:00:00', 'prune_warned_at' => '2026-11-14 07:10:00']);
    warnedDraft(['touched_at' => '2026-08-27 18:00:00']);

    warnAna();

    Notification::assertSentOnDemand(ExpenseDraftsPruneWarningMail::class, fn (ExpenseDraftsPruneWarningMail $mail, array $channels, AnonymousNotifiable $notifiable): bool => $mail->toMail($notifiable)->subject === 'Sus gastos por enviar se borrarán el sábado 21 de noviembre');
});

it('counts the 90 days from the last change when it comes after the 7 days of the warning', function (): void {
    // Untouched since Wednesday 2 September in Mexico City: its 90 days end on Tuesday 1 December.
    warnedDraft(['touched_at' => '2026-09-03 05:00:00']);

    warnAna();

    Notification::assertSentOnDemand(ExpenseDraftsPruneWarningMail::class, fn (ExpenseDraftsPruneWarningMail $mail, array $channels, AnonymousNotifiable $notifiable): bool => $mail->toMail($notifiable)->subject === 'Sus gastos por enviar se borrarán el martes 1 de diciembre');
});

it('tells them by WhatsApp too, with the company and the day, once Meta approves its template', function (): void {
    config(['whatsapp.templates.enabled' => [...config()->array('whatsapp.templates.enabled'), 'expense_drafts_prune_v1']]);
    warnedDraft();

    warnAna();

    expect(whatsAppNotices())->toBe([['expense_drafts_prune_v1', $this->ana->id, ['Autopartes Demo', 'viernes 27 de noviembre']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('portal.expenses.show')
        ->and(SentNotice::query()->sole()->subject_id)->toBe($this->ana->id);
});

it('goes by mail only while Meta has not approved its template', function (): void {
    warnedDraft();

    warnAna();

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(ExpenseDraftsPruneWarningMail::class, 1);
});

it('sends no mail to a person without an address, and still the WhatsApp', function (): void {
    config(['whatsapp.templates.enabled' => [...config()->array('whatsapp.templates.enabled'), 'expense_drafts_prune_v1']]);
    $this->ana->update(['email' => null]);
    warnedDraft();

    warnAna();

    Notification::assertSentOnDemandTimes(ExpenseDraftsPruneWarningMail::class, 0);
    expect(whatsAppNotices())->toHaveCount(1);
});

it('tells nothing when nothing is about to go, the person left, or Gastos is off for the company or the work center', function (Closure $arrange): void {
    config(['whatsapp.templates.enabled' => [...config()->array('whatsapp.templates.enabled'), 'expense_drafts_prune_v1']]);
    warnedDraft();
    $arrange();

    warnAna();

    Notification::assertNothingSent();
    expect(whatsAppNotices())->toBe([]);
})->with([
    'revived since' => [fn () => ExpenseDraft::query()->update(['prune_warned_at' => null])],
    'sent since' => [fn () => ExpenseDraft::query()->delete()],
    'left' => [fn () => test()->ana->forceFill(['deactivated_at' => now(), 'terminated_on' => '2026-11-19'])->save()],
    'company without Gastos' => [fn () => resolve(CompanyModules::class)->syncPlan(test()->tenant->id, ['vacations'], CarbonImmutable::now(config()->string('app.display_timezone')))],
    'work center without Gastos' => [fn () => ExpenseCenter::query()->delete()],
]);
