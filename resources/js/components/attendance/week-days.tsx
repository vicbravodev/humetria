import WeekDay from '@/components/attendance/week-day';
import type { WeekRequest } from '@/lib/attendance/correction';
import { pendingSaid } from '@/lib/attendance/request-days';
import type { WeekDay as Day } from '@/lib/attendance/week';

/** The seven days of the week, folded, each with its marks and the way to correct it (board «Asistencia: su semana»). */
export default function WeekDays({
    days,
    requests,
    onAsk,
}: {
    days: Day[];
    requests: WeekRequest[];
    /** Opens the correction of a day. */
    onAsk: (date: string) => void;
}) {
    return (
        <section aria-labelledby="week-days-title">
            <h2
                id="week-days-title"
                className="mb-2 text-base font-medium text-muted-foreground"
            >
                Sus marcas
            </h2>
            <ol className="flex flex-col card px-6">
                {days.map((day) => (
                    <WeekDay
                        key={day.date}
                        day={day}
                        waits={pendingSaid(requests, day.date) !== null}
                        onAsk={() => onAsk(day.date)}
                    />
                ))}
            </ol>
            <p className="mt-3 text-base text-muted-foreground">
                Si una marca está mal o le faltó una, abra el día y toque
                «Corregir este día». Recursos Humanos lo revisa.
            </p>
        </section>
    );
}
