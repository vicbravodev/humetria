import { useForm } from '@inertiajs/react';
import { Check, X } from 'lucide-react';
import { useState } from 'react';
import CorrectionRejectDialog from '@/components/attendance/correction-reject-dialog';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { rejectAloneLabel } from '@/lib/attendance/correction-clash';
import {
    decisionLabels,
    decisionsOf,
    type Approvals,
    type Verdict,
} from '@/lib/attendance/correction-day';
import { resolve } from '@/routes/tenant/attendance/corrections';
import type { CorrectionDetail } from '@/types';

/**
 * The decision at the foot of the day. Sending what is all approved is one click, held back while it would not stay in
 * order; whatever rejects a mark opens the dialog with the note the person reads. Resolved once, for good.
 */
export default function CorrectionDecision({
    detail,
    approvals,
    verdict,
}: {
    detail: CorrectionDetail;
    approvals: Approvals;
    verdict: Verdict;
}) {
    const tenantSlug = useTenantSlug();
    const chosen = decisionsOf(detail, approvals);
    const form = useForm({ decisions: chosen });
    const [rejecting, setRejecting] = useState<typeof chosen | null>(null);
    const total = detail.items.length;
    const labels = decisionLabels(total, verdict.approved);
    // The one mark that does not fit: rejecting it alone is the way on, and the rest keep waiting.
    const alone = verdict.problem?.culprit ?? null;
    const send = () => {
        if (verdict.approved < total) {
            setRejecting(chosen);

            return;
        }

        form.transform(() => ({ decisions: chosen }));
        form.post(resolve.url({ tenant: tenantSlug }), {
            preserveScroll: true,
        });
    };

    return (
        <div className="flex flex-wrap items-center justify-between gap-3 border-t pt-5">
            <p className="min-w-56 flex-1 text-sm text-pretty text-muted-foreground">
                Se resuelve una sola vez. Cada marca queda en el registro con tu
                nombre; la original no se borra.
            </p>
            <div className="flex max-w-full flex-wrap gap-2.5">
                {labels.reject !== null && (
                    <Button
                        id="reject-correction"
                        type="button"
                        variant="outline"
                        disabled={form.processing}
                        onClick={() => setRejecting(decisionsOf(detail, {}))}
                    >
                        <X aria-hidden />
                        {labels.reject}
                    </Button>
                )}
                {alone === null ? (
                    <Button
                        id="approve-correction"
                        type="button"
                        loading={form.processing}
                        disabled={verdict.problem !== null}
                        onClick={send}
                    >
                        <Check aria-hidden />
                        {labels.confirm}
                    </Button>
                ) : (
                    <Button
                        id="reject-alone"
                        type="button"
                        className="h-auto min-h-11 max-w-full whitespace-normal md:min-h-9"
                        onClick={() =>
                            setRejecting([{ id: alone.id, approve: false }])
                        }
                    >
                        {rejectAloneLabel(alone.type)}
                    </Button>
                )}
            </div>
            <CorrectionRejectDialog
                detail={detail}
                decisions={rejecting ?? []}
                open={rejecting !== null}
                onOpenChange={(open) => !open && setRejecting(null)}
            />
        </div>
    );
}
