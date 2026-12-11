import type { ReactNode } from 'react';

/**
 * "Siguiente paso recomendado" (board V2-Panel): the one step to take now, what it is about, how far it reaches and its
 * button. It sits on the accent so it reads as the page's next move. Wide enough (the panel opens on it), the button goes
 * to the right of the words, where the eye ends the line; narrow, under them.
 */
export default function NextStepCard({
    title,
    children,
    meta,
    action,
}: {
    title: string;
    children: ReactNode;
    meta: string;
    action: ReactNode;
}) {
    return (
        <section
            aria-labelledby="next-step"
            className="@container rounded-xl bg-accent p-6"
        >
            <div className="flex flex-col gap-3 @2xl:flex-row @2xl:items-center @2xl:justify-between @2xl:gap-8">
                <div className="flex min-w-0 flex-col gap-3">
                    <p className="text-sm font-semibold text-primary">
                        Siguiente paso recomendado
                    </p>
                    <h2 id="next-step" className="text-h3">
                        {title}
                    </h2>
                    <p className="text-sm">{children}</p>
                    <p className="text-sm text-muted-foreground">{meta}</p>
                </div>
                <div className="shrink-0">{action}</div>
            </div>
        </section>
    );
}
