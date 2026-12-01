<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

use App\Models\AuditEntry;
use App\Modules\Organization\Contracts\Placements;
use App\Modules\Organization\Models\Employee;
use Carbon\CarbonImmutable;

/**
 * Read from the audit entries that editing and moving a person leave (Placement::diff): no other record says where they were.
 */
final class AuditedPlacements implements Placements
{
    /** @var list<string> the events that keep where the person worked before and after. */
    private const array EVENTS = ['employee.updated', 'employee.position_changed'];

    public function centerOn(string $employeeId, CarbonImmutable $date): ?string
    {
        $employee = Employee::query()->find($employeeId, ['id', 'work_center_id']);

        if ($employee === null) {
            return null;
        }

        $center = $employee->work_center_id;
        $day = $date->toDateString();

        // Back from today: each change that came after the day is undone, the newest first.
        foreach (AuditEntry::query()->where('subject_type', $employee->getMorphClass())->where('subject_id', $employee->id)->whereIn('event', self::EVENTS)
            ->whereNotNull('metadata->changes->work_center_id')->orderByDesc('created_at')->orderByDesc('id')->get() as $entry) {
            if (self::effectiveOn($entry) <= $day) {
                break;
            }

            $before = data_get($entry->metadata, 'changes.work_center_id.before');
            $center = is_string($before) ? $before : null;
        }

        return $center;
    }

    private static function effectiveOn(AuditEntry $entry): string
    {
        $recorded = CarbonImmutable::instance($entry->created_at)->setTimezone(config()->string('app.display_timezone'))->toDateString();
        $effective = $entry->metadata['effective_on'] ?? null;

        return is_string($effective) ? min($effective, $recorded) : $recorded;
    }
}
