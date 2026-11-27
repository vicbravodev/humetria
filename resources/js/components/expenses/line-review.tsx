import { Form } from '@inertiajs/react';
import { useState } from 'react';
import LineRejectForm from '@/components/expenses/line-reject-form';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { accept } from '@/routes/tenant/expenses/lines';
import type { PortalExpenseLine } from '@/types';

/** Accounting's answer to one receipt of what was spent: accept it, or reject it with a reason the person reads. */
export default function LineReview({
    requestId,
    line,
}: {
    requestId: string;
    line: PortalExpenseLine;
}) {
    const tenantSlug = useTenantSlug();
    const [rejecting, setRejecting] = useState(false);
    const target = {
        tenant: tenantSlug,
        expenseRequest: requestId,
        line: line.id,
    };

    return (
        <div className="flex flex-wrap gap-2 pt-2">
            <Form {...accept.form(target)} options={{ preserveScroll: true }}>
                <Button size="sm" className="max-sm:h-11">
                    Aceptar
                </Button>
            </Form>
            <Button
                type="button"
                size="sm"
                variant="outline"
                onClick={() => setRejecting(true)}
                className="max-sm:h-11"
            >
                Rechazar
            </Button>
            <LineRejectForm
                target={target}
                category={line.category}
                open={rejecting}
                onOpenChange={setRejecting}
            />
        </div>
    );
}
