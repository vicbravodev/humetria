import CompanyMark from '@/components/company-mark';
import KioskStatus from '@/components/attendance/kiosk-status';
import WallClock from '@/components/humetria/wall-clock';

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
                <WallClock
                    now={now}
                    timezone={timezone}
                    timezoneLabel={timezoneLabel}
                />
            </div>
        </header>
    );
}
