<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Jobs\SendStageChanged;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\StageTransition;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * A person of RH moves an application to another stage of its vacancy, and the history keeps who and when. Never to an
 * offer (the offer brings it there, Task 20) nor to a hire (only hiring does, Task 21). A rejected application moved comes
 * back to the process, its reason cleared; a withdrawn or hired one does not move: that was the candidate's, or is done.
 * When the stage tells the candidate and the application went forward, the email («avanzó») leaves after the commit; a move
 * back tells nothing.
 */
final readonly class MoveApplication
{
    /** The stages a person never moves an application into by hand. */
    public const array RESERVED = [StageType::Offer, StageType::Hired]; // @pest-mutate-ignore: RemoveArrayItem

    /**
     * @throws ValidationException on `stage_id` when the stage is reserved or of another vacancy, and on `application_ids`
     *                             when the application cannot move.
     */
    public function handle(Application $application, PipelineStage $to, int $by): void
    {
        if ($to->vacancy_id !== $application->vacancy_id || in_array($to->type, self::RESERVED, true)) {
            throw ValidationException::withMessages(['stage_id' => in_array($to->type, self::RESERVED, true)
                ? 'A Oferta se llega al enviar la oferta y a Contratados al contratar: no se mueve a mano.'
                : 'Esa etapa no es de esta vacante.']);
        }

        if ($application->pipeline_stage_id === $to->id && $application->disposition === Disposition::Active) {
            return;
        }

        $forward = DB::transaction(function () use ($application, $to, $by): ?bool {
            $now = CarbonImmutable::now();
            // Read as the row stands, locked: where it comes from and whether it was rejected decide what the history says.
            $current = Application::query()->whereKey($application->id)->lockForUpdate()->first(['id', 'pipeline_stage_id', 'disposition']);

            if ($current === null || ! in_array($current->disposition, [Disposition::Active, Disposition::Rejected], true)) {
                throw ValidationException::withMessages(['application_ids' => 'Una postulación retirada por el candidato o ya contratada no se mueve.']);
            }

            // Already there by the time the lock came: nothing happened, nothing to record.
            if ($current->pipeline_stage_id === $to->id && $current->disposition === Disposition::Active) {
                return null;
            }

            $from = PipelineStage::query()->findOrFail($current->pipeline_stage_id, ['id', 'type', 'position']);
            Application::query()->whereKey($application->id)
                ->update(['pipeline_stage_id' => $to->id, 'disposition' => Disposition::Active, 'rejection_reason_id' => null, 'disposed_at' => null, 'disposed_by_user_id' => null]);

            StageTransition::query()->create([
                'tenant_id' => $application->tenant_id, 'vacancy_id' => $application->vacancy_id, 'application_id' => $application->id,
                'event' => $current->disposition === Disposition::Rejected ? TransitionEvent::Restored : TransitionEvent::Moved,
                'from_type' => $from->type, 'to_type' => $to->type, 'from_stage_id' => $from->id, 'to_stage_id' => $to->id, 'source_id' => $application->source_id, 'actor_key' => "user:{$by}", 'occurred_at' => $now,
            ]);

            return $to->position > $from->position;
        });

        if ($forward === null) {
            return;
        }

        if ($forward && $to->notify_candidate) {
            SendStageChanged::dispatch($application->tenant_id, $application->id);
        }

        Log::info('recruitment.application_moved', ['application_id' => $application->id, 'vacancy_id' => $application->vacancy_id, 'to' => $to->type->value, 'by' => $by]);
    }
}
