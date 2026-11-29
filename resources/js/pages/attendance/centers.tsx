import { Head, setLayoutProps } from '@inertiajs/react';
import CentersZones from '@/components/attendance/centers-zones';
import PageHeader from '@/components/humetria/page-header';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { index } from '@/routes/tenant/attendance';
import type { AttendanceCentersPageProps } from '@/types';

/** The centers in use of the registro, each with whether its people can mark in it, its zones and its QR screens. */
export default function AttendanceCenters({
    centers,
    requiresQr,
}: AttendanceCentersPageProps) {
    const tenantSlug = useTenantSlug();
    setLayoutProps({
        breadcrumbs: [
            { title: 'Asistencia', href: index(tenantSlug) },
            { title: 'Centros y zonas' },
        ],
    });

    return (
        <>
            <Head title="Centros y zonas · Asistencia" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    caption="Asistencia"
                    title="Centros y zonas"
                    description="Las personas marcan dentro de una zona de su centro o con el código de su pantalla; en un centro en campo, desde su celular donde estén."
                />
                <CentersZones centers={centers} requiresQr={requiresQr} />
            </div>
        </>
    );
}
