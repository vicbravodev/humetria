<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Str;

it('closes expired evaluations hourly, sends the Monday digests, refreshes the city database and runs the queue housekeeping, and reviews NOM-037 at 07:00 and digests it and reminds of unanswered accidents and of channelings to follow up at 08:00 display time', function (): void {
    $events = collect(app(Schedule::class)->events())
        ->mapWithKeys(fn (Event $event): array => [Str::after($event->command ?? '', "'artisan' ") => $event->expression])
        ->all();

    expect($events)->toBe([
        'sanctum:prune-expired --hours=24' => '40 3 * * *',
        'campaigns:close-expired' => '0 * * * *',
        'campaigns:send-digests' => '0 9 * * 1',
        'campaigns:remind-next-evaluations' => '15 8 * * *',
        'interventions:send-digests' => '30 9 * * 1',
        'disclosure:send-digests' => '45 9 * * 1',
        'telework:schedule-reviews' => '0 7 * * *',
        'telework:send-digests' => '0 8 * * *',
        'results:remind-referrals' => '0 8 * * *',
        'telework:remind-accidents' => '0 8 * * *',
        'seating:schedule-checks' => '30 7 * * *',
        'seating:remind-questions' => '0 9 * * *',
        'seating:send-digests' => '30 8 * * *',
        'complaints:send-digests' => '0 * * * *',
        'complaints:release-held' => '10 0 * * *',
        'demo:end-stale-session' => '0 * * * *',
        'demos:forget-ad-clicks' => '20 3 * * *',
        'complaints:purge' => '15 3 * * *',
        'attendance:forget-positions' => '35 3 * * *',
        'attendance:purge-report-pdfs' => '17 * * * *',
        'attendance:dispatch-close-days' => '*/15 * * * *',
        'attendance:dispatch-overtime-sync' => '0 4 * * *',
        'humetria:reconcile-limits' => '30 3 * * *',
        'billing:expire-usage-reservations' => '*/10 * * * *',
        'billing:measure-storage' => '45 3 * * *',
        'tenancy:warn-access-ending' => '0 9 * * *',
        'tenancy:ask-whatsapp-consent' => '30 9 * * *',
        'billing:renew' => '0 2 * * *',
        'billing:notify' => '15 9 * * *',
        'billing:release-holds' => '50 3 * * *',
        'leave:grant-entitlements' => '30 0 * * *',
        'leave:route-requests' => '40 0 * * *',
        'expenses:route-requests' => '50 0 * * *',
        'expenses:prune-drafts' => '10 1 * * *',
        'onboarding:remind-newcomers' => '30 8 * * *',
        'recruitment:remind-requisitions' => '20 8 * * *',
        'recruitment:remind-interviews' => '0 8 * * *',
        'recruitment:remind-offers' => '5 8 * * *',
        'recruitment:block-candidates' => '5 3 * * *',
        'recruitment:delete-candidates' => '10 3 * * *',
        'recruitment:remind-talent-pool' => '0 10 * * *',
        'engagement:close-expired' => '0 * * * *',
        'surveys:open-due' => '0 * * * *',
        'surveys:close-expired' => '0 * * * *',
        'engagement:launch-pulses' => '0 8 * * *',
        'engagement:announce-pulses' => '10 8 * * *',
        'messaging:reconcile-unknown' => '0 * * * *',
        'messaging:replay-orphans' => '* * * * *',
        'messaging:watch-failures' => '*/5 * * * *',
        'messaging:purge' => '25 3 * * *',
        'conversations:purge' => '35 3 * * *',
        'organization:send-signup-digests' => '45 8 * * *',
        'organization:purge-signup-requests' => '55 3 * * *',
        // The panels read the live notices from the cache only: rebuilt every minute, a flushed cache never hides a maintenance.
        'announcements:refresh' => '* * * * *',
        'horizon:snapshot' => '*/5 * * * *',
        'schedule:heartbeat' => '*/5 * * * *',
        'geoip:update' => '0 6 5 * *',
        'queue:prune-batches' => '0 0 * * *',
        "model:prune --model='App\\Modules\\WorkerAccess\\Models\\SentNotice' --model='App\\Modules\\Recruitment\\Models\\SentCandidateNotice'" => '0 0 * * *',
        // As long as Horizon keeps them (trim.failed): a week to look at a failure before it is gone.
        'queue:prune-failed --hours=168' => '0 0 * * *',
    ]);

    $telework = collect(app(Schedule::class)->events())->filter(fn (Event $event): bool => str_contains($event->command ?? '', 'telework:'));
    $referrals = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => str_contains($event->command ?? '', 'results:remind-referrals'));
    expect($referrals?->timezone)->toBe('America/Mexico_City')
        ->and($referrals?->onOneServer)->toBeTrue()
        ->and($referrals?->withoutOverlapping)->toBeTrue();
    expect($telework)->toHaveCount(3)
        ->and($telework->every(fn (Event $event): bool => $event->timezone === 'America/Mexico_City' && $event->onOneServer && $event->withoutOverlapping))->toBeTrue();
});

it('dispatches the close of each center every 15 minutes in UTC, once and without overlapping: each at its own 00:15', function (): void {
    $event = collect(app(Schedule::class)->events())->sole(fn (Event $event): bool => str_contains($event->command ?? '', 'attendance:dispatch-close-days'));

    expect($event->timezone)->toBe('UTC')
        ->and($event->onOneServer)->toBeTrue()
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('queues the sync of the days with overtime at 04:00 display time, once and without overlapping', function (): void {
    $event = collect(app(Schedule::class)->events())->sole(fn (Event $event): bool => str_contains($event->command ?? '', 'attendance:dispatch-overtime-sync'));

    expect($event->timezone)->toBe('America/Mexico_City')
        ->and($event->onOneServer)->toBeTrue()
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('forgets the old positions of the marks at 03:35 display time, once and without overlapping', function (): void {
    $event = collect(app(Schedule::class)->events())->sole(fn (Event $event): bool => str_contains($event->command ?? '', 'attendance:forget-positions'));

    expect($event->timezone)->toBe('America/Mexico_City')
        ->and($event->onOneServer)->toBeTrue()
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('grants the vacation periods of the day at 00:30 display time, once and without overlapping', function (): void {
    $event = collect(app(Schedule::class)->events())->sole(fn (Event $event): bool => str_contains($event->command ?? '', 'leave:grant-entitlements'));

    expect($event->timezone)->toBe('America/Mexico_City')
        ->and($event->onOneServer)->toBeTrue()
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('routes the vacation requests at 00:40 display time, after the grant, once and without overlapping', function (): void {
    $event = collect(app(Schedule::class)->events())->sole(fn (Event $event): bool => str_contains($event->command ?? '', 'leave:route-requests'));

    expect($event->timezone)->toBe('America/Mexico_City')
        ->and($event->onOneServer)->toBeTrue()
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('reminds the approvers of the requisitions at 08:20 display time, once and without overlapping', function (): void {
    $event = collect(app(Schedule::class)->events())->sole(fn (Event $event): bool => str_contains($event->command ?? '', 'recruitment:remind-requisitions'));

    expect($event->timezone)->toBe('America/Mexico_City')
        ->and($event->onOneServer)->toBeTrue()
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('closes the expired climate surveys every hour, once and without overlapping', function (): void {
    $event = collect(app(Schedule::class)->events())->sole(fn (Event $event): bool => str_contains($event->command ?? '', 'engagement:close-expired'));

    expect($event->onOneServer)->toBeTrue()
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('launches the scheduled pulses at 08:00 display time, once and without overlapping', function (): void {
    $event = collect(app(Schedule::class)->events())->sole(fn (Event $event): bool => str_contains($event->command ?? '', 'engagement:launch-pulses'));

    expect($event->expression)->toBe('0 8 * * *')
        ->and($event->timezone)->toBe('America/Mexico_City')
        ->and($event->onOneServer)->toBeTrue()
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('announces the scheduled pulses at 08:10 display time, once and without overlapping', function (): void {
    $event = collect(app(Schedule::class)->events())->sole(fn (Event $event): bool => str_contains($event->command ?? '', 'engagement:announce-pulses'));

    expect($event->expression)->toBe('10 8 * * *')
        ->and($event->timezone)->toBe('America/Mexico_City')
        ->and($event->onOneServer)->toBeTrue()
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('runs the Ley Silla checks at 07:30, digests them at 08:30 and reminds the 2 questions at 09:00 display time, once and without overlapping', function (): void {
    $seating = collect(app(Schedule::class)->events())->filter(fn (Event $event): bool => str_contains($event->command ?? '', 'seating:'));

    expect($seating)->toHaveCount(3)
        ->and($seating->every(fn (Event $event): bool => $event->timezone === 'America/Mexico_City' && $event->onOneServer && $event->withoutOverlapping))->toBeTrue();
});

it('sends the Programa de intervención digest on Mondays at 09:30 display time, once and without overlapping', function (): void {
    $digest = collect(app(Schedule::class)->events())->filter(fn (Event $event): bool => str_contains($event->command ?? '', 'interventions:'));

    expect($digest)->toHaveCount(1)
        ->and($digest->every(fn (Event $event): bool => $event->timezone === 'America/Mexico_City' && $event->onOneServer && $event->withoutOverlapping))->toBeTrue();
});

it('runs the Programa digest command and reports what it did', function (): void {
    $this->artisan('interventions:send-digests')->expectsOutput('Resúmenes enviados: 0')->assertSuccessful();
});

it('runs the Ley Silla commands and reports what they did', function (): void {
    $this->artisan('seating:schedule-checks')->expectsOutput('Evaluaciones marcadas por reevaluar: 0')->assertSuccessful();
    $this->artisan('seating:send-digests')->expectsOutput('Resúmenes enviados: 0')->assertSuccessful();
});

it('runs the NOM-037 commands and reports what they did', function (): void {
    $this->artisan('telework:schedule-reviews')->expectsOutput('Listas de la Sección II pedidas: 0')->assertSuccessful();
    $this->artisan('telework:send-digests')->expectsOutput('Resúmenes enviados: 0')->assertSuccessful();
});

it('runs the NOM-037 commands in the display time zone, whatever it is set to', function (): void {
    config(['app.display_timezone' => 'America/Tijuana']);
    require base_path('routes/console.php');

    $telework = collect(app(Schedule::class)->events())->filter(fn (Event $event): bool => str_contains($event->command ?? '', 'telework:'))->slice(-2);

    expect($telework)->toHaveCount(2)
        ->and($telework->every(fn (Event $event): bool => $event->timezone === 'America/Tijuana'))->toBeTrue();
});

it('reminds of the next NOM-035 evaluation every day at 08:15 display time, once and without overlapping', function (): void {
    $event = collect(app(Schedule::class)->events())->sole(fn (Event $event): bool => str_contains($event->command ?? '', 'campaigns:remind-next-evaluations'));

    expect($event->timezone)->toBe('America/Mexico_City')
        ->and($event->onOneServer)->toBeTrue()
        ->and($event->withoutOverlapping)->toBeTrue();
});
