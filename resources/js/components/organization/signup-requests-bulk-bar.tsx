import { router } from '@inertiajs/react';
import { useState } from 'react';
import BulkBar from '@/components/humetria/bulk-bar';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { bulkLimit } from '@/lib/organization/signup-requests';
import {
    approveMany,
    rejectMany,
} from '@/routes/tenant/employees/signup-requests';
import type { PlanLimit } from '@/types';

/**
 * What to do with the requests ticked on «Por revisar»: approve them at once, each with the area of its link and the job
 * it gave, and queue their invitations; or reject them, without telling anyone. Approving waits while the plan has fewer
 * seats left than chosen. It sticks to the bottom of the table only while something is ticked.
 */
export default function SignupRequestsBulkBar({
    chosen,
    planLimit,
    onDone,
}: {
    chosen: string[];
    planLimit: PlanLimit | null;
    onDone: () => void;
}) {
    const tenantSlug = useTenantSlug();
    const [busy, setBusy] = useState<'approve' | 'reject' | null>(null);
    const blocked = bulkLimit(chosen.length, planLimit);
    const post = (action: 'approve' | 'reject') =>
        router.post(
            (action === 'approve' ? approveMany : rejectMany).url(tenantSlug),
            { request_ids: chosen },
            {
                preserveScroll: true,
                onStart: () => setBusy(action),
                onFinish: () => setBusy(null),
                onSuccess: onDone,
            },
        );

    return (
        <BulkBar count={chosen.length} onClear={onDone}>
            <Button
                loading={busy === 'approve'}
                disabled={busy === 'reject' || blocked !== null}
                aria-describedby={
                    blocked === null ? undefined : 'signup-bulk-limit'
                }
                onClick={() => post('approve')}
            >
                Aprobar e invitar
            </Button>
            <Button
                variant="outline"
                loading={busy === 'reject'}
                disabled={busy === 'approve'}
                onClick={() => post('reject')}
            >
                Rechazar
            </Button>
            {blocked !== null && (
                <p
                    id="signup-bulk-limit"
                    className="basis-full text-meta text-muted-foreground"
                >
                    {blocked}
                </p>
            )}
        </BulkBar>
    );
}
