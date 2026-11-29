import ProgressBar from '@/components/humetria/progress-bar';
import { daysLeft } from '@/lib/surveys/application-text';
import type { ApplicationTime } from '@/types';

/** «Tiempo»: the day an open application is on and how long it takes answers, by the calendar of Mexico. */
export default function TimeCard({
    time,
    closesText,
}: {
    time: ApplicationTime;
    closesText: string;
}) {
    const day = `Día ${time.day} de ${time.days}`;

    return (
        <article className="flex flex-col gap-3 card p-5">
            <p className="text-caption text-muted-foreground uppercase">
                Tiempo
            </p>
            <p>
                <span className="text-3xl font-semibold tabular-nums">
                    {daysLeft(time.left)}
                </span>{' '}
                <span className="text-muted-foreground">para cerrar</span>
            </p>
            <ProgressBar value={time.day} max={time.days} label={day} />
            <p className="text-sm text-muted-foreground">
                {day} · cierra el {closesText} a las 23:59
            </p>
        </article>
    );
}
