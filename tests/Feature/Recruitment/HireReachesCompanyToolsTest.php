<?php

declare(strict_types=1);

use App\Modules\Attendance\Actions\RecordMark;
use App\Modules\Attendance\Data\MarkContext;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Disclosure\Models\Acknowledgment;
use App\Modules\Disclosure\Models\Document;
use App\Modules\Disclosure\Models\DocumentCenter;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyOpening;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Support\Facades\Notification;

mutates(App\Modules\Recruitment\Support\EloquentHiredFiles::class, App\Modules\Recruitment\Support\EloquentHiredOffers::class, App\Modules\Recruitment\Support\HiredApplication::class);

// The seam no single task owned (final review, C1): someone hired through Reclutamiento is, from their first day, a person
// every tool of the company places through the Roster. They mark their attendance, and the NOM-035 policy in force in
// their center asks for their acknowledgement (Disclosure's RequestPolicyFromNewStaff, on EmployeeCreated).

beforeEach(function (): void {
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    $this->actingAs($this->owner = memberOf($this->tenant, TenantRole::Owner));
    workIn($this->tenant);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $this->center = WorkCenter::factory()->for($this->tenant)->create();
    $this->policy = Document::factory()->published()->policy()->create(['tenant_id' => $this->tenant->id, 'version' => 1, 'published_by' => $this->owner->id]);
    DocumentCenter::factory()->create(['tenant_id' => $this->tenant->id, 'document_id' => $this->policy->id, 'work_center_id' => $this->center->id]);

    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'area' => null, 'title' => 'Montacarguista']);
    foreach ([StageType::Applied, StageType::Offer, StageType::Hired] as $position => $type) {
        PipelineStage::factory()->create(['tenant_id' => $this->tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'type' => $type, 'position' => $position]);
    }
    VacancyOpening::factory()->create(['tenant_id' => $this->tenant->id, 'vacancy_id' => $vacancy->id, 'status' => 'open']);
    $candidate = Candidate::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'rosa@example.com']);
    $this->application = Application::factory()->create([
        'tenant_id' => $this->tenant->id, 'vacancy_id' => $vacancy->id, 'candidate_id' => $candidate->id,
        'pipeline_stage_id' => PipelineStage::query()->where('vacancy_id', $vacancy->id)->where('type', StageType::Offer)->valueOrFail('id'),
    ]);
    Offer::factory()->accepted()->create(['tenant_id' => $this->tenant->id, 'application_id' => $this->application->id, 'start_on' => now()->toDateString()]);
});

it('a person hired through «Contratar» marks attendance and is asked for the NOM-035 policy of their center', function (): void {
    $this->post(route('tenant.recruitment.hires.store', [$this->tenant, $this->application->id]), ['gender' => 'female', 'area' => 'Almacén'])
        ->assertSessionHasNoErrors();

    $hired = Employee::query()->where('email', 'rosa@example.com')->sole();
    expect(resolve(Roster::class)->find($hired->id)?->active)->toBeTrue();

    agreementAccepted($hired->id);
    $mark = resolve(RecordMark::class)->handle($hired->id, MarkType::Start, new MarkContext(MarkMethod::QrAndGeofence, null, 19.432608, -99.133209, 12.5, 30.0, null));

    expect($mark->work_center_id)->toBe($this->center->id)
        ->and(Acknowledgment::query()->where('document_id', $this->policy->id)->pluck('employee_id')->all())->toBe([$hired->id]);
});
