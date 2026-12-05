import CompanyMark from '@/components/company-mark';
import { clockNow } from '@/lib/attendance/correction';
import { dayTitle } from '@/lib/attendance/week-text';

/** The top of the tablet: whose center it is (the company's mark) and the center's clock with its zone named. */
export default function TabletHeader({
    company,
    center,
    now,
    timezone,
    timezoneLabel,
}: {
    company: string;
    center: string;
    now: number;
    timezone: string;
    timezoneLabel: string;
}) {
    const { date, time } = clockNow(new Date(now), timezone);

    return (
        <header className="flex w-full flex-wrap items-start justify-between gap-4">
            <div className="flex min-w-0 flex-col gap-1">
                <div className="text-h3">
                    <CompanyMark name={company} className="h-10" />
                </div>
                <p className="text-lg text-muted-foreground">{center}</p>
            </div>
            <div className="ml-auto flex flex-col items-end text-right">
                <p className="text-4xl font-semibold tabular-nums">{time}</p>
                <p className="text-lg text-muted-foreground">
                    {dayTitle(date)} · {timezoneLabel}
                </p>
            </div>
        </header>
    );
}
