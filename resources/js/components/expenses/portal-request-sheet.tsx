import PortalRequestForm from '@/components/expenses/portal-request-form';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type { ExpenseOption } from '@/types';

/** «Nueva solicitud» as a sheet from the bottom, over the page: the form of an advance, and nothing else, while they ask. */
export default function PortalRequestSheet({
    slug,
    today,
    categories,
    projects,
    open,
    onOpenChange,
}: {
    slug: string;
    today: string;
    categories: ExpenseOption[];
    projects: ExpenseOption[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent
                side="bottom"
                className="max-h-[92dvh] gap-2 overflow-y-auto rounded-t-2xl bg-popover"
            >
                <SheetHeader className="pr-14">
                    <SheetTitle className="text-xl leading-7">
                        Pedir un anticipo
                    </SheetTitle>
                    <SheetDescription className="text-base">
                        El dinero antes de su gasto. Después lo comprueba con
                        sus facturas.
                    </SheetDescription>
                </SheetHeader>
                <PortalRequestForm
                    slug={slug}
                    today={today}
                    categories={categories}
                    projects={projects}
                />
            </SheetContent>
        </Sheet>
    );
}
