<?php

declare(strict_types=1);

namespace App\Modules\Seating\Actions;

use App\Actions\RecordAudit;
use App\Modules\Instruments\Contracts\SeatingAssessment;
use App\Modules\Seating\Enums\Sector;
use App\Modules\Seating\Models\SeatingProfile;
use App\Modules\Seating\Models\StandingPosition;
use App\Modules\Seating\Support\Today;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * A work center declares its sector (criterio C-03) and whether it has people working standing; where nobody does, the
 * sector may be left undeclared. Declaring again replaces the declaration, with the new date and author, and leaves its certificate unsigned. The nature of the
 * work counts only in an industrial center: a center that is not one any more loses the exemptions of its positions, and
 * each takes its result of Figura 1 from its own answers.
 */
final readonly class DeclareProfile
{
    public function __construct(private CurrentTenant $tenant, private RecordAudit $audit, private SeatingAssessment $assessment) {}

    public function handle(string $workCenterId, ?Sector $sector, bool $noStandingPositions, ?string $note, int $userId): SeatingProfile
    {
        return DB::transaction(function () use ($workCenterId, $sector, $noStandingPositions, $note, $userId): SeatingProfile {
            $profile = SeatingProfile::query()->updateOrCreate(['work_center_id' => $workCenterId], [
                'tenant_id' => $this->tenant->id(),
                'sector' => $sector,
                'no_standing_positions' => $noStandingPositions,
                'declared_by' => $userId,
                'declared_on' => Today::date(),
                'note' => $note,
                // A new declaration is a new certificate: whoever declared signs it again (spec «Firma por documento» §7).
                'certificate_signature_id' => null,
            ]);

            if ($sector !== Sector::Industrial) {
                $this->clearNature($workCenterId);
            }

            $record = ['work_center_id' => $workCenterId, 'sector' => $sector?->value, 'no_standing_positions' => $noStandingPositions];
            $this->audit->handle('seating.profile_declared', $profile, $record);
            Log::info('seating.profile_declared', $record);

            return $profile;
        });
    }

    private function clearNature(string $workCenterId): void
    {
        foreach (StandingPosition::query()->where('work_center_id', $workCenterId)->whereNotNull('nature_allows')->get() as $position) {
            $position->update([
                'nature_allows' => null,
                'nature_reason' => null,
                'placement' => $this->assessment->placement($position->can_work_seated, $position->has_space_for_seat, $position->needs_to_be_nearby),
            ]);
            Log::info('seating.position_nature_cleared', ['work_center_id' => $workCenterId, 'position_id' => $position->id]);
        }
    }
}
