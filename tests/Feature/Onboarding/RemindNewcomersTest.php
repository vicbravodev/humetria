<?php

declare(strict_types=1);

use App\Modules\Onboarding\Actions\RemindNewcomers;
use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Jobs\SendDocumentsReminder;
use App\Modules\Onboarding\Jobs\SendFirstDayReminder;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Notifications\FirstDayReminder;
use App\Modules\Onboarding\Notifications\OnboardingDocumentsReminder;
use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Contracts\HiredOffers;
use App\Modules\Recruitment\Data\HiredOfferData;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\WorkerAccess\Models\SentNotice;
use Carbon\CarbonImmutable;
use Database\Factories\Onboarding\OnboardingDocumentFactory;
use Database\Factories\Onboarding\OnboardingFileFactory;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(RemindNewcomers::class, SendDocumentsReminder::class, SendFirstDayReminder::class);

/*
 * The daily reminders of Ingreso (criterio C-18): whoever still owes documents is reminded every 3 business days since the file
 * opened, at most twice; whoever starts on the next business day is reminded of it the business day before, once. Each one by
 * mail and by WhatsApp; a second run the same day reminds nobody again. Monday 2026-11-30 to Tuesday 2026-12-08 has no holiday.
 */

/** A moment on Mexico City's clock, in UTC as the app keeps it. */
function onboardingMexico(string $moment): CarbonImmutable
{
    return CarbonImmutable::parse($moment, 'America/Mexico_City')->utc();
}

/** The run of the daily task at 08:30 of `$day`, Mexico City. */
function remindNewcomersOn(string $day): int
{
    test()->travelTo(onboardingMexico("{$day} 08:30"));

    return resolve(RemindNewcomers::class)->handle();
}

beforeEach(function (): void {
    // The files and first days below have fixed dates: «now» is fixed too, before any first day to come.
    $this->travelTo(onboardingMexico('2026-12-01 07:00'));
    workIn($this->tenant = whatsAppFirstCompany(['trade_name' => 'Aceros del Norte', 'slug' => 'acme']));
    $this->person = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Gerardo Treviño', 'email' => 'gerardo@acme.test', 'mobile' => '+528186875767', 'hired_on' => '2027-01-15']);
    // Opened Monday at 18:00 in Mexico City: already Tuesday in UTC.
    $this->file = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'employee_id' => $this->person->id, 'created_at' => onboardingMexico('2026-11-30 18:00')]);
    $this->owed = OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'onboarding_file_id' => $this->file->id, 'name' => 'CURP', 'position' => 0]);
    OnboardingDocumentFactory::new()->rejected()->createOne(['tenant_id' => $this->tenant->id, 'onboarding_file_id' => $this->file->id, 'name' => 'RFC', 'position' => 1]);
    OnboardingDocumentFactory::new()->accepted()->createOne(['tenant_id' => $this->tenant->id, 'onboarding_file_id' => $this->file->id, 'name' => 'NSS', 'position' => 2]);
    Notification::fake();
    Queue::fake();
});

function queuedDocumentsReminders(): int
{
    return Queue::pushed(SendDocumentsReminder::class)->count();
}

it('reminds of the documents on the third business day after the file opened, by the company\'s calendar, not the second', function (): void {
    expect(remindNewcomersOn('2026-12-02'))->toBe(0)
        ->and(queuedDocumentsReminders())->toBe(0);

    expect(remindNewcomersOn('2026-12-03'))->toBe(1);
    Queue::assertPushed(SendDocumentsReminder::class, fn (SendDocumentsReminder $job): bool => $job->tenantId === $this->tenant->id && $job->fileId === $this->file->id);
    expect($this->file->fresh()?->documents_reminders)->toBe(1)
        ->and($this->file->fresh()?->documents_reminded_at?->equalTo(onboardingMexico('2026-12-03 08:30')))->toBeTrue();
});

it('reminds again 3 business days after the last reminder, and never a third time', function (): void {
    Exceptions::fake();
    remindNewcomersOn('2026-12-03');
    remindNewcomersOn('2026-12-07');

    expect(queuedDocumentsReminders())->toBe(1);

    remindNewcomersOn('2026-12-08');

    expect(queuedDocumentsReminders())->toBe(2)
        ->and($this->file->fresh()?->documents_reminders)->toBe(2);

    remindNewcomersOn('2026-12-11');
    remindNewcomersOn('2026-12-16');

    expect(queuedDocumentsReminders())->toBe(2);
    Exceptions::assertNothingReported();
});

it('reminds nobody twice when it runs twice the same day', function (): void {
    $this->person->update(['hired_on' => '2026-12-04']);

    remindNewcomersOn('2026-12-03');
    remindNewcomersOn('2026-12-03');

    Queue::assertPushed(SendDocumentsReminder::class, 1);
    Queue::assertPushed(SendFirstDayReminder::class, 1);
});

it('reminds of no documents when none is owed, nor of a file that is not in progress', function (Closure $state): void {
    $state($this);

    remindNewcomersOn('2026-12-03');

    expect(queuedDocumentsReminders())->toBe(0);
})->with([
    'nothing owed' => [fn ($test) => OnboardingDocument::query()->whereIn('status', [DocumentStatus::Pending, DocumentStatus::Rejected])->delete()],
    'complete' => [fn ($test) => $test->file->update(['status' => FileStatus::Complete, 'completed_at' => now()])],
    'cancelled' => [fn ($test) => $test->file->update(['status' => FileStatus::Cancelled])],
]);

it('reminds on Friday of a first day on Monday, and of one on a weekend the business day before', function (string $startsOn): void {
    $this->person->update(['hired_on' => $startsOn]);

    expect(remindNewcomersOn('2026-12-03'))->toBe(1);
    Queue::assertNotPushed(SendFirstDayReminder::class);

    remindNewcomersOn('2026-12-04');

    Queue::assertPushed(SendFirstDayReminder::class, fn (SendFirstDayReminder $job): bool => $job->tenantId === $this->tenant->id && $job->fileId === $this->file->id);
    expect($this->file->fresh()?->first_day_reminded_at?->equalTo(onboardingMexico('2026-12-04 08:30')))->toBeTrue();

    remindNewcomersOn('2026-12-07');

    Queue::assertPushed(SendFirstDayReminder::class, 1);
})->with(['monday' => '2026-12-07', 'sunday' => '2026-12-06']);

it('reminds of the first day whoever has handed in everything, but not whoever left, changes position or was cancelled', function (Closure $state, int $reminded): void {
    $this->person->update(['hired_on' => '2026-12-07']);
    $state($this);

    remindNewcomersOn('2026-12-04');

    Queue::assertPushed(SendFirstDayReminder::class, $reminded);
})->with([
    'complete' => [fn ($test) => $test->file->update(['status' => FileStatus::Complete, 'completed_at' => now()]), 1],
    'cancelled' => [fn ($test) => $test->file->update(['status' => FileStatus::Cancelled]), 0],
    'left' => [fn ($test) => $test->person->update(['deactivated_at' => now(), 'terminated_on' => '2026-12-03']), 0],
    'changes position' => [function ($test): void {
        $test->person->update(['hired_on' => '2025-05-02']);
        onboardingAcceptedOffer('2026-12-07');
    }, 0],
]);

it('reminds nobody of a first day that is today or already came', function (string $startsOn): void {
    $this->person->update(['hired_on' => $startsOn]);

    remindNewcomersOn('2026-12-04');

    Queue::assertNotPushed(SendFirstDayReminder::class);
})->with(['today' => '2026-12-04', 'past' => '2026-12-01']);

it('reminds in every company with Ingreso, and none in one without it', function (): void {
    $other = whatsAppFirstCompany(['trade_name' => 'Textiles del Sur']);
    $person = Employee::factory()->create(['tenant_id' => $other->id]);
    $file = OnboardingFileFactory::new()->createOne(['tenant_id' => $other->id, 'employee_id' => $person->id, 'created_at' => onboardingMexico('2026-11-30 10:00')]);
    OnboardingDocumentFactory::new()->createOne(['tenant_id' => $other->id, 'onboarding_file_id' => $file->id]);
    $without = whatsAppFirstCompany();
    resolve(CompanyModules::class)->syncPlan($without->id, ['vacations'], onboardingMexico('2026-11-01 00:00'));
    $away = Employee::factory()->create(['tenant_id' => $without->id]);
    $stopped = OnboardingFileFactory::new()->createOne(['tenant_id' => $without->id, 'employee_id' => $away->id, 'created_at' => onboardingMexico('2026-11-30 10:00')]);
    OnboardingDocumentFactory::new()->createOne(['tenant_id' => $without->id, 'onboarding_file_id' => $stopped->id]);
    Log::spy();

    expect(remindNewcomersOn('2026-12-03'))->toBe(2);

    Queue::assertPushed(SendDocumentsReminder::class, fn (SendDocumentsReminder $job): bool => $job->fileId === $file->id && $job->tenantId === $other->id);
    Queue::assertNotPushed(SendDocumentsReminder::class, fn (SendDocumentsReminder $job): bool => $job->fileId === $stopped->id);
    Log::shouldHaveReceived('info')->with('onboarding.newcomers_reminded', ['documents' => 2, 'firstDays' => 0])->once();
});

it('reminds nobody in the demo company', function (): void {
    $demo = whatsAppFirstCompany(['trade_name' => 'Demo', 'slug' => 'demo', 'is_demo' => true]);
    $person = Employee::factory()->create(['tenant_id' => $demo->id]);
    $file = OnboardingFileFactory::new()->createOne(['tenant_id' => $demo->id, 'employee_id' => $person->id, 'created_at' => onboardingMexico('2026-11-30 10:00')]);
    OnboardingDocumentFactory::new()->createOne(['tenant_id' => $demo->id, 'onboarding_file_id' => $file->id]);

    expect(remindNewcomersOn('2026-12-03'))->toBe(1);
    Queue::assertNotPushed(SendDocumentsReminder::class, fn (SendDocumentsReminder $job): bool => $job->tenantId === $demo->id);
});

it('tells the person by mail and WhatsApp how many documents they still owe, and opens «Mi ingreso»', function (): void {
    app()->call([new SendDocumentsReminder($this->tenant->id, $this->file->id), 'handle']);

    expect(whatsAppNotices())->toBe([['onboarding_documents_reminder_v1', $this->person->id, ['2', 'Aceros del Norte']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('portal.onboarding.show');
    Notification::assertSentOnDemand(OnboardingDocumentsReminder::class, function (OnboardingDocumentsReminder $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $message = $mail->toMail($notifiable);
        $html = (string) $message->render();

        return $notifiable->routes['mail'] === 'gerardo@acme.test'
            && $message->subject === 'Le faltan documentos de ingreso'
            && str_contains($html, 'Hola, Gerardo Treviño')
            && str_contains($html, 'Le faltan 2 documentos para completar su ingreso a Aceros del Norte')
            && str_contains($html, route('portal.onboarding.show', 'acme'));
    });
});

it('tells the person by mail and WhatsApp the day of their first day', function (): void {
    $this->person->update(['hired_on' => '2026-12-07']);

    app()->call([new SendFirstDayReminder($this->tenant->id, $this->file->id), 'handle']);

    expect(whatsAppNotices())->toBe([['first_day_reminder_v1', $this->person->id, ['Aceros del Norte', 'lunes 7 de diciembre']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('portal.onboarding.show');
    Notification::assertSentOnDemand(FirstDayReminder::class, function (FirstDayReminder $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $message = $mail->toMail($notifiable);
        $html = (string) $message->render();

        return $notifiable->routes['mail'] === 'gerardo@acme.test'
            && $message->subject === 'Su primer día es el lunes 7 de diciembre'
            && str_contains($html, 'Le recordamos que su primer día en Aceros del Norte es el lunes 7 de diciembre')
            && str_contains($html, route('portal.onboarding.show', 'acme'));
    });
});

it('tells the person again on the second reminder', function (): void {
    app()->call([new SendDocumentsReminder($this->tenant->id, $this->file->id), 'handle']);
    // The next one goes 3 business days later: the same notice never goes twice by WhatsApp within 15 minutes.
    $this->travel(3)->days();
    app()->call([new SendDocumentsReminder($this->tenant->id, $this->file->id), 'handle']);

    expect(whatsAppNotices())->toHaveCount(2);
    Notification::assertSentTimes(OnboardingDocumentsReminder::class, 2);
});

it('sends nothing when, by the time it goes, nothing is owed, the file was cancelled or the person left', function (Closure $state): void {
    $this->person->update(['hired_on' => '2026-12-07']);
    $state($this);

    app()->call([new SendDocumentsReminder($this->tenant->id, $this->file->id), 'handle']);
    app()->call([new SendFirstDayReminder($this->tenant->id, $this->file->id), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertNothingSent();
})->with([
    'cancelled' => [fn ($test) => $test->file->update(['status' => FileStatus::Cancelled])],
    'left' => [fn ($test) => $test->person->update(['deactivated_at' => now(), 'terminated_on' => '2026-12-03'])],
    'first day already came' => [function ($test): void {
        $test->person->update(['hired_on' => '2026-11-27']);
        OnboardingDocument::query()->whereIn('status', [DocumentStatus::Pending, DocumentStatus::Rejected])->delete();
    }],
]);

it('sends only the WhatsApp to whoever has no email, and no documents reminder once everything is handed in', function (): void {
    $this->person->update(['email' => null]);
    OnboardingDocument::query()->whereIn('status', [DocumentStatus::Pending, DocumentStatus::Rejected])->delete();

    app()->call([new SendDocumentsReminder($this->tenant->id, $this->file->id), 'handle']);

    expect(whatsAppNotices())->toBe([]);

    $this->file->update(['status' => FileStatus::Complete, 'completed_at' => now()]);
    $this->person->update(['hired_on' => '2026-12-07']);
    app()->call([new SendFirstDayReminder($this->tenant->id, $this->file->id), 'handle']);

    expect(whatsAppNotices())->toBe([['first_day_reminder_v1', $this->person->id, ['Aceros del Norte', 'lunes 7 de diciembre']]]);
    Notification::assertSentTimes(OnboardingDocumentsReminder::class, 0);
    Notification::assertSentTimes(FirstDayReminder::class, 0);
});

it('runs every day at 08:30 in Mexico City', function (): void {
    $event = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'onboarding:remind-newcomers'));

    expect($event?->expression)->toBe('30 8 * * *')
        ->and($event?->timezone)->toBe('America/Mexico_City');
});

function onboardingAcceptedOffer(string $startOn): void
{
    app()->instance(HiredOffers::class, new readonly class($startOn) implements HiredOffers
    {
        public function __construct(private string $startOn) {}

        public function forEmployee(string $employeeId): HiredOfferData
        {
            return new HiredOfferData('Supervisor de turno', '00000000-0000-4000-8000-000000000000', 2_000_000, 'MONTH', CarbonImmutable::parse($this->startOn), 'indefinite', 30, null, false, null, null, null);
        }
    });
}
