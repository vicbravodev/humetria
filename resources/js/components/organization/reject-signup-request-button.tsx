import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { closeOnAccept } from '@/lib/flash-toast';
import { reject } from '@/routes/tenant/employees/signup-requests';

/** «Rechazar» beside the review: it never sends the form, and the person is not told. */
export default function RejectSignupRequestButton({
    requestId,
    onOpenChange,
}: {
    requestId: string;
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();
    const [rejecting, setRejecting] = useState(false);

    return (
        <Button
            type="button"
            variant="outline"
            loading={rejecting}
            onClick={() =>
                router.post(
                    reject.url({
                        tenant: tenantSlug,
                        signupRequest: requestId,
                    }),
                    {},
                    {
                        preserveScroll: true,
                        onStart: () => setRejecting(true),
                        onFinish: () => setRejecting(false),
                        onSuccess: (page) =>
                            closeOnAccept(page.flash, onOpenChange),
                    },
                )
            }
        >
            Rechazar
        </Button>
    );
}
