import { Head, setLayoutProps } from '@inertiajs/react';
import {
    Briefcase,
    Clock,
    MapPin,
    MonitorSmartphone,
    Users,
} from 'lucide-react';
import CenterMode from '@/components/attendance/center-mode';
import CenterRules from '@/components/attendance/center-rules';
import CenterScreens from '@/components/attendance/center-screens';
import CenterVisitors from '@/components/attendance/center-visitors';
import CenterZones from '@/components/attendance/center-zones';
import PageHeader from '@/components/humetria/page-header';
import ReadOnlyNotice from '@/components/humetria/read-only-notice';
import { Badge } from '@/components/ui/badge';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { attendanceTrail } from '@/lib/attendance/trail';
import { centerState } from '@/lib/attendance/center-state';
import { centers } from '@/routes/tenant/attendance';
import type { AttendanceCenterPageProps } from '@/types';

/**
 * A center of the registro (header with its facts, then its parts): its zones and their map across the page, and below
 * them how its people mark beside its QR screens (one over the other when narrow).
 */
export default function AttendanceCenter({
    center,
    centerAddress,
    timezone,
    people,
    zones,
    kiosks,
    visitors,
    canManage,
    qrSeconds,
    requiresQr,
    screens,
    tolerance,
    mode,
    rules,
    timeRules,
}: AttendanceCenterPageProps) {
    const tenantSlug = useTenantSlug();
    const state = centerState(
        { zones: zones.total, screens, mode },
        requiresQr,
    );
    setLayoutProps({
        breadcrumbs: attendanceTrail(
            { title: 'Centros y zonas', href: centers(tenantSlug) },
            center.name,
        ),
    });

    return (
        <>
            <Head title={`${center.name} · Asistencia`} />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    caption="Centro de trabajo"
                    title={center.name}
                    status={
                        <Badge variant={state.variant}>{state.label}</Badge>
                    }
                    facts={[
                        { icon: Briefcase, text: center.mainActivity },
                        { icon: Clock, text: timezone.label },
                        {
                            icon: Users,
                            text:
                                people === 1
                                    ? '1 persona'
                                    : `${people} personas`,
                        },
                        {
                            icon: MapPin,
                            text:
                                zones.total === 1
                                    ? '1 zona'
                                    : `${zones.total} zonas`,
                        },
                        {
                            icon: MonitorSmartphone,
                            text:
                                screens === 1
                                    ? '1 pantalla activa'
                                    : `${screens} pantallas activas`,
                        },
                    ]}
                />
                {!canManage && <ReadOnlyNotice />}
                <CenterVisitors visitors={visitors} />
                <CenterZones
                    zones={zones}
                    centerId={center.id}
                    centerAddress={centerAddress}
                    canManage={canManage}
                    tolerance={tolerance}
                />
                {/* One under another across the page: the short card of the rules beside the tall one of the screens left a hole. */}
                <CenterMode
                    centerId={center.id}
                    mode={mode}
                    canManage={canManage}
                >
                    <CenterRules
                        centerId={center.id}
                        rules={rules}
                        timeRules={timeRules}
                        mode={mode}
                        zones={zones.total}
                        canManage={canManage}
                    />
                </CenterMode>
                <CenterScreens
                    kiosks={kiosks}
                    centerId={center.id}
                    canManage={canManage}
                    qrSeconds={qrSeconds}
                    active={screens}
                />
            </div>
        </>
    );
}
