<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * The work centers where Gastos is on (diseño §5.7): exactly the ones given. A center that is added must be in use and of
 * the company; one already on stays on even if it was archived since. Requests already made are not touched.
 */
final readonly class SaveCenters
{
    public function __construct(private CurrentTenant $tenant, private WorkCenters $centers) {}

    /**
     * @param  list<string>  $workCenterIds
     *
     * @throws ValidationException
     */
    public function handle(array $workCenterIds): void
    {
        $workCenterIds = array_values(array_unique($workCenterIds));

        DB::transaction(function () use ($workCenterIds): void {
            $current = ExpenseCenter::workCenterIds();
            $added = array_values(array_diff($workCenterIds, $current));

            foreach ($added as $id) {
                if ($this->centers->findActive($id) === null) {
                    throw ValidationException::withMessages(['work_center_id' => 'Elige un centro de trabajo en uso.']);
                }
            }

            ExpenseCenter::query()->whereNotIn('work_center_id', $workCenterIds)->delete();

            foreach ($added as $id) {
                ExpenseCenter::query()->create(['tenant_id' => $this->tenant->id(), 'work_center_id' => $id]);
            }

            Log::info('expenses.centers_saved', ['centers' => count($workCenterIds), 'added' => count($added), 'removed' => count(array_diff($current, $workCenterIds))]);
        });
    }
}
