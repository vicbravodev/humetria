import type { ReactNode } from 'react';
import type { ReceiptKind } from '@/components/expenses/line-receipts';
import PortalRequestLine from '@/components/expenses/portal-request-line';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { pesosWithCode } from '@/lib/expenses/pesos';
import type { PortalExpenseLine } from '@/types';

/** One expense opened from its row, in a sheet from the bottom: all that is known of it, its receipts, and what can be done with it. */
export default function PortalLineSheet({
    line,
    onClose,
    href,
    children,
}: {
    line: PortalExpenseLine | null;
    onClose: () => void;
    href?: ((line: PortalExpenseLine, kind: ReceiptKind) => string) | undefined;
    children?: ((line: PortalExpenseLine) => ReactNode) | undefined;
}) {
    return (
        <Sheet open={line !== null} onOpenChange={(open) => !open && onClose()}>
            <SheetContent
                side="bottom"
                className="max-h-[92dvh] gap-2 overflow-y-auto rounded-t-2xl bg-popover pb-[max(1rem,env(safe-area-inset-bottom))]"
            >
                {line !== null && (
                    <>
                        <SheetHeader className="mx-auto w-full max-w-md pr-14">
                            <SheetTitle className="text-xl leading-7">
                                {line.category}
                            </SheetTitle>
                            <SheetDescription className="text-base tabular-nums">
                                {pesosWithCode(line.amount)}
                            </SheetDescription>
                        </SheetHeader>
                        <ul className="mx-auto w-full max-w-md">
                            <PortalRequestLine
                                line={line}
                                href={href && ((kind) => href(line, kind))}
                            >
                                {children?.(line)}
                            </PortalRequestLine>
                        </ul>
                    </>
                )}
            </SheetContent>
        </Sheet>
    );
}
