import Notice from '@/components/humetria/notice';
import { Badge } from '@/components/ui/badge';
import { zoneCity } from '@/lib/attendance/report-add-end';
import type { ReportMark, ReportPerson } from '@/types';

/**
 * Whose day misses its end, and when it started, at the hour of where it started. A person who left is said so: they can no
 * longer ask for the correction, only RH closes their day.
 */
export default function ReportOpenDay({
    person,
    start,
    timezone,
}: {
    person: Pick<ReportPerson, 'name' | 'jobTitle' | 'active'>;
    start: ReportMark;
    timezone: string;
}) {
    const city = zoneCity(timezone);

    return (
        <>
            <div className="grid gap-0.5 rounded-lg bg-muted px-4 py-3">
                <span className="flex flex-wrap items-center gap-2 font-medium">
                    {person.name} · {person.jobTitle}
                    {!person.active && (
                        <Badge variant="outline">Se dio de baja</Badge>
                    )}
                </span>
                <span className="text-sm text-muted-foreground tabular-nums">
                    Entrada a las {start.time}
                    {city === null ? '' : ` · hora de ${city}`} · sin salida
                </span>
            </div>
            {!person.active && (
                <Notice tone="info">
                    {person.name} ya no puede pedir la corrección desde su
                    portal: solo RH puede cerrar su último día. Cuenta en su
                    registro y en el reporte, como cualquier otro.
                </Notice>
            )}
        </>
    );
}
