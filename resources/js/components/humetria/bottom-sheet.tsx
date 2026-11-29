import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import DiscardChangesDialog from '@/components/humetria/discard-changes-dialog';
import PhoneSheet from '@/components/humetria/phone-sheet';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useDiscardGuard } from '@/hooks/use-discard-guard';
import { useIsMobile } from '@/hooks/use-mobile';
import { formSnapshot } from '@/lib/form-snapshot';
import type { SheetProps } from '@/types/ui';

/**
 * What the portal asks over the page (a correction, a disagreement, days off, a written notice; componentes/Sheet.md):
 * on a phone a sheet from the bottom that the thumb pulls down to close (from its grip or its heading, so the form inside
 * still scrolls), past a quarter of its height or with a flick; let go short, it glides back up. On a tablet or a
 * computer, the same content in a dialog. Both are Radix dialogs: the focus stays inside and goes back to what opened it,
 * Esc closes, `aria-modal`. With reduced motion it does not drag: the close button, Esc and the overlay close it. With
 * something written in its form, a pull, Esc, the X or the overlay ask first (DiscardChangesDialog, in usted) and a pulled
 * sheet glides back under the question. Which of the two it is stays fixed while it is open: turning the phone never
 * starts the form over. `trigger` is a `SheetTrigger`; without one the caller opens it.
 */
export default function BottomSheet(
    props: SheetProps & { trigger?: ReactNode },
) {
    const mobile = useIsMobile();
    const [phone, setPhone] = useState(mobile);
    const body = useRef<HTMLDivElement>(null);
    const guard = useDiscardGuard(props.onOpenChange, () => {
        const form = body.current?.querySelector('form') ?? null;

        return form === null ? null : formSnapshot(new FormData(form));
    });

    if (!props.open && phone !== mobile) {
        setPhone(mobile);
    }

    const children = (
        <div ref={body} className="contents">
            {props.children}
        </div>
    );

    return (
        <>
            {phone ? (
                <PhoneSheet
                    open={props.open}
                    title={props.title}
                    description={props.description}
                    trigger={props.trigger}
                    onOpenChange={guard.requestOpenChange}
                    onOpened={guard.remember}
                >
                    {children}
                </PhoneSheet>
            ) : (
                <Dialog
                    open={props.open}
                    onOpenChange={guard.requestOpenChange}
                >
                    {props.trigger}
                    <DialogContent
                        onOpenAutoFocus={guard.remember}
                        className="max-h-[90svh] overflow-y-auto text-base [&_[data-slot=label]]:text-base"
                    >
                        <DialogHeader>
                            <DialogTitle className="text-2xl font-semibold">
                                {props.title}
                            </DialogTitle>
                            <DialogDescription className="text-base">
                                {props.description}
                            </DialogDescription>
                        </DialogHeader>
                        {children}
                    </DialogContent>
                </Dialog>
            )}
            <DiscardChangesDialog
                open={guard.asking}
                onOpenChange={guard.setAsking}
                onDiscard={guard.discard}
                description="Lo que escribió se pierde si cierra ahora."
            />
        </>
    );
}
