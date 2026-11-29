import { CircleCheck } from 'lucide-react';
import type { CaseStep } from '@/lib/expenses/case';
import { cn } from '@/lib/utils';

const DOT: Record<Exclude<CaseStep['state'], 'done'>, string> = {
    now: 'border-primary bg-card ring-4 ring-accent',
    next: 'border-border bg-card',
};

/**
 * What follows on a case (lienzo FaltoDinero, «Ahora sigue»): each step on a line, done with CircleCheck, the one it is in now
 * ringed, and the ones ahead outlined, with when or what of each under it.
 */
export default function CaseTimeline({ steps }: { steps: CaseStep[] }) {
    return (
        <ol className="flex flex-col gap-4 p-6">
            {steps.map((step, index) => (
                <li
                    key={step.title}
                    aria-current={step.state === 'now' ? 'step' : undefined}
                    className="relative flex gap-3"
                >
                    {index < steps.length - 1 && (
                        <span
                            aria-hidden
                            className="absolute top-[26px] -bottom-4 left-[11px] w-0.5 bg-border"
                        />
                    )}
                    {step.state === 'done' ? (
                        <CircleCheck
                            aria-hidden
                            className="size-6 shrink-0 text-primary"
                        />
                    ) : (
                        <span
                            aria-hidden
                            className={cn(
                                'size-6 shrink-0 rounded-full border-2',
                                DOT[step.state],
                            )}
                        />
                    )}
                    <div className="flex min-w-0 flex-col gap-0.5">
                        <span className="font-medium">
                            <span className="sr-only">
                                {step.state === 'done'
                                    ? 'Hecho: '
                                    : step.state === 'now'
                                      ? 'Ahora: '
                                      : 'Después: '}
                            </span>
                            {step.title}
                        </span>
                        {step.meta !== null && (
                            <span className="text-meta text-muted-foreground">
                                {step.meta}
                            </span>
                        )}
                    </div>
                </li>
            ))}
        </ol>
    );
}
