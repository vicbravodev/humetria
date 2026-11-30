import CompanyMark from '@/components/company-mark';
import KioskStatus from '@/components/attendance/kiosk-status';
import { clockNow } from '@/lib/attendance/correction';
import { dayTitle } from '@/lib/attendance/week-text';

/**
 * The top of the screen: whose center it is (the company's mark: its logo, or its initials and name), and the center's clock
 * with its zone named; a chip says so when the connection is lost.
 */
export default function KioskHeader({
    company,
    center,
    online,
    now,
    timezone,
    timezoneLabel,
}: {
    company: string;
    center: string;
    online: boolean;
    now: number;
    timezone: string;
    timezoneLabel: string;
}) {
    const { date, time } = clockNow(new Date(now), timezone);

    return (
        <header className="flex w-full flex-wrap items-center justify-between gap-4">
            <div className="flex min-w-0 flex-col gap-1">
                <div className="text-h3">
                    <CompanyMark name={company} className="h-12" />
                </div>
                <p className="text-lg text-muted-foreground">{center}</p>
            </div>
            <div className="flex items-center gap-6">
                {!online && <KioskStatus online={false} />}
                <div className="flex flex-col items-end">
                    <p className="text-4xl font-semibold tabular-nums">
                        {time}
                    </p>
                    <p className="text-lg text-muted-foreground">
                        {dayTitle(date)} · {timezoneLabel}
                    </p>
                </div>
            </div>
        </header>
    );
}
