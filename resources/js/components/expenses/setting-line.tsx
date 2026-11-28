import type { ReactNode } from 'react';

/**
 * One setting of Gastos in its group: its name and what it does at the left, its control at the right, of its own size;
 * on a narrow screen the control goes under the words.
 */
export default function SettingLine({
    id,
    label,
    hint,
    children,
}: {
    id: string;
    label: ReactNode;
    hint: ReactNode;
    children: ReactNode;
}) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-x-8 gap-y-3 px-4 py-[18px] sm:px-6">
            <div className="flex max-w-[440px] min-w-0 flex-[1_1_14rem] flex-col gap-0.5">
                <span id={id} className="font-medium">
                    {label}
                </span>
                <span
                    id={`${id}-hint`}
                    className="text-meta text-muted-foreground"
                >
                    {hint}
                </span>
            </div>
            <div className="flex shrink-0 items-center gap-2.5">{children}</div>
        </div>
    );
}
