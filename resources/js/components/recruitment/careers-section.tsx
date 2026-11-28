import type { ReactNode } from 'react';

/** A section of the job board: its title, the line under it, and what it holds, on the 1120 px column. */
export default function CareersSection({
    id,
    title,
    lead,
    aside,
    children,
}: {
    id: string;
    title: string;
    lead?: string | undefined;
    /** What goes at the right of the title, like how many vacancies there are. */
    aside?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section
            id={id}
            aria-labelledby={`${id}-title`}
            className="mx-auto flex w-full max-w-[1120px] scroll-mt-20 flex-col gap-6 px-4 md:px-10"
        >
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div className="flex max-w-[680px] flex-col gap-1.5">
                    <h2
                        id={`${id}-title`}
                        className="text-2xl font-semibold tracking-[-0.01em] text-balance md:text-[1.75rem] md:leading-9"
                    >
                        {title}
                    </h2>
                    {lead !== undefined && (
                        <p className="text-muted-foreground">{lead}</p>
                    )}
                </div>
                {aside}
            </div>
            {children}
        </section>
    );
}
