import { SearchX, UserPlus } from 'lucide-react';
import ClearFiltersAction from '@/components/humetria/clear-filters-action';
import EmptyState from '@/components/humetria/empty-state';
import type { OnboardingTab } from '@/types';

const EMPTY: Record<OnboardingTab, { title: string; text: string }> = {
    review: {
        title: 'Nada por revisar',
        text: 'Cuando alguien suba un documento desde su portal, llega aquí para que lo aceptes o lo rechaces.',
    },
    collecting: {
        title: 'Nadie está entregando documentos',
        text: 'Los expedientes que aún esperan documentos de la persona aparecen aquí.',
    },
    complete: {
        title: 'Aún no hay expedientes completos',
        text: 'Un expediente se completa cuando aceptas todos sus documentos obligatorios.',
    },
    cancelled: {
        title: 'Ningún expediente cancelado',
        text: 'Si una persona se va antes de completar su expediente, se cancela y aparece aquí.',
    },
    all: {
        title: 'Aún no hay ingresos',
        text: 'El expediente se abre solo cuando das de alta a una persona en un centro de trabajo o la contratas desde Reclutamiento.',
    },
};

/** «Ingresos» without files: nothing matched the search, or the tab has none yet. */
export default function OnboardingEmpty({
    tab,
    searching,
}: {
    tab: OnboardingTab;
    searching: boolean;
}) {
    if (searching) {
        return (
            <EmptyState
                icon={SearchX}
                title="Ningún ingreso coincide"
                action={<ClearFiltersAction />}
            >
                Prueba con otro nombre.
            </EmptyState>
        );
    }

    return (
        <EmptyState icon={UserPlus} title={EMPTY[tab].title}>
            {EMPTY[tab].text}
        </EmptyState>
    );
}
