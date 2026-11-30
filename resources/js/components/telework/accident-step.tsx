import type { ReactNode } from 'react';
import StepNumber from '@/components/humetria/step-number';

/** One of the three steps to follow up an accident (board V3-Aviso): its number, or a check once done, and what it asks. */
export default function AccidentStep({
    number,
    state,
    title,
    text,
    children,
}: {
    number: number;
    state: 'done' | 'now' | 'next';
    title: string;
    text: string;
    children: ReactNode;
}) {
    return (
        <div className="grid grid-cols-[32px_minmax(0,1fr)] gap-4 border-t px-5 py-5 md:px-6">
            <StepNumber
                number={number}
                tone={
                    state === 'done'
                        ? 'done'
                        : state === 'now'
                          ? 'current'
                          : 'pending'
                }
            />
            <div className="flex min-w-0 flex-col gap-3.5">
                <div>
                    <h2 className="text-card-title">{title}</h2>
                    <p className="text-sm text-muted-foreground">{text}</p>
                </div>
                {children}
            </div>
        </div>
    );
}
