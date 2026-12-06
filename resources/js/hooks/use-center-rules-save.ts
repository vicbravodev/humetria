import { router } from '@inertiajs/react';
import { useState } from 'react';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { rules as saveRules } from '@/routes/tenant/attendance/centers';

/** What RH is loosening (its title, the value chosen and what changes) and the rules as they will be sent. */
export type LooseningChange = {
    title: string;
    value: string;
    effect: string;
    sent: Record<string, string>;
};

/**
 * Saving a center's rules (criterio 4.2): tightening one goes at once; loosening one waits in `loosening` for the reason's
 * dialog. What the server refuses comes back in `errors`, by field.
 */
export function useCenterRulesSave(centerId: string) {
    const tenantSlug = useTenantSlug();
    const [errors, setErrors] = useState<Partial<Record<string, string>>>({});
    const [loosening, setLoosening] = useState<LooseningChange | null>(null);
    const save = (
        sent: Record<string, string>,
        loosened: Omit<LooseningChange, 'sent'> | null,
    ) => {
        if (loosened !== null) {
            setLoosening({ ...loosened, sent });

            return;
        }

        router.put(
            saveRules.url({ tenant: tenantSlug, workCenter: centerId }),
            sent,
            {
                preserveScroll: true,
                onError: (refused) => setErrors(refused),
                onSuccess: () => setErrors({}),
            },
        );
    };

    return { errors, loosening, close: () => setLoosening(null), save };
}
