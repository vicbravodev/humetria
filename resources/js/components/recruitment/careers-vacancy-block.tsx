import type { ReactNode } from 'react';

/** A section of a vacancy's page: its title and what it holds. */
export default function CareersVacancyBlock({
    id,
    title,
    children,
}: {
    id: string;
    title: string;
    children: ReactNode;
}) {
    return (
        <section aria-labelledby={id} className="flex flex-col gap-4">
            <h2 id={id} className="text-2xl font-semibold tracking-[-0.01em]">
                {title}
            </h2>
            {children}
        </section>
    );
}
