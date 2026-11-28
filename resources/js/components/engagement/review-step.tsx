import type { ReactNode } from 'react';
import StepNumber from '@/components/humetria/step-number';

/**
 * One thing to review before launching (pantalla Eval-Borrador): StepNumber `done` when it is ready as it is, its number
 * when it still asks for a choice.
 */
export default function ReviewStep({
    number,
    title,
    children,
}: {
    /** Shown while the step asks for a choice; without it the step is ready. */
    number?: number;
    title: string;
    children: ReactNode;
}) {
    return (
        <li className="grid grid-cols-[32px_minmax(0,1fr)] gap-4 border-t py-5 first:border-t-0">
            <StepNumber
                number={number ?? ''}
                tone={number === undefined ? 'done' : 'accent'}
            />
            <div className="flex min-w-0 flex-col gap-2.5">
                <h3 className="font-semibold">
                    <span className="sr-only">
                        {number === undefined ? 'Listo: ' : `Paso ${number}: `}
                    </span>
                    {title}
                </h3>
                {children}
            </div>
        </li>
    );
}
