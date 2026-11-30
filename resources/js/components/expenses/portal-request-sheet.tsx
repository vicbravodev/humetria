import PortalRequestForm from '@/components/expenses/portal-request-form';
import BottomSheet from '@/components/humetria/bottom-sheet';
import type { ExpenseOption, PortalPolicy } from '@/types';

/**
 * «Nueva solicitud» as a BottomSheet over the page: the form of an advance or a reimbursement, and nothing else; its
 * title and «Cerrar» stay on top while the form scrolls under them.
 */
export default function PortalRequestSheet({
    slug,
    today,
    categories,
    policy,
    projects,
    open,
    onOpenChange,
}: {
    slug: string;
    today: string;
    categories: ExpenseOption[];
    /** The person's policy: each line past it asks why (C-17). */
    policy: PortalPolicy;
    projects: ExpenseOption[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <BottomSheet
            open={open}
            onOpenChange={onOpenChange}
            title="Nueva solicitud"
            description="Pida dinero antes de gastar o el reembolso de lo que ya gastó."
        >
            <PortalRequestForm
                slug={slug}
                today={today}
                categories={categories}
                policy={policy}
                projects={projects}
            />
        </BottomSheet>
    );
}
