import BottomSheet from '@/components/humetria/bottom-sheet';
import { Button } from '@/components/ui/button';
import type { Step } from '@/lib/attendance/next-step';
import { confirmText } from '@/lib/attendance/punch-confirm';
import type { PunchToday } from '@/lib/attendance/punch';

/**
 * «¿Terminar su jornada?» before a step taken early (spec 4): how much of the day is done, the step itself and «No, volver».
 * Confirming marks with the one verification of any mark; going back marks nothing.
 */
export default function PunchConfirmSheet({
    step,
    today,
    onConfirm,
    onClose,
}: {
    /** The step to confirm; null while nothing is asked. */
    step: Step | null;
    today: PunchToday | null;
    onConfirm: (step: Step) => void;
    onClose: () => void;
}) {
    const text = confirmText(step?.type ?? 'end', today);

    return (
        <BottomSheet
            open={step !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
            title={text.title}
            description={text.text}
        >
            <div className="flex flex-col gap-2.5">
                {step !== null && (
                    <Button
                        className="h-12 w-full text-base"
                        onClick={() => onConfirm(step)}
                    >
                        {step.label}
                    </Button>
                )}
                <Button
                    variant="outline"
                    className="h-12 w-full text-base"
                    onClick={onClose}
                >
                    No, volver
                </Button>
            </div>
        </BottomSheet>
    );
}
