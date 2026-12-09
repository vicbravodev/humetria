import { ribbonTips } from '@/lib/attendance/week-ribbon';
import WeekRibbon from '@/components/humetria/week-ribbon';
import { Badge } from '@/components/ui/badge';
import {
    restLabel,
    scheduleDays,
    scheduleRibbon,
} from '@/lib/attendance/schedule';
import { lunchLabel } from '@/lib/attendance/schedule-lunch';
import { startLabel } from '@/lib/attendance/schedule-starts';
import { comingNote, sinceText } from '@/lib/attendance/schedule-validity';
import type { WorkSchedule } from '@/types';

/** The week agreed as its ribbon with the days in a row and the rests; or that there is none and what is counted then. */
export default function ScheduleWeekCell({
    schedule,
    upcoming,
}: {
    schedule: WorkSchedule | null;
    upcoming: readonly WorkSchedule[];
}) {
    const coming = comingNote(upcoming, schedule !== null);

    if (schedule === null) {
        return (
            <div className="flex flex-col items-start gap-1">
                <Badge variant="warning">Sin horario</Badge>
                <span className="text-caption text-muted-foreground">
                    Se cuentan 8 h al día
                </span>
                {coming !== null && (
                    <span className="text-caption text-muted-foreground">
                        {coming}
                    </span>
                )}
            </div>
        );
    }

    // Under 1280 px, beside the menu, the days go under the bars: the person's name keeps the width.
    return (
        <div className="flex flex-col items-start gap-1.5 xl:flex-row xl:items-center xl:gap-3">
            <WeekRibbon
                days={scheduleRibbon(schedule.minutes)}
                tips={ribbonTips(scheduleRibbon(schedule.minutes), 'pactadas')}
                labeled
            />
            <div className="flex flex-col">
                <span className="tabular-nums">
                    {scheduleDays(schedule.minutes)}
                </span>
                <span className="text-caption text-muted-foreground">
                    {[
                        startLabel(schedule.minutes, schedule.starts),
                        lunchLabel(schedule.lunchMinutes, schedule.lunchRule),
                        restLabel(schedule.minutes),
                    ]
                        .filter((part) => part !== null)
                        .join(' · ')}
                </span>
                {(schedule.validFrom !== null || coming !== null) && (
                    <span className="text-caption text-muted-foreground">
                        {[
                            schedule.validFrom === null
                                ? null
                                : sinceText(schedule.validFrom),
                            coming,
                        ]
                            .filter((part) => part !== null)
                            .join(' · ')}
                    </span>
                )}
            </div>
        </div>
    );
}
