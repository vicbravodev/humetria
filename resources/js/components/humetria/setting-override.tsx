import { Lock } from 'lucide-react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';

/** Where a setting's value comes from: the one above it (inherited), its own, or neither may change it (locked). */
export type OverrideState = 'inherited' | 'own' | 'locked';

const VARIANT = {
    inherited: 'secondary',
    own: 'default',
    locked: 'outline',
} as const satisfies Record<OverrideState, 'secondary' | 'default' | 'outline'>;

/**
 * A setting that a part may keep of its own over the whole (a center over the company's policy): its name with where its
 * value comes from (`inherited`, `own`, `locked`, in the words of `stateLabel`), the value in effect, one sentence about it
 * (what the whole says, or why it is locked) and, at the right, the control that changes it. Rows go one under another,
 * with a divider; while the row is narrow (a phone, or a card beside the menu) the control goes under the text.
 */
export default function SettingOverride({
    id,
    label,
    state,
    stateLabel,
    value,
    note,
    control,
}: {
    id: string;
    label: string;
    state: OverrideState;
    stateLabel: string;
    value: string;
    note?: string | null;
    /** What changes it; none while locked or for whoever only reads. */
    control?: ReactNode;
}) {
    return (
        <div className="@container py-4 first:pt-0 last:pb-0">
            <div className="flex flex-col gap-3 @xl:flex-row @xl:items-center @xl:justify-between @xl:gap-6">
                <div className="flex min-w-0 flex-col gap-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <span id={id} className="text-sm font-medium">
                            {label}
                        </span>
                        <Badge variant={VARIANT[state]}>{stateLabel}</Badge>
                    </div>
                    <p className="flex items-center gap-1.5 text-sm">
                        {state === 'locked' && (
                            <Lock
                                aria-hidden
                                className="size-4 shrink-0 text-muted-foreground"
                            />
                        )}
                        {value}
                    </p>
                    {note && (
                        <p
                            id={`${id}-note`}
                            className="text-caption text-pretty text-muted-foreground"
                        >
                            {note}
                        </p>
                    )}
                </div>
                {control !== undefined && (
                    <div className="w-full shrink-0 @xl:w-64">{control}</div>
                )}
            </div>
        </div>
    );
}
