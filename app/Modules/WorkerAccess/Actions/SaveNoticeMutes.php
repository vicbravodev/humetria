<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Actions;

use App\Modules\Tenancy\Contracts\CompanyNoticeTopics;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Data\NoticeTopic;
use App\Modules\WorkerAccess\Models\NoticeMute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Saves the notice topics the person turned off on WhatsApp, replacing what they had. A topic the person may never mute, or
 * one the company does not let them mute, is ignored.
 */
final readonly class SaveNoticeMutes
{
    public function __construct(private CurrentTenant $tenant, private CompanyNoticeTopics $topics) {}

    /**
     * @param  list<NoticeTopic>  $muted
     */
    public function handle(string $employeeId, array $muted): void
    {
        $tenantId = $this->tenant->id();
        $settings = $this->topics->settings($tenantId);
        $allowed = array_values(array_unique(array_map(
            fn (NoticeTopic $topic): string => $topic->value,
            array_filter($muted, fn (NoticeTopic $topic): bool => $topic->personMayMute() && $settings[$topic->value]->personCanMute),
        )));

        DB::transaction(function () use ($tenantId, $employeeId, $allowed): void {
            NoticeMute::query()->where('employee_id', $employeeId)->delete();

            foreach ($allowed as $topic) {
                NoticeMute::query()->create(['tenant_id' => $tenantId, 'employee_id' => $employeeId, 'topic' => $topic]);
            }
        });

        Log::info('worker_access.notice_preferences_saved', ['muted' => count($allowed)]);
    }
}
