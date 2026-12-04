import { Badge } from '@/components/ui/badge';
import { markName } from '@/lib/attendance/next-step';
import { REQUEST_DAY_BADGES } from '@/lib/attendance/request-days';
import type { RequestDay } from '@/lib/attendance/request-days';

/** The requests of one day: where it stands, what still waits with the hour it had, and what RH resolved. */
export default function RequestDayCard({ day }: { day: RequestDay }) {
    const badge = REQUEST_DAY_BADGES[day.status];

    return (
        <li className="flex flex-col gap-2 py-3 text-base">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="font-semibold">{day.title}</span>
                <Badge variant={badge.variant}>{badge.label}</Badge>
            </div>
            {day.waiting.length > 0 && (
                <ul className="flex flex-col gap-2">
                    {day.waiting.map((request) => (
                        <li
                            key={request.id}
                            className="flex items-center gap-3"
                        >
                            <b className="min-w-[58px] text-lg font-semibold tabular-nums">
                                {request.time}
                            </b>
                            <span className="flex flex-col">
                                {markName(request.type)}
                                <small className="text-base text-muted-foreground tabular-nums">
                                    {request.previous === null
                                        ? 'Marca que faltaba'
                                        : `Antes ${request.previous}`}
                                </small>
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            {day.lines.map((line) => (
                <p key={line}>{line}</p>
            ))}
            {day.status === 'pending' && (
                <p className="text-muted-foreground">
                    Recursos Humanos le avisa una sola vez cuando la resuelva.
                </p>
            )}
        </li>
    );
}
