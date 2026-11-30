import type { LeaveStartDatePeriod } from '@/types';

/** The year and the days one period takes once the date is confirmed, or that it stays as it is. */
export default function StartDateChange({
    period,
}: {
    period: LeaveStartDatePeriod;
}) {
    const delta = period.toDays - period.fromDays;

    if (period.toYears === period.fromYears) {
        return (
            <>
                <span className="text-muted-foreground">
                    Año {period.fromYears}, sin cambio
                </span>
                <span className="text-muted-foreground tabular-nums md:text-right">
                    {period.fromDays} días
                </span>
            </>
        );
    }

    return (
        <>
            <span>
                Año {period.fromYears} → <strong>año {period.toYears}</strong>
            </span>
            <span className="tabular-nums md:text-right">
                {period.fromDays} → <strong>{period.toDays}</strong> días
                {delta !== 0 && (
                    <span className="text-primary">
                        {' '}
                        ({delta > 0 ? `+${delta}` : `−${-delta}`})
                    </span>
                )}
            </span>
        </>
    );
}
