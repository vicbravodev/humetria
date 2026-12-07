import { Badge } from '@/components/ui/badge';
import { markName } from '@/lib/attendance/next-step';
import { reviewBadge } from '@/lib/attendance/offline-marks';
import { markClock, markHow } from '@/lib/attendance/punch-view';
import type { WeekMark as Mark } from '@/lib/attendance/week';

/**
 * One mark of a day on its line of time (board «Asistencia: su semana»): the time large on the left, its name and how it was
 * taken in words under it, and why RH corrected it.
 */
export default function WeekMark({ mark }: { mark: Mark }) {
    const badge = reviewBadge(mark);
    const how = [
        markHow(
            mark.corrected ? 'corrected' : mark.evidence,
            !mark.corrected && mark.offline ? 'offline' : null,
        ),
        mark.nextDay ? 'del día siguiente' : null,
    ].filter((part) => part !== null);

    return (
        <li className="relative flex flex-col pl-6 before:absolute before:top-6 before:left-1 before:size-2 before:rounded-full before:bg-primary">
            <div className="flex min-h-14 items-center gap-3">
                <b className="min-w-[58px] text-lg leading-6 font-semibold tabular-nums">
                    {markClock(mark)}
                </b>
                <span className="flex flex-1 flex-col text-base">
                    <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
                        {markName(mark.type)}
                        {badge !== null && (
                            <Badge variant={badge.variant}>{badge.label}</Badge>
                        )}
                    </span>
                    {how.length > 0 && (
                        <small className="text-base text-muted-foreground">
                            {how.join(' · ')}
                        </small>
                    )}
                </span>
            </div>
            {mark.reviewNote !== undefined && (
                <p className="pb-2 text-base text-muted-foreground">
                    Lo que RH encontró: {mark.reviewNote}
                </p>
            )}
            {mark.reason !== null && (
                <p className="pb-2 text-base text-muted-foreground">
                    Motivo de la corrección: {mark.reason}
                </p>
            )}
        </li>
    );
}
