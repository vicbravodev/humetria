import { Head, setLayoutProps } from '@inertiajs/react';
import { MapPin } from 'lucide-react';
import AttentionList from '@/components/attendance/attention-list';
import OverviewEmpty from '@/components/attendance/overview-empty';
import OverviewPeriod from '@/components/attendance/overview-period';
import PeopleWeeks from '@/components/attendance/people-weeks';
import WeekSwitch from '@/components/attendance/week-switch';
import PageHeader from '@/components/humetria/page-header';
import { Badge } from '@/components/ui/badge';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { attendanceTrail } from '@/lib/attendance/trail';
import { overviewQuery } from '@/lib/attendance/overview';
import { weekTitle } from '@/lib/attendance/week-text';
import { index } from '@/routes/tenant/attendance';
import type { AttendanceOverviewProps } from '@/types';

/**
 * RH's overview of the registro de jornada (board Resumen of the Asistencia redesign): the three figures of today or of the week, what
 * needs RH (the puesta en marcha among it, while the registro is not ready), then the week of the company, or of one
 * center, person by person. The centers and their zones have their own page (Centros y zonas).
 */
export default function AttendanceIndex(props: AttendanceOverviewProps) {
    const { week, center, counts, hasCenters } = props;
    const tenantSlug = useTenantSlug();
    setLayoutProps({
        breadcrumbs: attendanceTrail('Resumen'),
    });
    const empty = counts.all === 0;

    return (
        <>
            <Head title="Asistencia" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    title="Asistencia"
                    status={
                        <Badge variant={week.over ? 'secondary' : 'default'}>
                            {week.over ? 'Semana cerrada' : 'Semana en curso'}
                        </Badge>
                    }
                    description={weekTitle(week.start, week.end)}
                    // Which centers the week is of: a fact, so it stays when the header shows Asistencia's tabs.
                    facts={[
                        {
                            icon: MapPin,
                            text: center?.name ?? 'Todos tus centros',
                        },
                    ]}
                >
                    <WeekSwitch
                        week={week}
                        to={(start) =>
                            index(tenantSlug, {
                                query: overviewQuery({
                                    ...props.filters,
                                    center: center?.id ?? '',
                                    week: start,
                                }),
                            })
                        }
                    />
                </PageHeader>
                {empty ? (
                    <OverviewEmpty hasCenters={hasCenters} />
                ) : (
                    <>
                        <OverviewPeriod {...props} />
                        <AttentionList {...props} />
                        <PeopleWeeks {...props} />
                    </>
                )}
            </div>
        </>
    );
}
