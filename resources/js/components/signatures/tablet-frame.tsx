import type { ReactNode } from 'react';

/**
 * One step of the tablet: a title that says what to do, a line under it, what the step shows, and the line that says when the
 * screen closes by itself. Speaks «usted».
 */
export default function TabletFrame({
    title,
    lead,
    idle,
    wide = false,
    children,
}: {
    title: string;
    lead?: ReactNode;
    idle: string | null;
    /** A document to read takes the width of a page, not of a form. */
    wide?: boolean;
    children: ReactNode;
}) {
    return (
        <div
            className={`mx-auto flex w-full flex-col items-center gap-5 ${wide ? 'max-w-3xl' : 'max-w-xl'}`}
        >
            <div className="flex flex-col gap-2 text-center">
                <h1 className="text-title-portal text-balance">{title}</h1>
                {lead !== undefined && (
                    <p className="text-lg text-pretty text-muted-foreground">
                        {lead}
                    </p>
                )}
            </div>
            {children}
            {idle !== null && (
                <p className="text-center text-base text-muted-foreground tabular-nums">
                    {idle}
                </p>
            )}
        </div>
    );
}
