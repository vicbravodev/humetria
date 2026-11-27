import type { ReactNode } from 'react';

/** The small capitals that name a figure or a fact of the report (style caption). */
export default function ReportCaption({ children }: { children: ReactNode }) {
    return (
        <span className="text-caption font-medium tracking-[0.02em] text-muted-foreground uppercase">
            {children}
        </span>
    );
}
