<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Billing\Models\UsageCounter;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Jobs\BlockExpiredCandidates;
use App\Modules\Recruitment\Jobs\DeleteBlockedCandidates;
use App\Modules\Recruitment\Jobs\RemindTalentPoolRenewal;
use App\Modules\Recruitment\Models\AiAssessment;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateAccessToken;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\Scorecard;
use App\Modules\Recruitment\Models\Source;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Notifications\TalentPoolRenewal;
use App\Modules\Recruitment\Support\Metrics;
use App\Modules\Recruitment\Support\MetricsFilter;
use App\Modules\Recruitment\Support\RecruitmentFiles;
use App\Modules\Recruitment\Support\Retention;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

mutates(Retention::class, BlockExpiredCandidates::class, DeleteBlockedCandidates::class, RemindTalentPoolRenewal::class, App\Modules\Recruitment\Listeners\TrackEmployment::class, App\Modules\Recruitment\Actions\RenewTalentPool::class, App\Modules\Recruitment\Jobs\SendTalentPoolRenewal::class);

// The retention of candidates (design §6.9): once a person's process closes without a hire, the company's period runs (6
// months by default) from their last disposition; then they are blocked, out of every list, and after the block (30 days)
// erased with their applications, evaluations, consents and files. The history of the stages keeps its frozen copy, so no
// metric changes. A valid consent to the talent pool runs its own clock (2 years) and asks to renew 30 days before.

beforeEach(function (): void {
    // Mid-month at noon in Mexico City: adding months lands on the same day and hour.
    $this->travelTo('2026-05-15 18:00:00');
    Storage::fake(config()->string('filesystems.recruitment_files'));
    Notification::fake();
    $this->a = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->a);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $this->vacancy = Vacancy::factory()->open()->create(['tenant_id' => $this->a->id]);
});

/** A person whose application ended (rejected) now, the moment their clock starts. */
function retentionRejected(object $test, array $candidate = []): Candidate
{
    $person = Candidate::factory()->create(['tenant_id' => $test->a->id, ...$candidate]);
    Application::factory()->create(['tenant_id' => $test->a->id, 'candidate_id' => $person->id, 'vacancy_id' => $test->vacancy->id, 'disposition' => Disposition::Rejected, 'disposed_at' => now()]);

    return $person;
}

function retentionRun(string $job): void
{
    dispatch_sync(new $job);
}

it('blocks exactly at the end of the period, not a day before', function (): void {
    $person = retentionRejected($this);
    $start = CarbonImmutable::now();

    $this->travelTo($start->addMonths(6)->subDay());
    retentionRun(BlockExpiredCandidates::class);
    expect($person->refresh()->blocked_at)->toBeNull();

    $this->travelTo($start->addMonths(6));
    retentionRun(BlockExpiredCandidates::class);
    retentionRun(BlockExpiredCandidates::class);
    expect($person->refresh()->blocked_at?->toIso8601String())->toBe($start->addMonths(6)->toIso8601String());
});

it('runs from the last disposition: a later rejection, or a return that unblocked them, starts it again', function (): void {
    $person = retentionRejected($this);
    $start = CarbonImmutable::now();
    $this->travelTo($start->addMonths(2));
    Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $person->id, 'disposition' => Disposition::Withdrawn, 'disposed_at' => now()]);
    $returned = retentionRejected($this);
    $returned->update(['retention_starts_at' => $start->addMonths(4)]);

    $this->travelTo($start->addMonths(6));
    retentionRun(BlockExpiredCandidates::class);
    expect($person->refresh()->blocked_at)->toBeNull();

    $this->travelTo($start->addMonths(8));
    retentionRun(BlockExpiredCandidates::class);
    expect($person->refresh()->blocked_at)->not->toBeNull()
        ->and($returned->refresh()->blocked_at)->toBeNull();

    $this->travelTo($start->addMonths(10));
    retentionRun(BlockExpiredCandidates::class);
    expect($returned->refresh()->blocked_at)->not->toBeNull();
});

it('counts from the disposition even when the person\'s row is newer, as after a merge', function (): void {
    $merged = Candidate::factory()->create(['tenant_id' => $this->a->id]);
    Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $merged->id, 'disposition' => Disposition::Rejected, 'disposed_at' => now()->subMonths(6)]);

    retentionRun(BlockExpiredCandidates::class);

    expect($merged->refresh()->blocked_at)->not->toBeNull();
});

it('hired candidates are never blocked, nor anyone still in a process', function (): void {
    $hired = Candidate::factory()->create(['tenant_id' => $this->a->id]);
    Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $hired->id, 'disposition' => Disposition::Hired, 'disposed_at' => now()]);
    Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $hired->id, 'disposition' => Disposition::Rejected, 'disposed_at' => now()]);
    $waiting = retentionRejected($this);
    Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $waiting->id]);

    $this->travelTo(now()->addYears(3));
    retentionRun(BlockExpiredCandidates::class);
    $this->travelTo(now()->addYear());
    retentionRun(DeleteBlockedCandidates::class);

    expect($hired->refresh()->blocked_at)->toBeNull()
        ->and($waiting->refresh()->blocked_at)->toBeNull()
        ->and(Candidate::subjectToRetention()->whereKey([$hired->id, $waiting->id])->exists())->toBeFalse();
});

it('a candidate left in a vacancy that closed is blocked the period after it closed (I1)', function (): void {
    $left = Candidate::factory()->create(['tenant_id' => $this->a->id]);
    $stage = App\Modules\Recruitment\Models\PipelineStage::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'pipeline_template_id' => null, 'type' => StageType::Interview, 'position' => 0]);
    Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $left->id, 'vacancy_id' => $this->vacancy->id, 'pipeline_stage_id' => $stage->id]);
    $closedOn = CarbonImmutable::now()->addMonth();
    $this->travelTo($closedOn);
    resolve(App\Modules\Recruitment\Actions\CloseVacancy::class)->handle($this->vacancy, 'Se canceló el puesto', App\Models\User::factory()->create()->id);

    $this->travelTo($closedOn->addMonths(6)->subDay());
    retentionRun(BlockExpiredCandidates::class);
    expect($left->refresh()->blocked_at)->toBeNull();

    $this->travelTo($closedOn->addMonths(6));
    retentionRun(BlockExpiredCandidates::class);
    expect($left->refresh()->blocked_at)->not->toBeNull();
});

// I4 (design §6.9): whom the company hired keeps their recruitment data while they work there; once they leave, the
// company's retention runs from the day their employment ended (Organization's EmployeeDeactivated says which).
function retentionHired(object $test): array
{
    $employee = App\Modules\Organization\Models\Employee::factory()->create(['tenant_id' => $test->a->id]);
    $person = Candidate::factory()->create(['tenant_id' => $test->a->id, 'employee_id' => $employee->id]);
    Application::factory()->create(['tenant_id' => $test->a->id, 'candidate_id' => $person->id, 'vacancy_id' => $test->vacancy->id, 'employee_id' => $employee->id, 'disposition' => Disposition::Hired, 'disposed_at' => now()]);

    return [$person, $employee];
}

it('a hired person who still works here is never blocked', function (): void {
    [$person] = retentionHired($this);

    $this->travelTo(now()->addYears(3));
    retentionRun(BlockExpiredCandidates::class);

    expect($person->refresh()->blocked_at)->toBeNull();
});

it('a hired person who left is blocked the period after the day they left, and erased after the block', function (): void {
    [$person, $employee] = retentionHired($this);
    $left = CarbonImmutable::parse('2027-01-15', config()->string('app.display_timezone'));
    $this->travelTo($left->addHours(12));
    resolve(App\Modules\Organization\Actions\DeactivateEmployee::class)->handle($employee, effectiveOn: $left);

    $this->travelTo($left->addMonths(6)->subDay()->addHours(12));
    retentionRun(BlockExpiredCandidates::class);
    expect($person->refresh()->blocked_at)->toBeNull();

    $this->travelTo($left->addMonths(6)->addHours(12));
    retentionRun(BlockExpiredCandidates::class);
    expect($person->refresh()->blocked_at)->not->toBeNull();

    $this->travelTo(now()->addDays(30));
    retentionRun(DeleteBlockedCandidates::class);
    expect(Candidate::query()->whereKey($person->id)->exists())->toBeFalse();
});

it('a hired person who left and came back is exempt again', function (): void {
    [$person, $employee] = retentionHired($this);
    resolve(App\Modules\Organization\Actions\DeactivateEmployee::class)->handle($employee);
    expect($person->refresh()->employment_ended_at)->not->toBeNull();
    resolve(App\Modules\Organization\Actions\ReactivateEmployee::class)->handle($employee->refresh());

    $this->travelTo(now()->addYears(3));
    retentionRun(BlockExpiredCandidates::class);

    expect($person->refresh()->blocked_at)->toBeNull()
        ->and($person->employment_ended_at)->toBeNull();
});

it('blocks only in its own company, by the period that company set', function (): void {
    $b = Tenant::factory()->create();
    workIn($b);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    App\Modules\Recruitment\Models\RecruitmentSetting::query()->update(['retention_months' => 12]);
    $other = Candidate::factory()->create(['tenant_id' => $b->id]);
    Application::factory()->create(['tenant_id' => $b->id, 'candidate_id' => $other->id, 'disposition' => Disposition::Rejected, 'disposed_at' => now()]);
    workIn($this->a);
    $mine = retentionRejected($this);

    $this->travelTo(now()->addMonths(6));
    retentionRun(BlockExpiredCandidates::class);

    expect($mine->refresh()->blocked_at)->not->toBeNull()
        ->and(Candidate::query()->withoutGlobalScopes()->findOrFail($other->id)->blocked_at)->toBeNull();
});

it('deletes after the block, with its applications, evaluations, consents, requests, links and files, and frees the quota', function (): void {
    config(['billing.versions.v2.plans.cumplimiento.quotas.storage_bytes' => 100_000]);
    [, $account] = paidCompany();
    $this->a = planFor($account, tenant: $this->a);
    $used = fn (): int => (int) UsageCounter::query()->where('tenant_id', $this->a->id)->where('meter', 'storage_bytes')->sum('used');
    $person = retentionRejected($this);
    $application = Application::query()->where('candidate_id', $person->id)->sole();
    $start = CarbonImmutable::now();
    // The quota is counted by month: the CV arrives in the month it leaves, so its bytes show where they are given back.
    $this->travelTo($start->addMonths(6)->addDays(30)->subMinutes(2));
    $stored = resolve(RecruitmentFiles::class)->put(UploadedFile::fake()->createWithContent('cv.pdf', "%PDF-1.4\n%%EOF"), $this->a->id, 'cv');
    $file = CandidateFile::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $person->id, 'application_id' => $application->id, 'path' => $stored->path, 'bytes' => $stored->bytes]);
    $this->travelTo($start);
    $interview = Interview::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $application->id]);
    Scorecard::factory()->create(['tenant_id' => $this->a->id, 'interview_id' => $interview->id, 'notes' => 'Buena comunicación.']);
    AiAssessment::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $application->id]);
    Offer::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $application->id, 'signed_letter_file_id' => $file->id]);
    CandidateConsent::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $person->id]);
    DataRequest::factory()->answered()->create(['tenant_id' => $this->a->id, 'candidate_id' => $person->id]);
    CandidateAccessToken::query()->create(['tenant_id' => $this->a->id, 'candidate_id' => $person->id, 'token_hash' => str_repeat('a', 64), 'expires_at' => now()->addDay()]);
    $transition = StageTransition::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'application_id' => $application->id]);

    $this->travelTo($start->addMonths(6));
    retentionRun(BlockExpiredCandidates::class);
    $this->travelTo($start->addMonths(6)->addDays(30)->subMinute());
    retentionRun(DeleteBlockedCandidates::class);
    expect(Candidate::query()->whereKey($person->id)->exists())->toBeTrue()
        ->and($used())->toBe($stored->bytes);

    $this->travelTo($start->addMonths(6)->addDays(30));
    retentionRun(DeleteBlockedCandidates::class);
    retentionRun(DeleteBlockedCandidates::class);

    expect(Candidate::query()->whereKey($person->id)->exists())->toBeFalse()
        ->and(Application::query()->count())->toBe(0)
        ->and(CandidateFile::query()->count())->toBe(0)
        ->and(Interview::query()->count())->toBe(0)
        ->and(Scorecard::query()->count())->toBe(0)
        ->and(AiAssessment::query()->count())->toBe(0)
        ->and(Offer::query()->count())->toBe(0)
        ->and(CandidateConsent::query()->count())->toBe(0)
        ->and(DataRequest::query()->count())->toBe(0)
        ->and(CandidateAccessToken::query()->count())->toBe(0)
        ->and($used())->toBe(0)
        ->and($transition->refresh()->only(['application_id', 'application_ref', 'vacancy_id']))->toBe(['application_id' => null, 'application_ref' => $application->id, 'vacancy_id' => $this->vacancy->id]);
    Storage::disk(config()->string('filesystems.recruitment_files'))->assertMissing($stored->path);
    // The bitácora keeps that the company erased someone, never who.
    $audit = AuditEntry::query()->where('event', 'recruitment.candidates_deleted')->sole();
    expect($audit->tenant_id)->toBe($this->a->id)
        ->and($audit->metadata)->toBe(['count' => 1])
        ->and($audit->subject_id)->toBeNull();
});

it('metrics survive deletion', function (): void {
    $careers = Source::factory()->create(['tenant_id' => $this->a->id]);
    $person = Candidate::factory()->create(['tenant_id' => $this->a->id]);
    $declined = Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $person->id, 'vacancy_id' => $this->vacancy->id, 'source_id' => $careers->id, 'disposition' => Disposition::Rejected, 'disposed_at' => now(), 'applied_at' => now()->subDays(20)]);
    foreach ([[TransitionEvent::Applied, null, StageType::Applied, 20], [TransitionEvent::Moved, StageType::Applied, StageType::Interview, 15], [TransitionEvent::Offer, StageType::Interview, StageType::Offer, 10], [TransitionEvent::Declined, StageType::Offer, StageType::Offer, 5], [TransitionEvent::Rejected, StageType::Offer, StageType::Offer, 0]] as [$event, $from, $to, $ago]) {
        StageTransition::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'application_id' => $declined->id, 'event' => $event, 'from_type' => $from, 'to_type' => $to, 'source_id' => $careers->id, 'occurred_at' => now()->subDays($ago)]);
    }
    $filter = new MetricsFilter(null, null, now()->subYear(), now()->addYears(2));
    $before = resolve(Metrics::class)->for($filter);

    $this->travelTo(now()->addMonths(6));
    retentionRun(BlockExpiredCandidates::class);
    $this->travelTo(now()->addDays(30));
    retentionRun(DeleteBlockedCandidates::class);

    expect(Candidate::query()->whereKey($person->id)->exists())->toBeFalse()
        ->and(resolve(Metrics::class)->for($filter))->toEqual($before);
});

it('talent pool runs its own clock and reminds 30 days before', function (): void {
    $person = retentionRejected($this, ['name' => 'Itzel Garza', 'email' => 'itzel@example.com']);
    $start = CarbonImmutable::now();
    CandidateConsent::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $person->id, 'purpose' => ConsentPurpose::TalentPool, 'given_at' => $start]);

    $this->travelTo($start->addMonths(6));
    retentionRun(BlockExpiredCandidates::class);
    expect($person->refresh()->blocked_at)->toBeNull();

    $this->travelTo($start->addMonths(24)->subDays(30)->subMinute());
    retentionRun(RemindTalentPoolRenewal::class);
    Notification::assertNothingSent();

    $this->travelTo($start->addMonths(24)->subDays(30));
    retentionRun(RemindTalentPoolRenewal::class);
    retentionRun(RemindTalentPoolRenewal::class);
    Notification::assertSentOnDemandTimes(TalentPoolRenewal::class, 1);
    Notification::assertSentOnDemand(TalentPoolRenewal::class, function (TalentPoolRenewal $mail, array $channels, AnonymousNotifiable $to): bool {
        $message = $mail->toMail($to);

        return $to->routes['mail'] === 'itzel@example.com' && $message->subject === '¿Seguimos guardando sus datos?'
            && str_contains((string) $message->actionUrl, '/empleos/acme/seguimiento/') && str_contains(implode(' ', $message->introLines), $this->a->trade_name);
    });

    $this->travelTo($start->addMonths(24)->subSecond());
    retentionRun(BlockExpiredCandidates::class);
    expect($person->refresh()->blocked_at)->toBeNull();

    $this->travelTo($start->addMonths(24));
    retentionRun(BlockExpiredCandidates::class);
    expect($person->refresh()->blocked_at)->not->toBeNull();
});

it('a renewed talent pool runs again from the renewal and asks once more before it ends', function (): void {
    $person = retentionRejected($this);
    $start = CarbonImmutable::now();
    CandidateConsent::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $person->id, 'purpose' => ConsentPurpose::TalentPool, 'given_at' => $start]);
    $this->travelTo($start->addMonths(23));
    retentionRun(RemindTalentPoolRenewal::class);
    $renewed = CarbonImmutable::now();
    CandidateConsent::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $person->id, 'purpose' => ConsentPurpose::TalentPool, 'given_at' => $renewed]);

    $this->travelTo($start->addMonths(24));
    retentionRun(BlockExpiredCandidates::class);
    expect($person->refresh()->blocked_at)->toBeNull();

    $this->travelTo($renewed->addMonths(24)->subDays(30));
    retentionRun(RemindTalentPoolRenewal::class);
    Notification::assertSentOnDemandTimes(TalentPoolRenewal::class, 2);
});

it('revoking talent pool falls back to the base clock', function (): void {
    $person = retentionRejected($this);
    $start = CarbonImmutable::now();
    CandidateConsent::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $person->id, 'purpose' => ConsentPurpose::TalentPool, 'given_at' => $start, 'revoked_at' => $start->addMonth()]);

    $this->travelTo($start->addMonths(6));
    retentionRun(BlockExpiredCandidates::class);
    $this->travelTo($start->addMonths(23));
    retentionRun(RemindTalentPoolRenewal::class);

    expect($person->refresh()->blocked_at?->toIso8601String())->toBe($start->addMonths(6)->toIso8601String());
    Notification::assertNothingSent();
});

it('never shortens the base clock, and asks to renew only when the talent pool is what keeps the data', function (): void {
    $start = CarbonImmutable::now();
    $person = Candidate::factory()->create(['tenant_id' => $this->a->id]);
    CandidateConsent::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $person->id, 'purpose' => ConsentPurpose::TalentPool, 'given_at' => $start]);
    Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $person->id, 'disposition' => Disposition::Rejected, 'disposed_at' => $start->addMonths(20)]);

    $this->travelTo($start->addMonths(23));
    retentionRun(RemindTalentPoolRenewal::class);
    $this->travelTo($start->addMonths(25));
    retentionRun(BlockExpiredCandidates::class);

    Notification::assertNothingSent();
    expect($person->refresh()->blocked_at)->toBeNull();

    $this->travelTo($start->addMonths(26));
    retentionRun(BlockExpiredCandidates::class);
    expect($person->refresh()->blocked_at)->not->toBeNull();
});

it('asks no one blocked, without an email or of another company to renew', function (): void {
    $start = CarbonImmutable::now();
    $blocked = retentionRejected($this, ['blocked_at' => $start]);
    $noEmail = retentionRejected($this, ['email' => null, 'employee_id' => App\Modules\Organization\Models\Employee::factory()->create(['tenant_id' => $this->a->id])->id]);
    $b = Tenant::factory()->create();
    workIn($b);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $other = Candidate::factory()->create(['tenant_id' => $b->id]);
    workIn($this->a);

    foreach ([$blocked, $noEmail, $other] as $person) {
        CandidateConsent::factory()->create(['tenant_id' => $person->tenant_id, 'candidate_id' => $person->id, 'purpose' => ConsentPurpose::TalentPool, 'given_at' => $start]);
    }

    $this->travelTo($start->addMonths(23));
    retentionRun(RemindTalentPoolRenewal::class);

    Notification::assertSentOnDemandTimes(TalentPoolRenewal::class, 1);
    Notification::assertSentOnDemand(TalentPoolRenewal::class, fn (TalentPoolRenewal $mail, array $channels, AnonymousNotifiable $to): bool => $to->routes['mail'] === $other->email);
});

it('leaves the demo company alone', function (): void {
    $this->a = Tenant::factory()->demo()->create();
    workIn($this->a);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $this->vacancy = Vacancy::factory()->open()->create(['tenant_id' => $this->a->id]);
    $person = retentionRejected($this);

    $this->travelTo(now()->addYears(3));
    retentionRun(BlockExpiredCandidates::class);

    expect($person->refresh()->blocked_at)->toBeNull();
});

it('logs only how many it blocked and deleted', function (): void {
    $logged = [];
    Illuminate\Support\Facades\Event::listen(Illuminate\Log\Events\MessageLogged::class, function ($event) use (&$logged): void {
        $logged[$event->message] = $event->context;
    });
    retentionRejected($this, ['name' => 'Itzel Garza']);

    $this->travelTo(now()->addMonths(6));
    retentionRun(BlockExpiredCandidates::class);
    $this->travelTo(now()->addDays(30));
    retentionRun(DeleteBlockedCandidates::class);

    expect($logged['recruitment.candidates_blocked'])->toBe(['blocked' => 1])
        ->and($logged['recruitment.candidates_deleted'])->toBe(['deleted' => 1])
        ->and(json_encode($logged))->not->toContain('Itzel');
});

it('runs each day from the schedule', function (): void {
    $this->artisan('recruitment:block-candidates')->assertSuccessful();
    $this->artisan('recruitment:delete-candidates')->assertSuccessful();
    $this->artisan('recruitment:remind-talent-pool')->assertSuccessful();
});

it('reports the failure of one company and still blocks in the others', function (): void {
    Illuminate\Support\Facades\Exceptions::fake();
    $b = Tenant::factory()->create();
    workIn($b);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $theirs = Candidate::factory()->create(['tenant_id' => $b->id]);
    Application::factory()->create(['tenant_id' => $b->id, 'candidate_id' => $theirs->id, 'disposition' => Disposition::Rejected, 'disposed_at' => now()]);
    workIn($this->a);
    $mine = retentionRejected($this);
    $failing = min($this->a->id, $b->id);
    App\Modules\Recruitment\Models\RecruitmentSetting::retrieved(fn (App\Modules\Recruitment\Models\RecruitmentSetting $setting) => $setting->tenant_id === $failing ? throw new RuntimeException('The block could not be saved.') : null);

    $this->travelTo(now()->addMonths(6));
    retentionRun(BlockExpiredCandidates::class);

    Illuminate\Support\Facades\Exceptions::assertReported(fn (RuntimeException $failure): bool => $failure->getMessage() === 'The block could not be saved.');
    $blocked = fn (Candidate $candidate): bool => Candidate::query()->withoutGlobalScopes()->findOrFail($candidate->id)->blocked_at !== null;
    expect($blocked($mine))->toBe($mine->tenant_id !== $failing)
        ->and($blocked($theirs))->toBe($theirs->tenant_id !== $failing);
});
