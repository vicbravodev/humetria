import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import PhoneSheet from '@/components/humetria/phone-sheet';
import { useIsMobile } from '@/hooks/use-mobile';
import type { SheetProps } from '@/types/ui';

/**
 * What the portal asks over the page (a correction, a disagreement, days off): on a phone a sheet from the bottom that the
 * thumb pulls down to close (from its grip or its heading, so the form inside still scrolls), past a quarter of its height or
 * with a flick; let go short, it glides back up. On a tablet or a computer, the same content in a dialog. Both are Radix
 * dialogs: the focus stays inside and goes back to what opened it, Esc closes, `aria-modal`. With reduced motion it does
 * not drag: the close button, Esc and the overlay close it.
 */
export default function BottomSheet(props: SheetProps) {
    return useIsMobile() ? (
        <PhoneSheet {...props} />
    ) : (
        <Dialog open={props.open} onOpenChange={props.onOpenChange}>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>{props.title}</DialogTitle>
                    <DialogDescription className="text-base">
                        {props.description}
                    </DialogDescription>
                </DialogHeader>
                {props.children}
            </DialogContent>
        </Dialog>
    );
}
