import type { ReactNode } from 'react';

/** The head of a screen of the portal: what it is, big, and a line under it of what it is about. */
export default function PortalScreenHead({
    title,
    subtitle,
}: {
    title: ReactNode;
    subtitle?: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-1">
            <h1 className="text-[26px] leading-[34px] font-semibold tracking-[-0.01em] break-words">
                {title}
            </h1>
            {subtitle !== undefined && (
                <p className="text-muted-foreground">{subtitle}</p>
            )}
        </div>
    );
}
