<?php

declare(strict_types=1);

use App\Modules\Billing\Contracts\StorageGuard;
use App\Modules\Billing\Exceptions\StorageQuotaExceeded;
use App\Modules\Onboarding\Actions\OpenOnboardingFile;
use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Listeners\OpenOnHire;
use App\Modules\Onboarding\Models\DocumentRequirement;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Organization\Actions\DeactivateEmployee;
use App\Modules\Organization\Actions\ReactivateEmployee;
use App\Modules\Organization\Events\EmployeeCreated;
use App\Modules\Organization\Events\EmployeeReactivated;
use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\HireApplicant;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyOpening;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

mutates(OpenOnHire::class, OpenOnboardingFile::class, App\Modules\Onboarding\Support\RequirementCatalog::class);

// Ingreso starts on its own (design §7): a person who joins a work center, by hand, by an import or by a hire, gets a file
// with every document the company asks for; a hire also brings the CV of the application. Only someone who starts within
// the last 30 days or later: an import of people who have long worked there opens nothing (RH opens theirs by hand).

beforeEach(function (): void {
    Notification::fake();
    Storage::fake(config()->string('filesystems.recruitment_files'));
    Storage::fake(config()->string('filesystems.onboarding_files'));
    $this->a = Tenant::factory()->create();
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    $this->center = WorkCenter::factory()->for($this->a)->create();
});

/** A person of the company who just joined a work center (today, unless said), announced as Organization announces it. */
function onboardingNewHire(object $test, array $attributes = []): Employee
{
    $employee = Employee::factory()->create(['tenant_id' => $test->a->id, 'work_center_id' => $test->center->id, 'hired_on' => onboardingDaysAgo(0), ...$attributes]);
    event(new EmployeeCreated($test->a->id, $employee->id, $test->center->id));

    return $employee;
}

it('EmployeeCreated opens one file with every active requirement', function (): void {
    $employee = onboardingNewHire($this);

    $file = OnboardingFile::query()->sole();
    expect($file->employee_id)->toBe($employee->id)
        ->and($file->status)->toBe(FileStatus::Collecting)
        ->and($file->opened_by_user_id)->toBeNull()
        ->and(OnboardingDocument::query()->orderBy('position')->get()->map(fn (OnboardingDocument $document): array => [$document->name, $document->required, $document->status])->all())->toBe([
            ['Identificación oficial (INE)', true, DocumentStatus::Pending],
            ['CURP', true, DocumentStatus::Pending],
            ['Constancia de situación fiscal', true, DocumentStatus::Pending],
            ['Número de seguridad social (NSS)', true, DocumentStatus::Pending],
            ['Comprobante de domicilio', true, DocumentStatus::Pending],
            ['Acta de nacimiento', true, DocumentStatus::Pending],
            ['Cuenta para nómina', true, DocumentStatus::Pending],
            ['Aviso de retención Infonavit', false, DocumentStatus::Pending],
        ])
        ->and(DocumentRequirement::query()->count())->toBe(8);
});

/** The day that many days before today on the company's clock (negative: still to come). */
function onboardingDaysAgo(int $days): string
{
    return CarbonImmutable::now(config()->string('app.display_timezone'))->subDays($days)->toDateString();
}

it('opens a file for whoever starts within the last 30 days or later, and for nobody who started before', function (int $days, bool $opens): void {
    onboardingNewHire($this, ['hired_on' => onboardingDaysAgo($days)]);

    expect(OnboardingFile::query()->count())->toBe($opens ? 1 : 0);
})->with([
    'today' => [0, true],
    '30 days ago' => [30, true],
    '31 days ago' => [31, false],
    'a year ago' => [365, false],
    'next week' => [-7, true],
]);

it('counts the 30 days on the company\'s clock, not on UTC', function (): void {
    // 21:00 of the 27th in Mexico City is already the 28th in UTC: the 30 days go back to the 28th of October, not the 29th.
    $this->travelTo(CarbonImmutable::parse('2026-11-28 03:00:00', 'UTC'));

    onboardingNewHire($this, ['hired_on' => '2026-10-28']);
    onboardingNewHire($this, ['hired_on' => '2026-10-27']);

    expect(OnboardingFile::query()->count())->toBe(1);
});

it('opens nothing on its own for someone with no hire date: RH opens theirs by hand', function (): void {
    $employee = onboardingNewHire($this, ['hired_on' => null]);

    expect(OnboardingFile::query()->count())->toBe(0)
        ->and(resolve(OpenOnboardingFile::class)->handle($employee->id, $this->owner->id)?->employee_id)->toBe($employee->id);
});

it('opens a file for every person reactivated, whatever their hire date: a rehire from the panel keeps the first one', function (): void {
    $recent = Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $this->center->id, 'hired_on' => onboardingDaysAgo(2)]);
    $old = Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $this->center->id, 'hired_on' => onboardingDaysAgo(400)]);

    event(new EmployeeReactivated($this->a->id, $recent->id, $this->center->id));
    event(new EmployeeReactivated($this->a->id, $old->id, $this->center->id));

    $undated = Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $this->center->id, 'hired_on' => null]);
    event(new EmployeeReactivated($this->a->id, $undated->id, $this->center->id));

    expect(OnboardingFile::query()->pluck('employee_id')->sort()->values()->all())->toBe(collect([$recent->id, $old->id, $undated->id])->sort()->values()->all());
});

it('asks only for the requirements still active, and seeds the catalog only once', function (): void {
    onboardingNewHire($this);
    DocumentRequirement::query()->whereIn('name', ['Acta de nacimiento', 'CURP'])->update(['archived_at' => now()]);

    $second = onboardingNewHire($this);

    expect(OnboardingDocument::query()->whereIn('onboarding_file_id', OnboardingFile::query()->where('employee_id', $second->id)->select('id'))->pluck('name')->all())
        ->not->toContain('Acta de nacimiento')->not->toContain('CURP')->toHaveCount(6)
        ->and(DocumentRequirement::query()->count())->toBe(8);
});

it('twice opens once', function (): void {
    $employee = onboardingNewHire($this);
    event(new EmployeeCreated($this->a->id, $employee->id, $this->center->id));
    resolve(OpenOnboardingFile::class)->handle($employee->id, $this->owner->id);

    expect(OnboardingFile::query()->count())->toBe(1)
        ->and(OnboardingDocument::query()->count())->toBe(8);
});

it('module off opens nothing', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->a->id, ['nom035'], CarbonImmutable::now(config()->string('app.display_timezone')));

    onboardingNewHire($this);

    expect(OnboardingFile::query()->withoutGlobalScopes()->count())->toBe(0);
});

// I3 (final review): leaving cancels the file still open, so a rehire never inherits documents accepted long ago.
it('a rehired person gets a fresh file: the one open when they left was cancelled', function (): void {
    $employee = onboardingNewHire($this);
    $first = OnboardingFile::query()->sole();
    resolve(DeactivateEmployee::class)->handle($employee);
    resolve(ReactivateEmployee::class)->handle($employee->refresh());

    expect($first->refresh()->status)->toBe(FileStatus::Cancelled)
        ->and(OnboardingFile::query()->whereKeyNot($first->id)->where('employee_id', $employee->id)->sole()->status)->toBe(FileStatus::Collecting);
});

it('a rehired person gets a new file once the last is complete, which stays complete', function (): void {
    $employee = onboardingNewHire($this);
    $first = OnboardingFile::query()->sole();
    $first->update(['status' => FileStatus::Complete, 'completed_at' => now()]);
    resolve(DeactivateEmployee::class)->handle($employee->refresh());
    resolve(ReactivateEmployee::class)->handle($employee->refresh());

    expect(OnboardingFile::query()->where('employee_id', $employee->id)->where('status', FileStatus::Collecting)->count())->toBe(1)
        ->and($first->refresh()->status)->toBe(FileStatus::Complete)
        ->and(OnboardingFile::query()->count())->toBe(2);
});

it('opens nothing for someone who is not an active person of the company', function (): void {
    $gone = Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id]);
    $elsewhere = Employee::factory()->create();

    expect(resolve(OpenOnboardingFile::class)->handle($gone->id, $this->owner->id))->toBeNull()
        ->and(resolve(OpenOnboardingFile::class)->handle($elsewhere->id, $this->owner->id))->toBeNull()
        ->and(OnboardingFile::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('logs the opening with ids only', function (): void {
    Log::spy();

    $employee = onboardingNewHire($this, ['name' => 'Gerardo Treviño Flores']);

    Log::shouldHaveReceived('info')->withArgs(fn (string $event, array $context = []): bool => $event === 'onboarding.file_opened'
        && $context === ['file_id' => OnboardingFile::query()->sole()->id, 'employee_id' => $employee->id, 'documents' => 8, 'by' => null])->once();
});

/** A candidate with an accepted offer and their CV, ready to be hired into the vacancy's center. */
function onboardingHireable(object $test): Application
{
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $test->a->id, 'work_center_id' => $test->center->id, 'job_category' => 'Operativo', 'job_level' => 'B']);

    foreach ([StageType::Applied, StageType::Offer, StageType::Hired] as $position => $type) {
        PipelineStage::factory()->create(['tenant_id' => $test->a->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'type' => $type, 'position' => $position]);
    }

    VacancyOpening::factory()->create(['tenant_id' => $test->a->id, 'vacancy_id' => $vacancy->id, 'status' => 'open']);
    $candidate = Candidate::factory()->create(['tenant_id' => $test->a->id, 'email' => 'gerardo@example.com']);
    $application = Application::factory()->create(['tenant_id' => $test->a->id, 'vacancy_id' => $vacancy->id, 'candidate_id' => $candidate->id,
        'pipeline_stage_id' => PipelineStage::query()->where('vacancy_id', $vacancy->id)->where('type', StageType::Offer)->valueOrFail('id')]);
    Offer::factory()->accepted()->create(['tenant_id' => $test->a->id, 'application_id' => $application->id, 'start_on' => onboardingDaysAgo(-3)]);
    Storage::disk(config()->string('filesystems.recruitment_files'))->put('recruitment/cv.pdf', '%PDF-1.7 el cv');
    CandidateFile::factory()->create(['tenant_id' => $test->a->id, 'candidate_id' => $candidate->id, 'kind' => 'cv', 'path' => 'recruitment/cv.pdf', 'original_name' => 'cv-gerardo.pdf']);

    return $application;
}

it('a hire brings its CV as an accepted document', function (): void {
    $result = resolve(HireApplicant::class)->handle(onboardingHireable($this), $this->owner->id, 'female', 'Almacén');

    $file = OnboardingFile::query()->sole();
    $cv = OnboardingDocument::query()->where('name', 'CV de la postulación')->sole();

    expect($result->employeeId)->toBe($file->employee_id)
        ->and($cv->status)->toBe(DocumentStatus::Accepted)
        ->and($cv->required)->toBeFalse()
        ->and($cv->document_requirement_id)->toBeNull()
        ->and($cv->original_name)->toBe('cv-gerardo.pdf')
        ->and($cv->mime)->toBe('application/pdf')
        ->and(Storage::disk(config()->string('filesystems.onboarding_files'))->get((string) $cv->path))->toBe('%PDF-1.7 el cv')
        ->and($cv->path)->toStartWith("onboarding/{$this->a->id}/")
        ->and(OnboardingDocument::query()->count())->toBe(9);
});

it('opens the file without the CV when the plan has no room for it', function (): void {
    app()->instance(StorageGuard::class, new class implements StorageGuard
    {
        public function admit(string $path, int $bytes): void
        {
            throw new StorageQuotaExceeded;
        }

        public function release(string $path, int $bytes): void {}
    });

    resolve(HireApplicant::class)->handle(onboardingHireable($this), $this->owner->id, 'female', 'Almacén');

    expect(OnboardingFile::query()->count())->toBe(1)
        ->and(OnboardingDocument::query()->where('name', 'CV de la postulación')->exists())->toBeFalse()
        ->and(OnboardingDocument::query()->count())->toBe(8);
});

it('drops the CV it copied when another opening of the same person wins the race', function (): void {
    $person = Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $this->center->id, 'hired_on' => null]);
    app()->instance(App\Modules\Recruitment\Contracts\HiredFiles::class, new class implements App\Modules\Recruitment\Contracts\HiredFiles
    {
        public function cvFor(string $employeeId): App\Modules\Recruitment\Data\HiredCvData
        {
            return new App\Modules\Recruitment\Data\HiredCvData('cv.pdf', 'application/pdf', '%PDF-1.7 el cv');
        }
    });
    OnboardingFile::creating(fn () => throw new Illuminate\Database\UniqueConstraintViolationException('pgsql', 'insert into onboarding_files', [], new RuntimeException('duplicate key')));

    expect(resolve(OpenOnboardingFile::class)->handle($person->id))->toBeNull()
        ->and(Storage::disk(config()->string('filesystems.onboarding_files'))->allFiles())->toBe([]);
});

it('tries the opening two more times, a minute and five minutes apart: a retry finds the same file', function (): void {
    $listener = (new ReflectionClass(OpenOnHire::class))->newInstanceWithoutConstructor();

    expect($listener->tries)->toBe(3)->and($listener->backoff)->toBe([60, 300]);
});
