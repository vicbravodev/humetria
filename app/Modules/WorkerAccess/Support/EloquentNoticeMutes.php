<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\Tenancy\Data\NoticeTopic;
use App\Modules\WorkerAccess\Contracts\NoticeMutes;
use App\Modules\WorkerAccess\Models\NoticeMute;

final class EloquentNoticeMutes implements NoticeMutes
{
    public function mutedTopics(string $employeeId): array
    {
        return array_values(NoticeMute::query()->where('employee_id', $employeeId)->get(['topic'])->map(fn (NoticeMute $mute): NoticeTopic => $mute->topic)->all());
    }

    public function counts(): array
    {
        $counts = [];

        // At most one row per person and mutable topic (four), so counting here costs no more than a group by.
        foreach (NoticeMute::query()->get(['topic']) as $mute) {
            $counts[$mute->topic->value] = ($counts[$mute->topic->value] ?? 0) + 1;
        }

        return $counts;
    }
}
