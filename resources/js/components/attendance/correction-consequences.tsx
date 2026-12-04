import EffectList from '@/components/attendance/effect-list';
import { approveLines, rejectLines } from '@/lib/attendance/correction-effects';
import type { CorrectionDetail } from '@/types';

/** What approving and what rejecting would do, side by side where they fit: the server said it before RH decides. */
export default function CorrectionConsequences({
    detail,
    canResolve,
}: {
    detail: CorrectionDetail;
    canResolve: boolean;
}) {
    return (
        <div className="grid gap-6 @lg:grid-cols-2">
            <section className="flex flex-col gap-3">
                <h3 className="text-card-title">Si la apruebas</h3>
                <EffectList lines={approveLines(detail, canResolve)} />
            </section>
            <section className="flex flex-col gap-3">
                <h3 className="text-card-title">Si la rechazas</h3>
                <ul className="flex flex-col gap-1.5 text-muted-foreground">
                    {rejectLines(detail).map((line) => (
                        <li key={line}>{line}</li>
                    ))}
                </ul>
            </section>
        </div>
    );
}
