import { ClipboardList, SearchX } from 'lucide-react';
import ClearFiltersAction from '@/components/humetria/clear-filters-action';
import EmptyState from '@/components/humetria/empty-state';
import type { RequisitionTab } from '@/types';

const EMPTY: Record<RequisitionTab, { title: string; text: string }> = {
    pending: {
        title: 'Nada por aprobar',
        text: 'Cuando un jefe pida una plaza desde su portal, llegará aquí para que la apruebes o la rechaces.',
    },
    approved: {
        title: 'Sin requisiciones aprobadas',
        text: 'Al aprobar una requisición se crea su vacante como borrador.',
    },
    rejected: {
        title: 'Sin requisiciones rechazadas',
        text: 'Las que rechaces se quedan aquí con su motivo.',
    },
    all: {
        title: 'Aún no hay requisiciones',
        text: 'Los jefes que contratan piden plazas desde su portal; mientras tanto puedes crear vacantes sin requisición.',
    },
};

/** The queue without requisitions: nothing matched the search, or the tab has none yet. */
export default function RequisitionsEmpty({
    tab,
    searching,
}: {
    tab: RequisitionTab;
    searching: boolean;
}) {
    if (searching) {
        return (
            <EmptyState
                icon={SearchX}
                title="Ninguna requisición coincide"
                action={<ClearFiltersAction />}
            >
                Prueba con otro puesto o con otro nombre.
            </EmptyState>
        );
    }

    return (
        <EmptyState icon={ClipboardList} title={EMPTY[tab].title}>
            {EMPTY[tab].text}
        </EmptyState>
    );
}
