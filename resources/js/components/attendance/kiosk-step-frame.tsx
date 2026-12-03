import type { ReactNode } from 'react';

/**
 * One step of the center's tablet, between its header and its foot (board «Sin teléfono»): a title that says what to do, a line
 * under it, what the step shows, and the line that says when the screen clears by itself. Speaks «usted».
 */
export default function KioskStepFrame({
    title,
    lead,
    idle,
    children,
}: {
    title: string;
    lead?: ReactNode;
    /** «Si no toca nada en 15 s, vuelve al código del centro.» */
    idle?: string | null;
    children: ReactNode;
}) {
    return (
        <div className="mx-auto flex w-full max-w-xl flex-col items-center gap-6 text-center">
            <div className="flex flex-col gap-2">
                <h1 className="text-title-portal text-balance sm:text-report-title">
                    {title}
                </h1>
                {lead !== undefined && (
                    <p className="text-lg text-pretty text-muted-foreground">
                        {lead}
                    </p>
                )}
            </div>
            {children}
            {idle !== undefined && idle !== null && (
                <p className="text-base text-muted-foreground tabular-nums">
                    {idle}
                </p>
            )}
        </div>
    );
}
