import StepNumber from '@/components/humetria/step-number';

/**
 * The three moves of a signature, in order (spec §5): read the document, draw the signature, confirm with the key. The ones
 * already taken show a check, the one that comes now stands out; a screen reader reads which one it is.
 */
export default function SignSteps({
    steps,
    current,
}: {
    steps: readonly string[];
    /** The step that comes now, from 0. */
    current: number;
}) {
    return (
        <ol className="flex flex-wrap items-center gap-x-4 gap-y-2 text-base">
            {steps.map((step, index) => (
                <li
                    key={step}
                    aria-current={index === current ? 'step' : undefined}
                    className="flex items-center gap-2"
                >
                    <StepNumber
                        number={index + 1}
                        size="sm"
                        tone={
                            index < current
                                ? 'done'
                                : index === current
                                  ? 'current'
                                  : 'pending'
                        }
                    />
                    <span
                        className={
                            index === current
                                ? 'font-medium'
                                : 'text-muted-foreground'
                        }
                    >
                        {step}
                    </span>
                </li>
            ))}
        </ol>
    );
}
