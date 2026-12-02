import { Head, setLayoutProps } from '@inertiajs/react';
import CorrectionRequests from '@/components/attendance/correction-requests';
import OfflineQueue from '@/components/attendance/offline-queue';
import CountTabs from '@/components/humetria/count-tabs';
import PageHeader from '@/components/humetria/page-header';
import ReadOnlyNotice from '@/components/humetria/read-only-notice';
import SearchField from '@/components/humetria/search-field';
import { useChosenRequest } from '@/hooks/use-chosen-request';
import { useCorrectionFilters } from '@/hooks/use-correction-filters';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { URGENT_AFTER_DAYS } from '@/lib/attendance/correction-queue';
import { correctionsQuery } from '@/lib/attendance/corrections';
import { cn } from '@/lib/utils';
import { index } from '@/routes/tenant/attendance/corrections';
import type { CorrectionView, CorrectionsProps } from '@/types';

const TABS: { status: CorrectionView; label: string; needsAction?: true }[] = [
    { status: 'pending', label: 'Pendientes', needsAction: true },
    {
        status: 'offline',
        label: 'Sin conexión por verificar',
        needsAction: true,
    },
    { status: 'approved', label: 'Aprobadas' },
    { status: 'rejected', label: 'Rechazadas' },
    { status: 'not_accepted', label: 'No aceptadas' },
];

/**
 * RH's queue of the people's requests to correct their record (criterio 5.4) and of the marks made without a connection
 * (board CorreccionesLista and Corrección): from 1240 px the list at the left and the one in view at its right; narrower,
 * the list is the page and a chosen row opens in its own, without the tabs.
 */
export default function Corrections(props: CorrectionsProps) {
    const tenantSlug = useTenantSlug();
    const { status, filters, counts, canResolve } = props;
    const chosen = useChosenRequest(props.detail !== null);
    const { text, type } = useCorrectionFilters(tenantSlug, {
        ...filters,
        status,
    });
    setLayoutProps({
        breadcrumbs: [
            { title: 'Registro de jornada' },
            { title: 'Correcciones' },
        ],
    });

    return (
        <>
            <Head title="Correcciones del registro" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <div
                    className={cn(
                        'flex flex-col gap-8',
                        chosen && 'max-wide:hidden',
                    )}
                >
                    <PageHeader
                        title="Correcciones"
                        description={`Lo que las personas piden cambiar en su registro y las marcas sin conexión por verificar. Lo que espera más de ${URGENT_AFTER_DAYS} días queda al principio.`}
                    />
                    {!canResolve && <ReadOnlyNotice />}
                    <div className="flex flex-wrap items-center justify-between gap-4">
                        <CountTabs
                            label="Estado de las solicitudes"
                            byAction
                            tabs={TABS.map((tab) => ({
                                label: tab.label,
                                count: counts[tab.status],
                                needsAction: tab.needsAction,
                                href: index(tenantSlug, {
                                    query: correctionsQuery({
                                        q: filters.q,
                                        status: tab.status,
                                    }),
                                }),
                                active: status === tab.status,
                            }))}
                        />
                        <SearchField
                            label="Buscar por nombre"
                            value={text}
                            onChange={type}
                            className="w-full sm:max-w-[320px]"
                        />
                    </div>
                </div>
                {props.status === 'offline' ||
                props.status === 'not_accepted' ? (
                    <OfflineQueue queue={props} />
                ) : (
                    <CorrectionRequests queue={props} />
                )}
            </div>
        </>
    );
}
