import type { ReactNode } from 'react';

/** The small capitals that name a figure or a fact of the report (style caption). */
export default function ReportCaption({ children }: { children: ReactNode }) {
    return (
        <span className="text-caption text-muted-foreground uppercase">
            {children}
        </span>
    );
}
