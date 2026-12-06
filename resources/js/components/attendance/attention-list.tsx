import { CircleCheck } from 'lucide-react';
import AttentionRow from '@/components/attendance/attention-row';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { attentionItems } from '@/lib/attendance/attention';
import { setupProgress } from '@/lib/attendance/setup';
import type { AttendanceOverviewProps } from '@/types';

/**
 * «Necesita tu atención» (board Resumen): what waits for RH, ordered by what blocks most, the puesta en marcha last. Each
 * row says what it is and has the button that settles it, the first one the only primary of the page; with nothing pending
 * it says so.
 */
export default function AttentionList({
    week,
    center,
    counts,
    pendingCorrections,
    lastClosed,
    offlineNeedsReview,
    centersWithoutZones,
    internalCapExceeded,
    setup,
}: Pick<
    AttendanceOverviewProps,
    | 'week'
    | 'center'
    | 'counts'
    | 'pendingCorrections'
    | 'lastClosed'
    | 'offlineNeedsReview'
    | 'centersWithoutZones'
    | 'internalCapExceeded'
    | 'setup'
>) {
    const items = attentionItems(useTenantSlug(), {
        week: week.start,
        over: week.over,
        center: center?.id ?? '',
        counts,
        pendingCorrections,
        lastClosed,
        offlineNeedsReview,
        centersWithoutZones,
        internalCapExceeded,
        findings: setup.findings,
        setup: { ...setupProgress(setup), daysLeft: setup.daysLeft },
    });

    return (
        <section
            aria-labelledby="atencion"
            className="flex min-w-0 flex-col gap-3"
        >
            <div>
                <h2 id="atencion" className="text-h3">
                    Necesita tu atención
                </h2>
                <p className="text-sm text-muted-foreground">
                    Ordenado por lo que más bloquea: primero lo que espera una
                    decisión tuya.
                </p>
            </div>
            {items.length === 0 ? (
                <p className="flex items-center gap-3 card px-6 py-4 text-muted-foreground">
                    <CircleCheck aria-hidden className="size-5 text-primary" />
                    Nada requiere tu atención por ahora.
                </p>
            ) : (
                <ul className="@container divide-y overflow-hidden card">
                    {items.map((item, index) => (
                        <AttentionRow
                            key={item.key}
                            item={item}
                            first={index === 0}
                        />
                    ))}
                </ul>
            )}
        </section>
    );
}
