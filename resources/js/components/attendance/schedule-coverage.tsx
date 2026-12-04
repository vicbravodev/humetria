import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { coverageDays, tomorrowText } from '@/lib/attendance/schedule-drift';

/**
 * «Con horario cada día» (board Horarios): how many people with a schedule each weekday expects, and whom tomorrow, to
 * answer «¿cuántos llegan?» before opening the Resumen.
 */
export default function ScheduleCoverage({
    coverage,
    today,
}: {
    coverage: number[];
    today: string;
}) {
    return (
        <section
            aria-labelledby="cobertura"
            className="flex flex-wrap items-center gap-x-6 gap-y-4 card p-6"
        >
            <div className="flex min-w-44 flex-col">
                <h2 id="cobertura" className="text-caption">
                    Con horario cada día
                </h2>
                <p className="text-sm text-muted-foreground">
                    Cuántas personas esperas
                </p>
            </div>
            <ul className="flex flex-wrap gap-2">
                {coverageDays(coverage).map((day) => (
                    <li key={day.short}>
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <span
                                    tabIndex={0}
                                    aria-label={day.tip}
                                    className="flex min-w-14 flex-col items-center rounded-md bg-muted px-3 py-1.5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                >
                                    <span className="text-caption text-muted-foreground">
                                        {day.short}
                                    </span>
                                    <span className="ph-mask text-lg font-semibold tabular-nums">
                                        {day.count}
                                    </span>
                                </span>
                            </TooltipTrigger>
                            <TooltipContent>{day.tip}</TooltipContent>
                        </Tooltip>
                    </li>
                ))}
            </ul>
            <p className="ph-mask min-w-52 flex-1 text-sm text-muted-foreground">
                {tomorrowText(coverage, today)}
            </p>
        </section>
    );
}
