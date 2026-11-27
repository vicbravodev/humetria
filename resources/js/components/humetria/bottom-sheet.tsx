import type { ReactNode } from 'react';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';

/**
 * What a portal task asks for, rising as a sheet from the bottom (componentes/Sheet.md): the title and what it is for at
 * the top, the fields under it in the portal's 16 px, the page behind. `trigger` is a `SheetTrigger`; without one the
 * caller opens it.
 */
export default function BottomSheet({
    title,
    description,
    open,
    onOpenChange,
    trigger,
    children,
}: {
    title: string;
    description: ReactNode;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    trigger?: ReactNode;
    children: ReactNode;
}) {
    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            {trigger}
            <SheetContent
                side="bottom"
                className="max-h-[92dvh] gap-4 overflow-y-auto rounded-t-2xl bg-popover px-4 pt-5 pb-7 text-base [&_[data-slot=label]]:text-base"
            >
                <SheetHeader className="gap-1 p-0 pr-12">
                    <SheetTitle className="text-2xl">{title}</SheetTitle>
                    <SheetDescription className="text-base">
                        {description}
                    </SheetDescription>
                </SheetHeader>
                {children}
            </SheetContent>
        </Sheet>
    );
}
