<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Actions\RecordAudit;
use App\Modules\Attendance\Exceptions\OwnRecordRefused;
use App\Modules\Attendance\Exceptions\PersonCentersRefused;
use App\Modules\Attendance\Models\AttendancePersonCenter;
use App\Modules\Attendance\Support\OwnRecord;
use App\Modules\Attendance\Support\PersonCenters;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The centers a person may also mark in besides their base one (criterio 4.2), replaced by the list given, in its order:
 * up to 3 (the request says so), each an active center of the company that is not their base. Never one's own (OwnRecord,
 * criterio 5.4). The audit trail keeps the ids before and after; the log, how many.
 */
final readonly class SavePersonCenters
{
    public const string NOT_BASE = 'Su centro base ya es suyo: elige otros.';

    public const string NOT_AVAILABLE = 'Ese centro ya no está disponible.';

    public function __construct(private CurrentTenant $tenant, private WorkCenters $workCenters, private RecordAudit $audit, private OwnRecord $own) {}

    /**
     * @param  list<string>  $centerIds  distinct, at most 3
     *
     * @throws PersonCentersRefused when one is the base, archived or of another company
     * @throws OwnRecordRefused when it is the record of the one who sets it
     */
    public function handle(RosterEntry $person, array $centerIds, ?int $userId): void
    {
        DB::transaction(function () use ($person, $centerIds, $userId): void {
            foreach ($centerIds as $id) {
                if ($id === $person->workCenterId) {
                    throw new PersonCentersRefused(self::NOT_BASE);
                }

                if ($this->workCenters->lockActive($id) === null) {
                    throw new PersonCentersRefused(self::NOT_AVAILABLE);
                }
            }

            $this->own->check($userId, $person->id, 'save_person_centers');
            $before = PersonCenters::of($person->id, $person->workCenterId);
            AttendancePersonCenter::query()->where('employee_id', $person->id)->delete();

            foreach ($centerIds as $slot => $id) {
                AttendancePersonCenter::query()->create(['tenant_id' => $this->tenant->id(), 'employee_id' => $person->id, 'work_center_id' => $id, 'slot' => $slot + 1]);
            }

            $this->audit->handle('attendance.person_centers_saved', null, ['employee_id' => $person->id, 'before' => $before, 'after' => $centerIds]);
        });

        Log::info('attendance.person_centers_saved', ['employee_id' => $person->id, 'count' => count($centerIds)]);
    }
}
