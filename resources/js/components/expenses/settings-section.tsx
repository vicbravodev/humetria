import type { ReactNode } from 'react';

/**
 * A group of settings of Gastos (lienzo Ajustes): its title and one sentence above, outside the card, and its rows inside,
 * one under another. What it may add goes at the right of the title; with nothing to list, `empty` takes the card's place.
 */
export default function SettingsSection({
    title,
    description,
    action,
    empty,
    children,
}: {
    title: string;
    description: string;
    action?: ReactNode;
    empty?: ReactNode;
    children?: ReactNode;
}) {
    return (
        <section aria-label={title} className="flex min-w-0 flex-col gap-3">
            <header className="flex flex-wrap items-end justify-between gap-3 px-1">
                <div className="flex flex-col gap-0.5">
                    <h2 className="text-lg leading-7 font-semibold">{title}</h2>
                    <p className="max-w-[620px] text-meta text-muted-foreground">
                        {description}
                    </p>
                </div>
                {action}
            </header>
            {empty ?? (
                <div className="divide-y overflow-hidden card">{children}</div>
            )}
        </section>
    );
}
