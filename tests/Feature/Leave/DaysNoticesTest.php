<?php

declare(strict_types=1);

use App\Modules\Leave\Actions\GrantEntitlements;
use App\Modules\Leave\Actions\WarnExpiringExtraDays;
use App\Modules\Leave\Jobs\SendDaysExpiring;
use App\Modules\Leave\Jobs\SendDaysGranted;
use App\Modules\Leave\Listeners\MailUndeliveredNotice;
use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeaveSetting;
use App\Modules\Leave\Notifications\DaysExpiring;
use App\Modules\Leave\Notifications\DaysGranted;
use App\Modules\Organization\Models\Employee;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;
use App\Modules\WorkerAccess\Models\SentNotice;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(SendDaysGranted::class, SendDaysExpiring::class, WarnExpiringExtraDays::class, DaysGranted::class, DaysExpiring::class);

/*
 * Two notices of the days of vacations, with no detail beyond their count: the days of the year of service a person completes
 * (once, on their anniversary) and the extra days of a period about to expire (once, LEAVE_EXPIRING_NOTICE_DAYS before). By
 * WhatsApp to whoever the company reaches there, by mail to the rest; a WhatsApp that fails becomes the mail.
 */

beforeEach(function (): void {
    workIn($this->tenant = whatsAppFirstCompany(['trade_name' => 'Autopartes Demo', 'slug' => 'autopartes']));
    LeaveSetting::factory()->create(['tenant_id' => $this->tenant->id, 'tracking_since' => '2024-01-01']);
    // 18:00 UTC is noon in Mexico City.
    $this->travelTo('2026-03-15 18:00:00');
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'hired_on' => '2024-03-15', 'email' => 'ana@autopartes.test', 'mobile' => '+528186875767']);
    Notification::fake();
});

/** Runs the jobs the action queued, in order, as the queue would. */
function runLeaveJobs(Closure $action): void
{
    Queue::fake();
    $action();

    foreach ([SendDaysGranted::class, SendDaysExpiring::class] as $class) {
        Queue::pushed($class)->each(fn ($job) => app()->call([$job, 'handle']));
    }
}

it('tells the person the days of the year of service they complete today, by WhatsApp', function (): void {
    runLeaveJobs(fn () => resolve(GrantEntitlements::class)->handle());

    // The run also makes up the first anniversary (2025): only the one completed today is told.
    $period = LeaveEntitlement::query()->where('years_of_service', 2)->sole();
    expect(whatsAppNotices())->toBe([['leave_days_granted_v1', $this->ana->id, ['14', 'Autopartes Demo']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('portal.vacations.show')
        ->and(SentNotice::query()->sole()->subject_id)->toBe($period->id);
    Notification::assertSentOnDemandTimes(DaysGranted::class, 0);
});

it('mails the days to whoever has no mobile, in «usted» and with their vacations', function (): void {
    $this->ana->update(['mobile' => null]);

    runLeaveJobs(fn () => resolve(GrantEntitlements::class)->handle());

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemand(DaysGranted::class, function (DaysGranted $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $message = $mail->toMail($notifiable);

        return $notifiable->routes === ['mail' => 'ana@autopartes.test'] && $message->subject === 'Ya tiene 14 días de vacaciones'
            && $message->actionUrl === route('portal.vacations.show', 'autopartes') && str_contains(implode(' ', $message->introLines), 'Puede consultarlos y pedirlos');
    });
});

it('tells only the newest period when a run makes up several, and nothing when it runs again', function (): void {
    $this->ana->update(['hired_on' => '2022-03-15']);

    runLeaveJobs(fn () => resolve(GrantEntitlements::class)->handle());
    expect(LeaveEntitlement::query()->count())->toBe(3)
        ->and(whatsAppNotices())->toBe([['leave_days_granted_v1', $this->ana->id, ['18', 'Autopartes Demo']]]);

    Queue::fake();
    resolve(GrantEntitlements::class)->handle();
    Queue::assertNotPushed(SendDaysGranted::class);
});

it('tells nobody who left by the time the notice goes, nor a period that is gone', function (): void {
    runLeaveJobs(function (): void {
        resolve(GrantEntitlements::class)->handle();
        $this->ana->update(['deactivated_at' => now()]);
    });

    expect(whatsAppNotices())->toBe([]);
    Notification::assertNothingSent();
    app()->call([new SendDaysGranted($this->tenant->id, (string) Illuminate\Support\Str::uuid()), 'handle']);
    Notification::assertNothingSent();
});

it('warns once of the extra days about to expire, with how many are left and their last day', function (): void {
    config(['leave.expiring_notice_days' => 30]);
    $period = LeaveEntitlement::factory()->withGrant()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'extra_days' => 3, 'extra_expires_on' => '2026-04-13']);
    Log::spy();

    runLeaveJobs(fn () => resolve(WarnExpiringExtraDays::class)->handle());

    expect(whatsAppNotices())->toBe([['leave_days_expiring_v1', $this->ana->id, ['3', 'Autopartes Demo', 'lunes 13 de abril']]])
        ->and(SentNotice::query()->sole()->subject_id)->toBe($period->id);
    Log::shouldHaveReceived('info')->withArgs(fn (string $event, array $context = []): bool => $event === 'leave.extra_days_expiring' && $context === ['entitlement_id' => $period->id, 'employee_id' => $this->ana->id, 'days' => 3]);

    Queue::fake();
    resolve(WarnExpiringExtraDays::class)->handle();
    Queue::assertNotPushed(SendDaysExpiring::class);
});

it('warns of nothing too far ahead, already past, or with no extra days left', function (array $attributes): void {
    config(['leave.expiring_notice_days' => 30]);
    LeaveEntitlement::factory()->withGrant()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'extra_days' => 3, ...$attributes]);
    Queue::fake();

    resolve(WarnExpiringExtraDays::class)->handle();

    Queue::assertNotPushed(SendDaysExpiring::class);
})->with([
    'the day after the window' => [['extra_expires_on' => '2026-04-15']],
    'already expired' => [['extra_expires_on' => '2026-03-14']],
    'no extra days' => [['extra_days' => 0, 'extra_expires_on' => '2026-04-01']],
    'extra days that never expire' => [['extra_expires_on' => null]],
]);

it('warns the last day of the window and on the day they expire', function (string $expires): void {
    config(['leave.expiring_notice_days' => 30]);
    LeaveEntitlement::factory()->withGrant()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'extra_days' => 3, 'extra_expires_on' => $expires]);
    Queue::fake();

    resolve(WarnExpiringExtraDays::class)->handle();

    Queue::assertPushed(SendDaysExpiring::class, 1);
})->with(['2026-04-14', '2026-03-15']);

it('runs the warning with the daily grant, in every company that uses Vacaciones', function (): void {
    config(['leave.expiring_notice_days' => 30]);
    $this->ana->update(['hired_on' => '2024-06-01']);
    LeaveEntitlement::factory()->withGrant()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'extra_days' => 3, 'extra_expires_on' => '2026-04-01']);
    Queue::fake();

    resolve(GrantEntitlements::class)->handle();

    Queue::assertPushed(SendDaysExpiring::class, fn (SendDaysExpiring $job): bool => $job->tenantId === $this->tenant->id);
});

it('holds the notices of the 00:30 grant until 8 in the morning, and sends them at once by day', function (): void {
    config(['leave.expiring_notice_days' => 30]);
    LeaveEntitlement::factory()->withGrant()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'years_of_service' => 1, 'anniversary_on' => '2025-03-15', 'extra_days' => 3, 'extra_expires_on' => '2026-04-01']);
    $this->travelTo('2026-03-15 06:30:00');
    Queue::fake();

    resolve(GrantEntitlements::class)->handle();

    $eight = CarbonImmutable::parse('2026-03-15 08:00:00', 'America/Mexico_City')->getTimestamp();
    foreach ([SendDaysGranted::class, SendDaysExpiring::class] as $job) {
        Queue::assertPushed($job, fn ($pushed): bool => $pushed->delay instanceof DateTimeInterface && $pushed->delay->getTimestamp() === $eight);
    }

    LeaveEntitlement::query()->update(['extra_expiry_warned_at' => null]);
    $this->travelTo('2026-03-15 18:00:00');
    Queue::fake();
    resolve(WarnExpiringExtraDays::class)->handle();
    Queue::assertPushed(SendDaysExpiring::class, fn (SendDaysExpiring $pushed): bool => $pushed->delay === null);
});

it('mails the warning to whoever has no mobile', function (): void {
    $this->ana->update(['mobile' => null]);
    $period = LeaveEntitlement::factory()->withGrant()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'extra_days' => 3, 'extra_expires_on' => '2026-04-13']);

    app()->call([new SendDaysExpiring($this->tenant->id, $period->id), 'handle']);

    Notification::assertSentOnDemand(DaysExpiring::class, function (DaysExpiring $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $message = $mail->toMail($notifiable);

        return $message->subject === 'Sus 3 días adicionales de vacaciones vencen el 13 de abril' && $message->actionUrl === route('portal.vacations.show', 'autopartes');
    });
});

it('mails each notice when its WhatsApp could not be delivered', function (string $template, string $job): void {
    $period = LeaveEntitlement::factory()->withGrant()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'extra_days' => 3, 'extra_expires_on' => '2026-04-13']);
    Queue::fake();

    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, $template, $period->id, $this->ana->id));

    Queue::assertPushed($job, fn ($pushed): bool => $pushed->tenantId === $this->tenant->id && $pushed->entitlementId === $period->id && $pushed->mailOnly);
    app()->call([new $job($this->tenant->id, $period->id, true), 'handle']);
    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes($job === SendDaysGranted::class ? DaysGranted::class : DaysExpiring::class, 1);
})->with([
    ['leave_days_granted_v1', SendDaysGranted::class],
    ['leave_days_expiring_v1', SendDaysExpiring::class],
]);

it('retries each mail twice, a minute and five minutes later, after the commit', function (string $job): void {
    $instance = new $job('t', 'e');

    expect($instance->tries)->toBe(3)
        ->and($instance->backoff)->toBe([60, 300])
        ->and($instance)->toBeInstanceOf(Illuminate\Contracts\Queue\ShouldQueueAfterCommit::class);
})->with([SendDaysGranted::class, SendDaysExpiring::class]);
