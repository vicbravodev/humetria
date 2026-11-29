import PortalRequestForm from '@/components/expenses/portal-request-form';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type { ExpenseOption, PortalPolicy } from '@/types';

/**
 * «Nueva solicitud» as a sheet from the bottom, over the page: the form of an advance or a reimbursement, and nothing
 * else. As in an app, its title and «Cerrar» stay on top while the form scrolls under them.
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
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent
                side="bottom"
                className="max-h-[92dvh] gap-2 rounded-t-2xl bg-popover pb-0"
            >
                <SheetHeader className="mx-auto w-full max-w-md pr-14">
                    <SheetTitle className="text-xl leading-7">
                        Nueva solicitud
                    </SheetTitle>
                    <SheetDescription className="text-base">
                        Pida dinero antes de gastar o el reembolso de lo que ya
                        gastó.
                    </SheetDescription>
                </SheetHeader>
                <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain">
                    <PortalRequestForm
                        slug={slug}
                        today={today}
                        categories={categories}
                        policy={policy}
                        projects={projects}
                    />
                </div>
            </SheetContent>
        </Sheet>
    );
}
