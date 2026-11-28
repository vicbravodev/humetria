import type {
    BadgeVariant,
    OfferStatus,
    OfferTab,
    OfferTermsValues,
} from '@/types';

export const OFFER_TABS: {
    tab: OfferTab;
    label: string;
    needsAction?: boolean;
}[] = [
    { tab: 'pending', label: 'Por aprobar', needsAction: true },
    { tab: 'sent', label: 'Enviadas' },
    { tab: 'accepted', label: 'Aceptadas' },
    { tab: 'declined', label: 'Declinadas' },
    { tab: 'all', label: 'Todas' },
];

export const OFFER_STATUS: Record<
    OfferStatus,
    { label: string; variant: BadgeVariant }
> = {
    draft: { label: 'Borrador', variant: 'outline' },
    pending_approval: { label: 'Por aprobar', variant: 'warning' },
    approved: { label: 'Aprobada', variant: 'outline' },
    sent: { label: 'Enviada', variant: 'default' },
    accepted: { label: 'Aceptada', variant: 'success' },
    declined: { label: 'Declinada', variant: 'secondary' },
    withdrawn: { label: 'Retirada', variant: 'secondary' },
    superseded: { label: 'Reemplazada', variant: 'secondary' },
};

/** The states of the one offer an application has in play: it may get a new version or be withdrawn. */
export const IN_PLAY: OfferStatus[] = [
    'draft',
    'pending_approval',
    'approved',
    'sent',
];

/** The query of the list, without what is empty. */
export function offerQuery(filters: {
    q: string;
    tab: OfferTab;
}): Partial<Record<'q' | 'tab', string>> {
    return {
        ...(filters.tab === 'all' ? {} : { tab: filters.tab }),
        ...(filters.q === '' ? {} : { q: filters.q }),
    };
}

/** What «Hacer oferta» starts from when the vacancy gives nothing: a month's pay, no probation, today as the first days. */
export function emptyTerms(today: string): OfferTermsValues {
    return {
        salary: 0,
        salaryUnit: 'MONTH',
        startOn: today,
        contractType: 'indefinite',
        probationDays: 0,
        managementOrSpecialist: false,
        conditions: '',
        expiresOn: today,
    };
}
