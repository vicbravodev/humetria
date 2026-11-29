import { Fragment } from 'react';
import StepNumber from '@/components/humetria/step-number';
import { cn } from '@/lib/utils';

const STEPS = ['Centro', 'Guías y muestra', 'Fecha y envío'];

/**
 * Where the new-evaluation assistant stands (pantalla NOM035-Nueva). The last step, the date and the sending, happens
 * on the draft the assistant creates.
 */
export default function EvaluationSteps({ current }: { current: number }) {
    return (
        <ol className="flex items-center gap-2.5">
            {STEPS.map((step, index) => {
                const number = index + 1;
                const done = number < current;

                return (
                    <Fragment key={step}>
                        {index > 0 && (
                            <li
                                aria-hidden
                                className="h-px min-w-4 grow bg-border"
                            />
                        )}
                        <li
                            className="flex items-center gap-2"
                            aria-current={
                                number === current ? 'step' : undefined
                            }
                        >
                            <StepNumber
                                number={number}
                                tone={
                                    done
                                        ? 'done'
                                        : number === current
                                          ? 'current'
                                          : 'pending'
                                }
                                size="sm"
                            />
                            <span
                                className={cn(
                                    'text-sm',
                                    number === current
                                        ? 'font-medium'
                                        : 'text-muted-foreground max-sm:sr-only',
                                )}
                            >
                                {done && (
                                    <span className="sr-only">Hecho: </span>
                                )}
                                {step}
                            </span>
                        </li>
                    </Fragment>
                );
            })}
        </ol>
    );
}
