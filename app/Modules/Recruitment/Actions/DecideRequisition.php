<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Enums\RequisitionStatus;
use App\Modules\Recruitment\Enums\VacancyAudience;
use App\Modules\Recruitment\Jobs\RequisitionDecided;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Recruitment\Models\RequisitionApproval;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\VacancyData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * RH answers a requisition in one step (design §6.3): approving it makes its vacancy as a draft, with the job, the
 * openings and the range the manager asked for (fixed in the editor); rejecting it needs the reason the manager reads.
 * Only a waiting requisition is answered, once. Each answer goes to the audit trail and, by email, to whoever asked.
 */
final readonly class DecideRequisition
{
    public function __construct(
        private CreateVacancy $create,
        private EnsureRecruitmentDefaults $defaults,
        private RecordAudit $audit,
    ) {}

    public function handle(Requisition $requisition, bool $approve, ?string $note, int $by): ?Vacancy
    {
        $note = $note === null || trim($note) === '' ? null : trim($note);

        if (! $approve && $note === null) {
            throw ValidationException::withMessages(['note' => 'Escribe el motivo: quien la pidió lo verá.']);
        }

        $this->defaults->handle();

        $vacancy = DB::transaction(function () use ($requisition, $approve, $note, $by): ?Vacancy {
            $locked = Requisition::query()->lockForUpdate()->findOrFail($requisition->id);

            if ($locked->status !== RequisitionStatus::Pending) {
                throw ValidationException::withMessages(['requisition' => 'Esta requisición ya no espera respuesta.']);
            }

            $now = now();
            $locked->update(['status' => $approve ? RequisitionStatus::Approved : RequisitionStatus::Rejected, 'decided_at' => $now]);
            RequisitionApproval::query()->create([
                'tenant_id' => $locked->tenant_id, 'requisition_id' => $locked->id, 'approver_user_id' => $by, 'step' => 1,
                'decision' => $approve ? 'approved' : 'rejected', 'note' => $note, 'decided_at' => $now,
            ]);
            $vacancy = $approve ? $this->create->handle($this->vacancyOf($locked), $by, $locked) : null;
            $this->audit->handle($approve ? 'recruitment.requisition_approved' : 'recruitment.requisition_rejected', $locked, $approve ? ['vacancy_id' => $vacancy?->id] : ['reason' => $note]);
            RequisitionDecided::dispatch($locked->tenant_id, $locked->id);

            return $vacancy;
        });

        Log::info($approve ? 'recruitment.requisition_approved' : 'recruitment.requisition_rejected', [
            'requisition_id' => $requisition->id, ...($vacancy === null ? [] : ['vacancy_id' => $vacancy->id]), 'by' => $by,
        ]);
        $requisition->refresh();

        return $vacancy;
    }

    /** The draft RH completes: what the manager asked for, the rest empty. */
    private function vacancyOf(Requisition $requisition): VacancyData
    {
        return new VacancyData(
            title: $requisition->job_title,
            jobCategory: $requisition->job_category,
            jobLevel: $requisition->job_level,
            workCenterId: $requisition->work_center_id,
            area: $requisition->area,
            workMode: null,
            employmentType: null,
            salaryMinCents: $requisition->salary_min_cents,
            salaryMaxCents: $requisition->salary_max_cents,
            salaryUnit: $requisition->salary_unit,
            description: null,
            audience: VacancyAudience::External,
            openingsCount: $requisition->openings_count,
            pipelineTemplateId: null,
            hiringManagerEmployeeId: null,
            interviewerIds: [],
            aiEnabled: false,
        );
    }
}
