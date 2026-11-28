<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Controllers\Portal;

use App\Actions\RecordAudit;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Recruitment\Actions\RequestRequisition;
use App\Modules\Recruitment\Actions\ResubmitRequisition;
use App\Modules\Recruitment\Actions\SubmitScorecard;
use App\Modules\Recruitment\Actions\WithdrawRequisition;
use App\Modules\Recruitment\Http\Requests\PortalRequisitionRequest;
use App\Modules\Recruitment\Http\Requests\PortalScorecardRequest;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Support\HiringPortalPage;
use App\Modules\Recruitment\Support\HiringScope;
use App\Modules\Recruitment\Support\RecruitmentFiles;
use App\Modules\Recruitment\Support\RequisitionData;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * «Contratación» in the portal of a boss RH marked as hiring manager (RequireHiringManager): their requisitions, the
 * candidates of their vacancies and their scorecards. The session says who they are; whatever is not theirs is a 404.
 * Looking at a candidate and downloading a CV go to the audit trail, by the boss's key and never by name.
 */
final readonly class HiringController
{
    public function __construct(private WorkerSession $session, private HiringScope $scope) {}

    public function show(string $tenant, HiringPortalPage $page): Response
    {
        $person = $this->person();

        return Inertia::render('recruitment/portal/hiring', ['slug' => $tenant, 'company' => $person->companyName, ...$page->home($person->employeeId)]);
    }

    public function storeRequisition(PortalRequisitionRequest $request, string $tenant, Roster $roster, RequestRequisition $requestRequisition): RedirectResponse
    {
        $person = $this->person();
        $requestRequisition->handle($this->requisitionData($request, $person, $roster), $person->employeeId);

        return $this->home($tenant, 'Enviamos su solicitud a Recursos Humanos. Le avisaremos por correo lo que decidan.');
    }

    public function updateRequisition(PortalRequisitionRequest $request, string $tenant, string $requisition, Roster $roster, ResubmitRequisition $resubmit): RedirectResponse
    {
        $person = $this->person();
        $resubmit->handle($this->scope->requisition($person->employeeId, $requisition), $this->requisitionData($request, $person, $roster));

        return $this->home($tenant, 'Mandamos de nuevo su solicitud a Recursos Humanos.');
    }

    public function withdrawRequisition(string $tenant, string $requisition, WithdrawRequisition $withdraw): RedirectResponse
    {
        $withdraw->handle($this->scope->requisition($this->person()->employeeId, $requisition));

        return $this->home($tenant, 'Retiramos su solicitud.');
    }

    public function vacancy(Request $request, string $tenant, string $vacancy, HiringPortalPage $page): Response
    {
        $person = $this->person();

        return Inertia::render('recruitment/portal/vacancy', [
            'slug' => $tenant, 'company' => $person->companyName,
            ...$page->vacancy($person->employeeId, $this->scope->vacancy($person->employeeId, $vacancy), $request->string('q')->trim()->limit(100, '')->toString()),
        ]);
    }

    public function application(string $tenant, string $application, HiringPortalPage $page, RecordAudit $audit): Response
    {
        $person = $this->person();
        $model = $this->scope->application($person->employeeId, $application);
        $audit->handle('recruitment.candidate_viewed', Candidate::query()->findOrFail($model->candidate_id), ['application_id' => $model->id, 'viewer' => HiringScope::key($person->employeeId)]);

        return Inertia::render('recruitment/portal/candidate', ['slug' => $tenant, 'company' => $person->companyName, ...$page->application($person->employeeId, $model)]);
    }

    /** The CV the candidate sent last, always as a download. */
    public function cv(string $tenant, string $application, RecruitmentFiles $files, RecordAudit $audit): StreamedResponse
    {
        $person = $this->person();
        $file = HiringPortalPage::cv($this->scope->application($person->employeeId, $application)) ?? abort(404);
        $audit->handle('recruitment.cv_downloaded', $file, ['kind' => 'cv', 'viewer' => HiringScope::key($person->employeeId)]);

        return $files->stream($file->path, $file->original_name);
    }

    public function scorecard(PortalScorecardRequest $request, SubmitScorecard $submit): RedirectResponse
    {
        $submit->handle($request->interview(), HiringScope::key($this->person()->employeeId), $request->scorecard());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Recibimos su evaluación. Ya puede ver las de los demás.']);

        return back();
    }

    private function person(): WorkerIdentity
    {
        return $this->session->current() ?? abort(404);
    }

    /** What the boss asks for, where they work: their center and their area. */
    private function requisitionData(PortalRequisitionRequest $request, WorkerIdentity $person, Roster $roster): RequisitionData
    {
        $entry = $roster->find($person->employeeId) ?? abort(404);

        return new RequisitionData(
            jobTitle: $request->jobTitle(), jobCategory: null, jobLevel: null, workCenterId: $entry->workCenterId, area: $entry->areaName === '' ? null : $entry->areaName,
            openingsCount: $request->openings(), reason: $request->reason(), replacesEmployeeId: null,
            salaryMinCents: null, salaryMaxCents: null, salaryUnit: null, justification: $request->justification(),
        );
    }

    private function home(string $tenant, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('portal.hiring.show', $tenant);
    }
}
