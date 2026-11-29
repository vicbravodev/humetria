import { Button } from '@/components/ui/button';
import { stepCopy } from '@/lib/first-steps/steps';
import type { FirstStep } from '@/types/first-steps';
import StepNumber from '@/components/humetria/step-number';

/** One step of the list: a check when it is done, its number when it is not, and the button that guides the owner through it. */
export default function FirstStepItem({
    step,
    index,
    onGuide,
}: {
    step: FirstStep;
    index: number;
    onGuide: (step: FirstStep) => void;
}) {
    const { title, text } = stepCopy(step);

    return (
        <li className="flex items-start gap-3 py-3">
            <StepNumber
                number={index + 1}
                tone={step.done ? 'done' : 'pending'}
                size="sm"
            />
            <div className="min-w-0 flex-1">
                <p className="text-sm font-medium">
                    {step.done && <span className="sr-only">Hecho: </span>}
                    {title}
                </p>
                <p className="text-sm text-muted-foreground">{text}</p>
                {!step.done && (
                    <Button
                        size="sm"
                        variant="outline"
                        className="mt-2"
                        onClick={() => onGuide(step)}
                    >
                        Guíame
                    </Button>
                )}
            </div>
        </li>
    );
}
