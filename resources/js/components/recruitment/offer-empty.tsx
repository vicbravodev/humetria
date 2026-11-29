import { Handshake, SearchX } from 'lucide-react';
import ClearFiltersAction from '@/components/humetria/clear-filters-action';
import EmptyState from '@/components/humetria/empty-state';
import type { OfferTab } from '@/types';

const EMPTY: Record<OfferTab, { title: string; text: string }> = {
    pending: {
        title: 'Nada por aprobar',
        text: 'Una oferta que sale del rango de su vacante llega aquí para que alguien con «Aprobar ofertas» la apruebe.',
    },
    sent: {
        title: 'Sin ofertas enviadas',
        text: 'Las ofertas que envíes esperan aquí la respuesta de la persona.',
    },
    accepted: {
        title: 'Sin ofertas aceptadas',
        text: 'Cuando alguien acepte desde su enlace, o registres su aceptación a mano, aparece aquí.',
    },
    declined: {
        title: 'Sin ofertas declinadas',
        text: 'Las ofertas que la persona decline se quedan aquí.',
    },
    all: {
        title: 'Aún no hay ofertas',
        text: 'Haz una oferta desde la ficha de un candidato: botón «Hacer oferta».',
    },
};

/** The list without offers: nothing matched the search, or the tab has none yet. */
export default function OfferEmpty({
    tab,
    searching,
}: {
    tab: OfferTab;
    searching: boolean;
}) {
    if (searching) {
        return (
            <EmptyState
                icon={SearchX}
                title="Ninguna oferta coincide"
                action={<ClearFiltersAction />}
            >
                Prueba con otro nombre o con otra vacante.
            </EmptyState>
        );
    }

    return (
        <EmptyState icon={Handshake} title={EMPTY[tab].title}>
            {EMPTY[tab].text}
        </EmptyState>
    );
}
