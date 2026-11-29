import {
    animate,
    m,
    useDragControls,
    useMotionValue,
    useReducedMotion,
} from 'motion/react';
import { useRef } from 'react';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { dismissesSheet } from '@/lib/bottom-sheet';
import { GLIDE } from '@/lib/motion';
import type { SheetProps } from '@/types/ui';

/** The phone's side of BottomSheet: the sheet from the bottom, dragged down from its grip or heading to close. */
export default function PhoneSheet({
    open,
    onOpenChange,
    title,
    description,
    children,
}: SheetProps) {
    const drags = useReducedMotion() !== true;
    const controls = useDragControls();
    const y = useMotionValue(0);
    const dragged = useRef<HTMLDivElement>(null);

    return (
        <Sheet
            open={open}
            onOpenChange={(next) => {
                y.jump(0);
                onOpenChange(next);
            }}
        >
            {/* The sheet slides in and out (CSS); inside it, what the thumb drags. Two layers: one transform each. */}
            <SheetContent
                side="bottom"
                data-bottom-sheet=""
                aria-modal="true"
                className="max-h-[92dvh] gap-0 rounded-t-2xl bg-popover p-0"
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

                        if (
                            dismissesSheet(
                                {
                                    offset: info.offset.y,
                                    velocity: info.velocity.y,
                                },
                                height,
                            )
                        ) {
                            onOpenChange(false);
                        } else {
                            void animate(y, 0, GLIDE);
                        }
                    }}
                    className="flex max-h-[92dvh] min-h-0 flex-col"
                >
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
                            <SheetTitle className="text-xl leading-[30px]">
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
