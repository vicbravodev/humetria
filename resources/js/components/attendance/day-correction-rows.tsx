import { Plus } from 'lucide-react';
import DayCorrectionRow from '@/components/attendance/day-correction-row';
import Notice from '@/components/humetria/notice';
import type { DayRows } from '@/hooks/use-day-rows';
import { showsNextDay } from '@/lib/attendance/day-correction';

/** The marks of the day, one under another, with the way to add one that is missing and what already waits for RH. */
export default function DayCorrectionRows({
    day,
    misfit,
}: {
    day: DayRows;
    /** The row whose hour does not fit; null with none. */
    misfit: string | null;
}) {
    const added = day.rows.some((row) => row.markId === null);

    return (
        <>
            <ul className="flex flex-col divide-y empty:hidden">
                {day.rows.map((row, place) => (
                    <DayCorrectionRow
                        key={row.key}
                        row={row}
                        invalid={row.key === misfit}
                        nextDayOffered={showsNextDay(day.rows, place)}
                        onChange={(change) => day.change(row.key, change)}
                        onRemove={() => day.remove(row.key)}
                    />
                ))}
            </ul>
            <button
                type="button"
                className="inline-flex min-h-11 items-center gap-2 self-start rounded-lg border border-input bg-card px-3.5 text-base font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                onClick={day.add}
            >
                <Plus aria-hidden className="size-5 text-primary" />
                {added ? 'Me faltó otra marca' : 'Me faltó una marca'}
            </button>
            {day.rows.some((row) => row.asked !== null) && (
                <Notice tone="info" size="portal">
                    <p>
                        <strong>Ya está pedido</strong>
                    </p>
                    <p>
                        Lo pendiente se cambia cuando Recursos Humanos lo
                        resuelva. Si una hora está mal, pídale que la rechace.
                    </p>
                </Notice>
            )}
        </>
    );
}
