import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { stepNumberClass } from '@/lib/step-number';

export type EmptyStep = { title: string; body: string };

/**
 * What a list shows before it has anything: an icon of what will be here, a title, what makes it appear, the numbered
 * steps to the first one when a tool starts empty and, when there is one, the button to the next step.
 */
export default function EmptyState({
    icon: Icon,
    title,
    children,
    steps,
    action,
}: {
    icon: LucideIcon;
    title: string;
    children: ReactNode;
    steps?: EmptyStep[];
    action?: ReactNode;
}) {
    return (
        <section
            data-slot="empty-state"
            className="flex flex-col items-center rounded-xl border border-dashed bg-card px-6 py-12 text-center"
        >
            <span className="mb-4 flex size-12 items-center justify-center rounded-xl bg-accent text-primary">
                <Icon aria-hidden className="size-6" />
            </span>
            <h2 className="text-xl leading-7 font-semibold tracking-[-0.01em]">
                {title}
            </h2>
            <p className="mt-1 max-w-md text-muted-foreground">{children}</p>
            {steps !== undefined && (
                <ol className="mt-6 grid w-full max-w-3xl gap-4 text-left sm:grid-cols-3">
                    {steps.map((step, index) => (
                        <li key={step.title} className="flex gap-3">
                            <span
                                aria-hidden
                                className={stepNumberClass('accent', 'md')}
                            >
                                {index + 1}
                            </span>
                            <span className="flex flex-col gap-0.5">
                                <span className="font-medium">
                                    {step.title}
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    {step.body}
                                </span>
                            </span>
                        </li>
                    ))}
                </ol>
            )}
            {action !== undefined && <div className="mt-6">{action}</div>}
        </section>
    );
}
