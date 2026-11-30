import { useState } from 'react';
import RequestRejectForm from '@/components/expenses/request-reject-form';
import RequestReleaseForm from '@/components/expenses/request-release-form';
import { Button } from '@/components/ui/button';
import type { ExpenseRequestDetail } from '@/types';

/** Accounting's two answers to an advance its managers approved: release its money (all of it, or the amount it types), or reject it with a reason. */
export default function RequestActions({
    request,
}: {
    request: ExpenseRequestDetail;
}) {
    const [releasing, setReleasing] = useState(false);
    const [rejecting, setRejecting] = useState(false);

    return (
        <>
            <Button
                type="button"
                variant="outline"
                onClick={() => setRejecting(true)}
                className="max-sm:h-11 max-sm:w-full"
            >
                Rechazar
            </Button>
            <Button
                type="button"
                onClick={() => setReleasing(true)}
                className="max-sm:h-11 max-sm:w-full"
            >
                Liberar anticipo
            </Button>
            <RequestReleaseForm
                request={request}
                open={releasing}
                onOpenChange={setReleasing}
            />
            <RequestRejectForm
                requestId={request.id}
                name={request.name}
                open={rejecting}
                onOpenChange={setRejecting}
            />
        </>
    );
}
