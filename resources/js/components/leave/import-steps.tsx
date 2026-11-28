import { Fragment } from 'react';
import StepNumber from '@/components/humetria/step-number';
import { cn } from '@/lib/utils';

const STEPS = ['Sube el archivo', 'Revisa', 'Confirma'];

const TONE = {
    done: 'done',
    current: 'current',
    next: 'pending',
} as const;

const LABEL = {
    done: 'font-medium max-sm:sr-only',
    current: 'font-semibold',
    next: 'text-muted-foreground max-sm:sr-only',
};

function stateOf(number: number, step: number): 'done' | 'current' | 'next' {
    if (number === step) {
        return 'current';
    }

    return number < step ? 'done' : 'next';
}

/** Where the upload of opening balances stands: the steps done carry a check, the current one is in bold. */
export default function ImportSteps({ step }: { step: 1 | 2 | 3 }) {
    return (
        <ol
            aria-label="Pasos"
            className="flex max-w-[640px] items-center gap-3"
        >
            {STEPS.map((label, index) => {
                const state = stateOf(index + 1, step);

                return (
                    <Fragment key={label}>
                        {index > 0 && (
                            <li
                                aria-hidden
                                className={cn(
                                    'h-0.5 min-w-4 flex-1 rounded-full',
                                    state === 'next'
                                        ? 'bg-border'
                                        : 'bg-primary',
                                )}
                            />
                        )}
                        <li
                            aria-current={
                                state === 'current' ? 'step' : undefined
                            }
                            className="flex shrink-0 items-center gap-2.5"
                        >
                            <StepNumber number={index + 1} tone={TONE[state]} />
                            <span
                                className={cn(
                                    'text-sm leading-5',
                                    LABEL[state],
                                )}
                            >
                                {label}
                                {state === 'done' && (
                                    <span className="sr-only"> (hecho)</span>
                                )}
                            </span>
                        </li>
                    </Fragment>
                );
            })}
        </ol>
    );
}
