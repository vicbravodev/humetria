import BottomSheet from '@/components/humetria/bottom-sheet';
import { Button } from '@/components/ui/button';
import type { Step } from '@/lib/attendance/next-step';
import { confirmText, durationRuns } from '@/lib/attendance/punch-confirm';
import type { PunchToday } from '@/lib/attendance/punch';

/**
 * «¿Terminar su jornada?» before a step taken early (spec 4, boards 2 and 3): how much of the day is done, «Sí, marcar salida»
 * (or the end from the meal, or another break) and «No, volver».
 * Confirming marks with the one verification of any mark; going back marks nothing.
 */
export default function PunchConfirmSheet({
    step,
    today,
    onBreak,
    onConfirm,
    onClose,
}: {
    /** The step to confirm; null while nothing is asked. */
    step: Step | null;
    today: PunchToday | null;
    /** The day is at its meal: ending it is the slip the sheet asks about (board 3). */
    onBreak: boolean;
    onConfirm: (step: Step) => void;
    onClose: () => void;
}) {
    const text = confirmText(step?.type ?? 'end', today, onBreak);

    return (
        <BottomSheet
            open={step !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
            title={text.title}
            description={durationRuns(text.text).map((run, index) =>
                run.whole ? (
                    <span key={index} className="whitespace-nowrap">
                        {run.text}
                    </span>
                ) : (
                    run.text
                ),
            )}
        >
            <div className="flex flex-col gap-2.5">
                {step !== null && (
                    <Button
                        className="h-12 w-full text-base"
                        onClick={() => onConfirm(step)}
                    >
                        {text.yes}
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
