<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Organization\Contracts\Hires;
use App\Modules\Organization\Contracts\Moves;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\NewHireData;
use App\Modules\Organization\Data\PositionChangeData;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Events\CandidateHired;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyOpening;
use App\Modules\Recruitment\Support\HireResult;
use App\Modules\WorkerAccess\Contracts\WorkerInvitations;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * «Contratar» (design §6.2): a candidate who accepted their offer joins the company with what they already gave, in the
 * position, center, grade and area of the vacancy, under its hiring manager and from the offer's first day (Organization's
 * Hires); someone who already works here is moved to it instead, under that manager too (Moves). The application ends hired in the hired stage, an
 * opening is filled, and the last one closes the vacancy. Without a seat in the plan, or when someone who works here has
 * their email, nothing changes. Only here does an application reach the hired stage.
 */
final readonly class HireApplicant
{
    public const string CLOSE_REASON = 'Plazas cubiertas';

    public function __construct(
        private Hires $hires,
        private Moves $moves,
        private Roster $roster,
        private CloseVacancy $close,
        private WorkerInvitations $invitations,
        private RecordAudit $audit,
    ) {}

    /**
     * `$gender` and `$area` are what RH gives at «Contratar» (C1): someone who joins needs both for the Roster to place them
     * from their first day; the area, when RH gives none, is the vacancy's. Someone who already works here is complete:
     * neither is asked, and an area RH gives moves them to it.
     *
     * @throws ValidationException on `hire` when the application cannot be hired, on `gender` or `area` when a hire lacks
     *                             them, and on the field Organization names.
     */
    public function handle(Application $application, int $by, ?string $gender = null, ?string $area = null): HireResult
    {
        $result = DB::transaction(function () use ($application, $by, $gender, $area): HireResult {
            // The vacancy first (a hire of its last opening closes it, which locks its applications, as closing by hand does),
            // then the offer, then the application: the order every action on an offer locks them in.
            Vacancy::query()->whereKey($application->vacancy_id)->lockForUpdate()->value('id');
            $offer = Offer::query()->where('application_id', $application->id)->where('status', OfferStatus::Accepted)->lockForUpdate()->first();
            $locked = Application::query()->lockForUpdate()->findOrFail($application->id);

            if ($locked->disposition !== Disposition::Active) {
                throw ValidationException::withMessages(['hire' => 'Esta postulación ya no está en el proceso.']);
            }

            if ($offer === null) {
                throw ValidationException::withMessages(['hire' => 'Solo se contrata a quien aceptó su oferta.']);
            }

            $vacancy = Vacancy::query()->findOrFail($locked->vacancy_id);
            // Every open opening, locked: two hires of the same vacancy wait for each other, and the last one closes it.
            $openings = VacancyOpening::query()->where('vacancy_id', $vacancy->id)->where('status', 'open')->orderBy('created_at')->orderBy('id')->lockForUpdate()->get();

            if ($openings->isEmpty()) {
                throw ValidationException::withMessages(['hire' => 'Esta vacante ya no tiene plazas por cubrir.']);
            }

            if ($vacancy->work_center_id === null) {
                throw ValidationException::withMessages(['hire' => 'La vacante no tiene centro de trabajo: elígelo en la vacante antes de contratar.']);
            }

            $candidate = Candidate::query()->findOrFail($locked->candidate_id);
            $result = $this->bring($locked, $candidate, $vacancy, $vacancy->work_center_id, $offer->start_on, $area ?? $vacancy->area, $gender);

            if (! $result->done() || $result->employeeId === null) {
                return $result;
            }

            $this->record($locked, $candidate, $result->employeeId, $result->status === 'moved', $by);
            $openings->first()->update(['status' => 'filled', 'filled_by_application_id' => $locked->id, 'closed_at' => now()]);
            $this->audit->handle('recruitment.candidate_hired', $locked, ['status' => $result->status, 'employee_id' => $result->employeeId]);

            if ($openings->count() === 1) {
                $this->close->handle($vacancy, self::CLOSE_REASON, $by);
            }

            return $result;
        });

        if ($result->done() && $result->employeeId !== null) {
            event(new CandidateHired($application->tenant_id, $result->employeeId, $application->id));

            // Someone who already works here has their portal: a new invitation would only revoke their links.
            if ($result->status !== 'moved') {
                $this->invitations->send($result->employeeId, $by);
            }
        }

        Log::info($result->done() ? 'recruitment.candidate_hired' : 'recruitment.hire_blocked', ['application_id' => $application->id, 'vacancy_id' => $application->vacancy_id, 'employee_id' => $result->employeeId, 'status' => $result->status, 'by' => $by]);

        return $result;
    }

    /**
     * Into the company with the vacancy's position, or, for someone who works here today, moved to it. A candidate still
     * tied to someone who left comes back as that very person (R25: Hires rehires them by their id), whatever email or none
     * the company has for them.
     */
    private function bring(Application $application, Candidate $candidate, Vacancy $vacancy, string $workCenterId, CarbonImmutable $startOn, ?string $area, ?string $gender): HireResult
    {
        $employeeId = $application->employee_id ?? $candidate->employee_id;
        $linked = $employeeId === null ? null : $this->roster->find($employeeId);

        if ($employeeId !== null && $linked?->active === true) {
            // R24: they report to the vacancy's hiring manager; without one, to whom they reported.
            try {
                $this->moves->move(new PositionChangeData($employeeId, $vacancy->title, $vacancy->job_category, $vacancy->job_level, $workCenterId, $area, $startOn, $vacancy->hiring_manager_employee_id));
            } catch (ValidationException $refused) {
                // The vacancy's manager cannot be theirs (they are the person, report to them, or left): RH fixes it in the vacancy.
                $why = $refused->validator->errors()->first('managerId');

                if ($why !== '') {
                    throw ValidationException::withMessages(['hire' => "El jefe de la vacante no puede ser jefe de esta persona. {$why} Cámbialo en la vacante antes de contratar."]);
                }

                throw $refused;
            }

            return new HireResult('moved', $employeeId);
        }

        $email = $linked->email ?? $candidate->email;

        if ($email === null) {
            throw ValidationException::withMessages(['hire' => 'Esta persona no tiene correo: agrégalo antes de contratarla.']);
        }

        if ($gender === null) {
            throw ValidationException::withMessages(['gender' => 'Elige el sexo de la persona: mujer, hombre u otro.']);
        }

        if ($area === null) {
            throw ValidationException::withMessages(['area' => 'Escribe el área donde trabajará la persona.']);
        }

        $outcome = $this->hires->hire(new NewHireData(
            name: $candidate->name,
            email: $email,
            mobile: $candidate->mobile,
            workCenterId: $workCenterId,
            area: $area,
            jobTitle: $vacancy->title,
            jobCategory: $vacancy->job_category,
            jobLevel: $vacancy->job_level,
            hiredOn: $startOn,
            managerId: $vacancy->hiring_manager_employee_id,
            gender: $gender,
            rehireEmployeeId: $linked?->id,
        ));

        return new HireResult($outcome->status, $outcome->employeeId);
    }

    /**
     * The application hired in the hired stage, tied to the person, and the history says who hired them and whether they
     * already worked here (moved): told by the hire, as linking the person first would make every hire look internal.
     */
    private function record(Application $application, Candidate $candidate, string $employeeId, bool $internal, int $by): void
    {
        $now = CarbonImmutable::now();
        $from = PipelineStage::query()->findOrFail($application->pipeline_stage_id, ['id', 'type']);
        $to = PipelineStage::query()->where('vacancy_id', $application->vacancy_id)->where('type', StageType::Hired)->firstOrFail(['id', 'type']);

        $application->update(['pipeline_stage_id' => $to->id, 'disposition' => Disposition::Hired, 'employee_id' => $employeeId, 'disposed_at' => $now, 'disposed_by_user_id' => $by]);
        $candidate->update(['employee_id' => $employeeId]);
        StageTransition::query()->create([
            'tenant_id' => $application->tenant_id, 'vacancy_id' => $application->vacancy_id, 'application_id' => $application->id,
            'event' => TransitionEvent::Hired, 'from_type' => $from->type, 'to_type' => $to->type, 'from_stage_id' => $from->id, 'to_stage_id' => $to->id,
            'source_id' => $application->source_id, 'actor_key' => "user:{$by}", 'occurred_at' => $now, 'internal' => $internal,
        ]);
    }
}
