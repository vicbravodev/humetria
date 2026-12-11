import { Head, setLayoutProps } from '@inertiajs/react';
import { MapPin } from 'lucide-react';
import SchedulePeople from '@/components/attendance/schedule-people';
import PageHeader from '@/components/humetria/page-header';
import ReadOnlyNotice from '@/components/humetria/read-only-notice';
import { attendanceTrail } from '@/lib/attendance/trail';
import { duration } from '@/lib/attendance/week-text';
import type { AttendanceSchedulesProps } from '@/types';

/**
 * The people's agreed schedules (pantalla Empleados: header, search, center and tabs with counts, the people page by page):
 * with them the hours of each day are split into ordinary and overtime.
 */
export default function AttendanceSchedules(props: AttendanceSchedulesProps) {
    setLayoutProps({
        breadcrumbs: attendanceTrail('Horarios'),
    });

    return (
        <>
            <Head title="Horarios · Asistencia" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    title="Horarios"
                    description={`El horario que cada persona acordó: lo que trabaje de más cuenta como tiempo extra. Cada día se cuenta con el horario vigente ese día. En ${props.weeklyMaximum.year} la jornada ordinaria es de hasta ${duration(props.weeklyMaximum.minutes)} a la semana.`}
                    facts={[
                        {
                            icon: MapPin,
                            text: props.center?.name ?? 'Todos tus centros',
                        },
                    ]}
                />
                {!props.canManage && <ReadOnlyNotice />}
                <SchedulePeople {...props} />
            </div>
        </>
    );
}
