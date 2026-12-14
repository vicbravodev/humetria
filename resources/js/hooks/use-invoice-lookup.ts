import { useHttp } from '@inertiajs/react';
import { useState } from 'react';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { ExpenseInvoiceLookup } from '@/lib/expenses/invoice-lookup';
import { normalizeFolio } from '@/lib/expenses/invoice-lookup';
import { lookup } from '@/routes/tenant/expenses/invoices';

const FAILED = 'No se pudo buscar. Inténtalo de nuevo en un momento.';

/**
 * Looks an invoice of the company up by its folio fiscal with a request of its own (not a page visit): the list behind
 * keeps its place, and the folio goes in the body, never in the address. A folio that is not one comes back as the error
 * of its field; any other failure says to try again.
 */
export function useInvoiceLookup() {
    const tenantSlug = useTenantSlug();
    const http = useHttp<{ folio: string }, ExpenseInvoiceLookup>({
        folio: '',
    });
    const [result, setResult] = useState<ExpenseInvoiceLookup | null>(null);

    return {
        folio: http.data.folio,
        setFolio: (folio: string) => http.setData('folio', folio),
        error: http.errors.folio,
        processing: http.processing,
        result,
        find: () => {
            setResult(null);
            http.transform(({ folio }) => ({ folio: normalizeFolio(folio) }));
            http.post(lookup.url(tenantSlug), {
                onSuccess: (found) => setResult(found),
            }).catch(() => http.setError('folio', FAILED));
        },
        /** Back to an empty folio and no answer, when the dialog closes. */
        reset: () => {
            setResult(null);
            http.resetAndClearErrors();
        },
    };
}
