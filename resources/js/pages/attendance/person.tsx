import { Head, setLayoutProps } from '@inertiajs/react';
import PersonCorrections from '@/components/attendance/person-corrections';
import PersonSchedule from '@/components/attendance/person-schedule';
import PersonWeekSection from '@/components/attendance/person-week-section';
import PersonWeeks from '@/components/attendance/person-weeks';
import CountTabs from '@/components/humetria/count-tabs';
import PageHeader from '@/components/humetria/page-header';
import { Badge } from '@/components/ui/badge';
import { useHashTab } from '@/hooks/use-hash-tab';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { attendanceTrail } from '@/lib/attendance/trail';
import { index } from '@/routes/tenant/attendance';
import type { AttendancePersonProps } from '@/types';

const SECTIONS = ['week', 'weeks', 'corrections', 'schedule'] as const;

type Section = (typeof SECTIONS)[number];

const LABELS: Record<Section, string> = {
    week: 'Semana',
    weeks: 'Últimas semanas',
    corrections: 'Correcciones',
    schedule: 'Horario',
};

/**
 * RH's page of one person of the registro (board Persona): their week day by day with how each mark was taken, their last
 * weeks, their requests and their schedule against what they do. Only «Correcciones» counts: what waits.
 */
export default function AttendancePerson(props: AttendancePersonProps) {
    const tenantSlug = useTenantSlug();
    const { person } = props;
    const [section, setSection] = useHashTab<Section>(
        'week',
        SECTIONS,
        'seccion-',
    );
    setLayoutProps({
        breadcrumbs: attendanceTrail(
            { title: 'Resumen', href: index(tenantSlug) },
            person.name,
        ),
    });

    return (
        <>
            <Head title={`${person.name} · Asistencia`} />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    caption={`${person.jobTitle} · ${person.center}`}
                    title={person.name}
                    status={
                        person.active ? undefined : (
                            <Badge variant="outline">Dada de baja</Badge>
                        )
                    }
                />
                <CountTabs
                    label="Secciones de la persona"
                    id="person"
                    views={SECTIONS.map((key) => ({
                        key,
                        label: LABELS[key],
                        ...(key === 'corrections' &&
                        props.pendingCorrections > 0
                            ? { count: props.pendingCorrections }
                            : {}),
                    }))}
                    selected={section}
                    onSelect={setSection}
                >
                    {section === 'week' && (
                        <PersonWeekSection
                            props={props}
                            onSchedule={() => setSection('schedule')}
                        />
                    )}
                    {section === 'weeks' && (
                        <PersonWeeks
                            weeks={props.weeks}
                            since={props.weeksSince}
                            person={person}
                        />
                    )}
                    {section === 'corrections' && (
                        <PersonCorrections
                            corrections={props.corrections}
                            person={person}
                        />
                    )}
                    {section === 'schedule' && <PersonSchedule props={props} />}
                </CountTabs>
            </div>
        </>
    );
}
