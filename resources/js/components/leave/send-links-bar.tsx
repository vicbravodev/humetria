import { router } from '@inertiajs/react';
import { useState } from 'react';
import BulkBar from '@/components/humetria/bulk-bar';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { links } from '@/routes/tenant/vacations/balances';

/**
 * Who is ticked and the one thing to do with them: invite each to their portal, where they read and confirm their annual
 * statement in their vacations. It sticks to the bottom of the table only while someone is ticked.
 */
export default function SendLinksBar({
    chosen,
    onDone,
}: {
    chosen: string[];
    onDone: () => void;
}) {
    const tenantSlug = useTenantSlug();
    const [sending, setSending] = useState(false);

    return (
        <BulkBar count={chosen.length} onClear={onDone}>
            <Button
                loading={sending}
                onClick={() =>
                    router.post(
                        links.url(tenantSlug),
                        { employees: chosen },
                        {
                            preserveScroll: true,
                            onStart: () => setSending(true),
                            onFinish: () => setSending(false),
                            onSuccess: onDone,
                        },
                    )
                }
            >
                Enviar enlace a su portal
            </Button>
        </BulkBar>
    );
}
