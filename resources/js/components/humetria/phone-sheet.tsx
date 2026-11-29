import {
    animate,
    m,
    useDragControls,
    useMotionValue,
    useReducedMotion,
} from 'motion/react';
import { XIcon } from 'lucide-react';
import { useLayoutEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { dismissesSheet } from '@/lib/bottom-sheet';
import { GLIDE } from '@/lib/motion';
import type { SheetProps } from '@/types/ui';

/**
 * The phone's side of BottomSheet: the sheet from the bottom, dragged down from its grip or heading to close. `onOpenChange`
 * says whether the close went through (false while BottomSheet asks first): a pull it holds glides back up.
 */
export default function PhoneSheet({
    open,
    onOpenChange,
    onOpened,
    title,
    description,
    trigger,
    children,
}: Omit<SheetProps, 'onOpenChange'> & {
    onOpenChange: (open: boolean) => boolean;
    /** A `SheetTrigger`, inside this sheet's root so the focus goes back to it on close. */
    trigger?: ReactNode;
    /** As it opens, before anything in it changes. */
    onOpened: () => void;
}) {
    const drags = useReducedMotion() !== true;
    const controls = useDragControls();
    const y = useMotionValue(0);
    const dragged = useRef<HTMLDivElement>(null);

    // Every opening starts in place: a sheet pulled away keeps its offset while it is closed.
    useLayoutEffect(() => {
        if (open) {
            y.jump(0);
        }
    }, [open, y]);

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            {trigger}
            {/* Two layers, one transform each: the outer, bare, slides in and out (CSS); the inner is the sheet the thumb
                drags, with its look and its own X (the outer's built-in X would stay behind). */}
            <SheetContent
                side="bottom"
                data-bottom-sheet=""
                onOpenAutoFocus={onOpened}
                aria-modal="true"
                className="max-h-[92dvh] gap-0 border-0 bg-transparent p-0 text-base shadow-none [&_[data-slot=label]]:text-base [&>button]:hidden"
            >
                <m.div
                    drag={drags ? 'y' : false}
                    dragListener={false}
                    dragControls={controls}
                    dragConstraints={{ top: 0 }}
                    dragElastic={{ top: 0, bottom: 1 }}
                    dragMomentum={false}
                    style={{ y }}
                    ref={dragged}
                    onDragEnd={(_, info) => {
                        // Measured on the sheet itself: the pointer may be let go anywhere on the screen.
                        const height =
                            dragged.current?.getBoundingClientRect().height ??
                            0;

                        const dismissed =
                            dismissesSheet(
                                {
                                    offset: info.offset.y,
                                    velocity: info.velocity.y,
                                },
                                height,
                            ) && onOpenChange(false);

                        if (!dismissed) {
                            void animate(y, 0, GLIDE);
                        }
                    }}
                    className="relative flex max-h-[92dvh] min-h-0 flex-col rounded-t-xl border-t bg-popover shadow-float"
                >
                    <SheetClose className="absolute top-1 right-1 inline-flex size-11 items-center justify-center rounded-lg text-muted-foreground transition-colors duration-fast ease-out hover:bg-accent hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">
                        <XIcon className="size-4" />
                        <span className="sr-only">Cerrar</span>
                    </SheetClose>
                    <div
                        data-sheet-grip=""
                        onPointerDown={(event) => {
                            if (drags) {
                                controls.start(event);
                            }
                        }}
                        className="shrink-0 touch-none px-4 pt-2 pb-4"
                    >
                        <span
                            aria-hidden
                            className="mx-auto mb-3 block h-1 w-10 rounded-full bg-border"
                        />
                        <SheetHeader className="gap-1 p-0 pr-12">
                            <SheetTitle className="text-2xl">
                                {title}
                            </SheetTitle>
                            <SheetDescription className="text-base">
                                {description}
                            </SheetDescription>
                        </SheetHeader>
                    </div>
                    <div className="min-h-0 overflow-y-auto px-4 pb-[max(1.75rem,env(safe-area-inset-bottom))]">
                        {children}
                    </div>
                </m.div>
            </SheetContent>
        </Sheet>
    );
}
