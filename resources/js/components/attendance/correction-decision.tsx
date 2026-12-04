import { useForm } from '@inertiajs/react';
import { Check, X } from 'lucide-react';
import { useState } from 'react';
import CorrectionRejectDialog from '@/components/attendance/correction-reject-dialog';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { isBlocked } from '@/lib/attendance/correction-effects';
import { approve } from '@/routes/tenant/attendance/corrections';
import type { CorrectionDetail } from '@/types';

/**
 * The decision at the foot of the request: nothing is asked before deciding. Approving is one click, held back while the
 * server would refuse it; rejecting opens its dialog with the note the person reads. Resolved once, for good; the server
 * then shows the next one waiting, or this one resolved when it was opened by its address.
 */
export default function CorrectionDecision({
    detail,
}: {
    detail: CorrectionDetail;
}) {
    const tenantSlug = useTenantSlug();
    const form = useForm({});
    const [rejecting, setRejecting] = useState(false);

    return (
        <div className="flex flex-wrap items-center justify-between gap-3 border-t pt-5">
            <p className="text-sm text-muted-foreground">
                Se resuelve una sola vez. No se puede deshacer.
            </p>
            <div className="flex gap-2.5">
                <Button
                    id="reject-correction"
                    type="button"
                    variant="outline"
                    disabled={form.processing}
                    onClick={() => setRejecting(true)}
                >
                    <X aria-hidden />
                    Rechazar
                </Button>
                <Button
                    id="approve-correction"
                    type="button"
                    loading={form.processing}
                    disabled={isBlocked(detail)}
                    onClick={() =>
                        form.post(
                            approve.url({
                                tenant: tenantSlug,
                                correction: detail.id,
                            }),
                            { preserveScroll: true },
                        )
                    }
                >
                    <Check aria-hidden />
                    Aprobar solicitud
                </Button>
            </div>
            <CorrectionRejectDialog
                detail={detail}
                open={rejecting}
                onOpenChange={setRejecting}
            />
        </div>
    );
}
