<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Models\HiringManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * RH takes the mark away: «Contratación» leaves the person's portal at their next page. Their vacancies keep them as hiring
 * manager (the editor no longer offers them, so saving one leaves it without), and their requisitions stay as they are.
 */
final readonly class DisableHiringManager
{
    public function __construct(private RecordAudit $audit) {}

    public function handle(HiringManager $manager, int $by): void
    {
        DB::transaction(function () use ($manager): void {
            $manager->delete();
            $this->audit->handle('recruitment.hiring_manager_disabled', $manager, ['employee_id' => $manager->employee_id]);
        });

        Log::info('recruitment.hiring_manager_disabled', ['employee_id' => $manager->employee_id, 'by' => $by]);
    }
}
