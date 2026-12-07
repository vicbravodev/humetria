import RequestDayCard from '@/components/attendance/request-day-card';
import type { WeekRequest } from '@/lib/attendance/correction';
import { requestDays } from '@/lib/attendance/request-days';

/** What the person asked RH to correct in the week, by day: asked together, resolved together. */
export default function WeekRequests({
    requests,
}: {
    requests: WeekRequest[];
}) {
    const days = requestDays(requests);

    if (days.length === 0) {
        return null;
    }

    return (
        <section
            aria-labelledby="week-requests-title"
            className="flex flex-col gap-3 card p-6"
        >
            <h2 id="week-requests-title" className="text-h3">
                Sus solicitudes de corrección
            </h2>
            <ul className="flex flex-col divide-y">
                {days.map((day) => (
                    <RequestDayCard key={day.day} day={day} />
                ))}
            </ul>
        </section>
    );
}
