import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { heldPending } from '@/lib/pending-count';
import type { HeldPending } from '@/lib/pending-count';

/** Shared by the sidebar, ⌘K, the bottom bar and the panel, so all of them keep the same count between visits. */
let last: HeldPending | null = null;

/** How many things wait for the person in Pendientes, for the menu; null while none is known or none applies. */
export function usePendingCount(): number | null {
    const { auth, pending, tenant } = usePage().props;
    const shown = heldPending(
        pending,
        tenant === null ? null : { user: auth.user.id, tenant: tenant.slug },
        last,
    );

    useEffect(() => {
        last = shown;
    }, [shown]);

    return shown?.count ?? null;
}
