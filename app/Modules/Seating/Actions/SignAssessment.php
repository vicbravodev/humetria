<?php

declare(strict_types=1);

namespace App\Modules\Seating\Actions;

use App\Actions\RecordAudit;
use App\Modules\Instruments\Contracts\SeatingAssessment;
use App\Modules\Seating\Enums\AssessmentStatus;
use App\Modules\Seating\Events\RiskAssessmentSigned;
use App\Modules\Seating\Models\RiskAssessment;
use App\Modules\Seating\Support\AssessmentSnapshot;
use App\Modules\Seating\Support\AssessmentText;
use App\Modules\Telework\Contracts\Committee;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Signs an assessment: the platform calculates the total and the level of the DOF's tables, freezes the facts of Quinta C
 * and records who signed and when. Only a member of the center's Comisión signs (criterio C-07), once: under a row lock, a
 * second request finds it signed and leaves it as it is. In the panel it is signed with the account's key (spec «Firma por
 * documento» §7): with the acta's id, the text the Comisión signed must be the one it freezes, or nothing is signed.
 */
final readonly class SignAssessment
{
    public function __construct(private SeatingAssessment $instrument, private Committee $committee, private AssessmentSnapshot $snapshot, private AssessmentText $text, private RecordAudit $audit) {}

    /**
     * @param  string|null  $signatureId  the acta signed with the account's key; null only where there is no acta (the demo)
     * @param  string|null  $signedText  the text of that acta
     *
     * @throws AuthorizationException when the user does not sit on the center's Comisión.
     * @throws ValidationException when a condition or a datum of Quinta C is missing, or the text signed is not this one.
     */
    public function handle(RiskAssessment $assessment, int $userId, ?string $signatureId = null, ?string $signedText = null): RiskAssessment
    {
        if (! $this->committee->isMember($userId, $assessment->work_center_id)) {
            throw new AuthorizationException;
        }

        $signedNow = false;
        $result = DB::transaction(function () use ($assessment, $userId, $signatureId, $signedText, &$signedNow): RiskAssessment {
            $locked = RiskAssessment::query()->whereKey($assessment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === AssessmentStatus::Signed) {
                return $locked;
            }

            [$facts, $score] = $this->snapshot->ready($locked, $userId);

            if ($signatureId !== null && $this->text->of($locked, $facts, $score->total, $score->level->label()) !== $signedText) {
                throw ValidationException::withMessages(['sign' => 'La evaluación cambió mientras se firmaba: léela de nuevo y fírmala.']);
            }

            $locked->forceFill([
                'total' => $score->total,
                'level' => $score->level,
                'instrument_version' => $this->instrument->definition()->version,
                'status' => AssessmentStatus::Signed,
                'snapshot' => $facts,
                'reassessment_due' => false,
                'signed_by' => $userId,
                'signed_at' => now(),
                'signature_id' => $signatureId,
            ])->save();

            // Ids and level only: the scores and the person are the evidence, not something to copy around.
            $record = ['assessment_id' => $locked->id, 'work_center_id' => $locked->work_center_id, 'level' => $score->level->value];
            $record = $signatureId === null ? $record : [...$record, 'signature_id' => $signatureId];
            $this->audit->handle('seating.assessment_signed', $locked, $record);
            Log::info('seating.assessment_signed', $record);
            $signedNow = true;

            return $locked;
        });

        // Signed inside the acta's transaction, the person is asked to confirm only once it is kept.
        if ($signedNow && $result->level !== null) {
            $event = new RiskAssessmentSigned($result->employee_id, $result->work_center_id, $result->level);
            DB::afterCommit(fn () => Event::dispatch($event));
        }

        return $result;
    }
}
