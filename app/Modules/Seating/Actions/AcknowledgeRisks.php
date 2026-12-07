<?php

declare(strict_types=1);

namespace App\Modules\Seating\Actions;

use App\Modules\Seating\Enums\AssessmentStatus;
use App\Modules\Seating\Models\RiskAcknowledgment;
use App\Modules\Seating\Models\RiskAssessment;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Illuminate\Support\Facades\Log;

/**
 * The person confirms, from their portal, that they were informed of the risks and measures of their current signed
 * assessment (Quinta H), with the date and time. Once per assessment: confirming again changes nothing. A change of measures
 * does not ask again; a new signed assessment does. Signed with a stroke and their key, or at the tablet (spec «Firma por
 * documento» §7), it keeps the acta's id; without one it is a confirmation without a signature.
 */
final readonly class AcknowledgeRisks
{
    public function __construct(private CurrentTenant $tenant) {}

    /**
     * @param  string|null  $signatureId  the acta the person signed; null for a confirmation without a signature
     */
    public function handle(string $employeeId, ?string $signatureId = null): RiskAcknowledgment
    {
        $assessment = RiskAssessment::query()->where('employee_id', $employeeId)->where('status', AssessmentStatus::Signed)->latest('signed_at')->firstOrFail();

        $acknowledgment = RiskAcknowledgment::query()->createOrFirst(['assessment_id' => $assessment->id], [
            'tenant_id' => $this->tenant->id(),
            'employee_id' => $employeeId,
            'acknowledged_at' => now(),
            'signature_id' => $signatureId,
        ]);

        if ($acknowledgment->wasRecentlyCreated) {
            $record = ['assessment_id' => $assessment->id, 'work_center_id' => $assessment->work_center_id];
            Log::info('seating.acknowledged', $signatureId === null ? $record : [...$record, 'signature_id' => $signatureId]);
        }

        return $acknowledgment;
    }
}
