import { Badge } from '@/components/ui/badge';
import { markCases } from '@/lib/attendance/policy-preview';
import type { MarkLevel } from '@/lib/attendance/policy-preview';
import type { AttendancePolicy } from '@/types';
import Notice from '@/components/humetria/notice';

const TONES: Record<
    MarkLevel,
    'success' | 'warning' | 'destructive' | 'secondary'
> = {
    strong: 'success',
    medium: 'warning',
    basic: 'secondary',
    rejected: 'destructive',
};

/** «Así queda una marca» (board A6): five ways of marking and what each one becomes under the policy being edited. */
export default function PolicyPreview({
    policy,
}: {
    policy: AttendancePolicy;
}) {
    return (
        <aside
            aria-labelledby="policy-preview"
            className="flex flex-col gap-4 card p-6 xl:sticky xl:top-6"
        >
            <div className="flex flex-col gap-1">
                <h2 id="policy-preview" className="text-card-title">
                    Así queda una marca
                </h2>
                <p className="text-sm text-muted-foreground">
                    Con lo que elegiste, esto pasa en cada caso. Cambia una
                    opción y míralo.
                </p>
            </div>
            <ul className="flex flex-col divide-y">
                {markCases(policy).map(({ id, text, outcome }) => (
                    <li key={id} className="flex flex-col gap-1.5 py-3">
                        <span className="text-sm font-medium">{text}</span>
                        <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <Badge variant={TONES[outcome.level]}>
                                {outcome.label}
                            </Badge>
                            <span className="text-sm text-muted-foreground">
                                {outcome.note}
                            </span>
                        </span>
                    </li>
                ))}
            </ul>
            <Notice tone="info">
                Cada cambio queda en la bitácora con quién lo hizo y cuándo.
            </Notice>
        </aside>
    );
}
