import type { ReactNode } from 'react';

/** One box of the candidate's page: its title, an optional line under it, and what it holds. */
export default function CandidateProfileSection({
    id,
    title,
    description,
    children,
}: {
    id: string;
    title: string;
    description?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section
            aria-labelledby={id}
            className="flex min-w-0 flex-col gap-4 card p-5 md:p-6"
        >
            <div className="flex flex-col gap-1">
                <h2 id={id} className="text-xl leading-7 font-semibold">
                    {title}
                </h2>
                {description !== undefined && (
                    <p className="max-w-[620px] text-sm text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            {children}
        </section>
    );
}
