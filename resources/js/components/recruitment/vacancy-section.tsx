import type { ReactNode } from 'react';

/** A section of the editor: a card with its title, what it is for and its fields. */
export default function VacancySection({
    id,
    title,
    children,
    description,
    badge,
}: {
    id: string;
    title: string;
    children: ReactNode;
    description?: string;
    badge?: ReactNode;
}) {
    return (
        <section
            aria-labelledby={id}
            className="flex flex-col gap-5 rounded-[14px] border bg-card p-4 md:p-6"
        >
            <div className="flex flex-col gap-1">
                <div className="flex flex-wrap items-center gap-3">
                    <h2 id={id} className="text-xl leading-7 font-semibold">
                        {title}
                    </h2>
                    {badge}
                </div>
                {description !== undefined && (
                    <p className="max-w-[620px] text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            {children}
        </section>
    );
}
