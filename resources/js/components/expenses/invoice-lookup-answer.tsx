import { Link } from '@inertiajs/react';
import Notice from '@/components/humetria/notice';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { ExpenseInvoiceLookup } from '@/lib/expenses/invoice-lookup';
import { invoiceLookupText } from '@/lib/expenses/invoice-lookup';
import { show } from '@/routes/tenant/expenses/requests';

/**
 * What a lookup by folio answered, announced as it appears: whose request (with the way to it and which receipt), whose
 * «Por enviar» and since when, or that nobody has it. The name comes from the server: masked in a recording.
 */
export default function InvoiceLookupAnswer({
    result,
}: {
    result: ExpenseInvoiceLookup;
}) {
    const tenant = useTenantSlug();
    const text = invoiceLookupText(result);

    return (
        <Notice
            tone="info"
            role="status"
            action={
                result.found === 'request' && (
                    <Button variant="outline" asChild>
                        <Link
                            href={show.url({
                                tenant,
                                expenseRequest: result.requestId,
                            })}
                        >
                            Ver la solicitud
                        </Link>
                    </Button>
                )
            }
        >
            <p>
                {text.before}
                {text.name !== null && (
                    <strong className="ph-mask">{text.name}</strong>
                )}
                {text.after}
            </p>
            {text.detail !== null && <p>{text.detail}</p>}
        </Notice>
    );
}
