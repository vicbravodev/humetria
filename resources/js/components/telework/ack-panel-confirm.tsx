import { useForm } from '@inertiajs/react';
import { PenLine } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { acknowledge } from '@/routes/tenant/telework/documents';

/**
 * A Comisión member signs in the panel that they read the document, with a stroke and the account's key (spec «Firma por
 * documento» §7): this opens the document to read and sign.
 */
export default function AckPanelConfirm({
    documentId,
}: {
    documentId: string;
}) {
    const tenantSlug = useTenantSlug();
    const form = useForm({});

    return (
        <Button
            disabled={form.processing}
            onClick={() =>
                form.post(
                    acknowledge.url({
                        tenant: tenantSlug,
                        document: documentId,
                    }),
                )
            }
        >
            {form.processing ? <Spinner /> : <PenLine aria-hidden />}
            Leer y firmar
        </Button>
    );
}
