import type { ExpensePaidWith, PortalPolicy } from '@/types';

/**
 * How the person says what they spent was paid (C-27), in usted: their money or the advance unless they say otherwise. Short
 * names, so three fit side by side on a phone; `help` says under them what the chosen one means and what to upload.
 */
export const PAID_WITH_CHOICES: {
    value: ExpensePaidWith;
    label: string;
    help: string;
}[] = [
    {
        value: 'own',
        label: 'Su dinero',
        help: 'Su dinero o el anticipo: suba su factura o la foto del ticket.',
    },
    {
        value: 'company_card',
        label: 'Tarjeta',
        help: 'Tarjeta de la empresa: suba la factura a nombre de la empresa.',
    },
    {
        value: 'company_wallet',
        label: 'Monedero',
        help: 'Monedero de la empresa: basta con la foto del ticket.',
    },
];

/** How accounting reads it (as the CSV says it): the wallet, to reconcile with the statement the company gets. */
export function paidWithText(paidWith: ExpensePaidWith): string {
    switch (paidWith) {
        case 'own':
            return 'Su dinero o el anticipo';
        case 'company_card':
            return 'Tarjeta de la empresa';
        case 'company_wallet':
            return 'Monedero de la empresa: concíliese con el estado de cuenta';
    }
}

/** The policy an expense is held to as it was paid: the wallet never to the caps without invoice (C-17), its category's always. */
export function paidWithPolicy(
    policy: PortalPolicy,
    paidWith: ExpensePaidWith,
): PortalPolicy {
    return paidWith === 'company_wallet'
        ? { ...policy, noInvoice: null }
        : policy;
}

/** What the company paid, as the person reads it on their expense; nothing of their own money or the advance. */
export function companyPaid(paidWith: ExpensePaidWith): string | null {
    switch (paidWith) {
        case 'own':
            return null;
        case 'company_card':
            return 'Tarjeta de la empresa';
        case 'company_wallet':
            return 'Monedero de la empresa';
    }
}
