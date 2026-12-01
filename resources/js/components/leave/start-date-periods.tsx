import StartDateChange from '@/components/leave/start-date-change';
import { dateSpan } from '@/lib/leave/format';
import type { LeaveStartDatePeriod } from '@/types';

const day = (on: string): string => dateSpan(on, on);

/** Each period of the person and the year and days it takes once the date is confirmed. */
export default function StartDatePeriods({
    periods,
}: {
    periods: LeaveStartDatePeriod[];
}) {
    return (
        <div className="rounded-lg border">
            <div className="hidden bg-muted px-4 py-2.5 text-caption text-muted-foreground md:grid md:grid-cols-3 md:gap-4">
                <span>Periodo</span>
                <span>Año de servicio</span>
                <span className="text-right">Días del periodo</span>
            </div>
            <ul>
                {periods.map((period, index) => (
                    <li
                        key={period.anniversaryOn}
                        className={`grid gap-1 px-4 py-3 text-sm md:grid-cols-3 md:gap-4 ${index > 0 ? 'border-t' : ''}`}
                    >
                        <span className="font-medium md:font-normal">
                            Aniversario del {day(period.anniversaryOn)}
                        </span>
                        <StartDateChange period={period} />
                    </li>
                ))}
            </ul>
        </div>
    );
}
