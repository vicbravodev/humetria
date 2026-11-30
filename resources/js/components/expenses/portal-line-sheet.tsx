import type { ReactNode } from 'react';
import type { ReceiptKind } from '@/components/expenses/line-receipts';
import PortalRequestLine from '@/components/expenses/portal-request-line';
import BottomSheet from '@/components/humetria/bottom-sheet';
import { pesosWithCode } from '@/lib/expenses/pesos';
import type { PortalExpenseLine } from '@/types';

/** One expense opened from its row, in a BottomSheet: all that is known of it, its receipts, and what can be done with it. */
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
        <BottomSheet
            open={line !== null}
            onOpenChange={(open) => !open && onClose()}
            title={line?.category ?? ''}
            description={line === null ? '' : pesosWithCode(line.amount)}
        >
            {line !== null && (
                <ul>
                    <PortalRequestLine
                        line={line}
                        href={href && ((kind) => href(line, kind))}
                    >
                        {children?.(line)}
                    </PortalRequestLine>
                </ul>
            )}
        </BottomSheet>
    );
}
