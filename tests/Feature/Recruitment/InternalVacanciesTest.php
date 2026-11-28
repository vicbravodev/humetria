<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Jobs\ApplicationReceived;
use App\Modules\Recruitment\Jobs\SendCandidateLink;
use App\Modules\Recruitment\Jobs\SendInterviewInvitation;
use App\Modules\Recruitment\Jobs\SendPrivacyNotice;
use App\Modules\Recruitment\Jobs\SendRejection;
use App\Modules\Recruitment\Jobs\SendStageChanged;
use App\Modules\Recruitment\Jobs\SendVacancyClosed;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Notification;

// «Vacantes internas» (design §5.1, NMX req. 8): a person of the company sees, in their portal, the open vacancies for the
// company's own people and applies with one click; the system already knows who they are. Their current manager neither
// sees it nor hears of it, unless that manager hires or interviews for that same vacancy.

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-11-27 18:00:00');
    Notification::fake();
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    resolve(EnsureRecruitmentDefaults::class)->handle();
});

/** An open vacancy of the company with the six stages of the «Estándar» pipeline. */
function internalVacancy(Tenant $tenant, string $title, array $attributes = []): Vacancy
{
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $tenant->id, 'title' => $title, 'audience' => 'internal', ...$attributes]);

    foreach ([['Postulados', StageType::Applied], ['Filtro', StageType::Screening], ['Entrevista', StageType::Interview], ['Evaluación', StageType::Assessment], ['Oferta', StageType::Offer], ['Contratados', StageType::Hired]] as $position => [$name, $type]) {
        PipelineStage::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'name' => $name, 'type' => $type, 'position' => $position]);
    }

    return $vacancy;
}

section('a person of the company without an email', function (): void {
    it('can be a candidate, and no email step fails nor tries to reach them', function (): void {
        $worker = Employee::factory()->create(['tenant_id' => $this->a->id, 'email' => null]);
        $vacancy = internalVacancy($this->a, 'Supervisor de turno');
        $candidate = Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => null, 'employee_id' => $worker->id]);
        $application = Application::factory()->create([
            'tenant_id' => $this->a->id, 'candidate_id' => $candidate->id, 'vacancy_id' => $vacancy->id, 'employee_id' => $worker->id,
            'pipeline_stage_id' => PipelineStage::query()->where('vacancy_id', $vacancy->id)->where('type', StageType::Applied)->value('id'),
        ]);
        $interview = Interview::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $application->id]);

        ApplicationReceived::dispatchSync($this->a->id, $application->id);
        SendStageChanged::dispatchSync($this->a->id, $application->id);
        SendVacancyClosed::dispatchSync($this->a->id, $application->id);
        SendPrivacyNotice::dispatchSync($this->a->id, $application->id);
        SendCandidateLink::dispatchSync($this->a->id, $candidate->id);
        SendInterviewInvitation::dispatchSync($this->a->id, $interview->id, SendInterviewInvitation::CANDIDATE, $this->owner->id);
        $application->update(['disposition' => Disposition::Rejected, 'disposed_at' => now()]);
        SendRejection::dispatchSync($this->a->id, $application->id, now()->toIso8601String());

        Notification::assertNothingSent();
    });

    it('is no candidate without an email unless they work in the company', function (): void {
        expect(fn () => Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => null]))->toThrow(QueryException::class);
    });
});
