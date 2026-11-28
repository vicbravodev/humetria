import type { CareersStep } from '@/types';

/** «Cómo es el proceso» of one vacancy: the company's steps with the vacancy's own, joined by a line. */
export default function CareersTimeline({ steps }: { steps: CareersStep[] }) {
    return (
        <ol className="flex flex-col">
            {steps.map((step, index) => (
                <li
                    key={step.title}
                    className="relative grid grid-cols-[36px_minmax(0,1fr)] gap-4 pb-5 [&:not(:last-child)]:before:absolute [&:not(:last-child)]:before:top-10 [&:not(:last-child)]:before:bottom-1 [&:not(:last-child)]:before:left-[17px] [&:not(:last-child)]:before:w-0.5 [&:not(:last-child)]:before:bg-border"
                >
                    <span
                        aria-hidden
                        className="flex size-9 items-center justify-center rounded-full bg-accent font-semibold text-accent-foreground tabular-nums"
                    >
                        {index + 1}
                    </span>
                    <div>
                        <h3 className="text-lg font-semibold">{step.title}</h3>
                        {step.text !== null && (
                            <p className="mt-0.5 text-base text-muted-foreground">
                                {step.text}
                            </p>
                        )}
                        <span className="mt-1 block text-sm font-semibold">
                            {step.time}
                        </span>
                    </div>
                </li>
            ))}
        </ol>
    );
}
