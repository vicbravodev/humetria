import CorrectionHeading from '@/components/attendance/correction-heading';
import CorrectionOpen from '@/components/attendance/correction-open';
import CorrectionResolved from '@/components/attendance/correction-resolved';
import type { QueuePlace } from '@/lib/attendance/correction-queue';
import type { CorrectionDetail as Detail } from '@/types';

/**
 * The day in view (board Corrección): who asks what, and either what resolving it would do, mark by mark, with the
 * decision at its foot, or how it ended.
 */
export default function CorrectionDetail({
    detail,
    canResolve,
    pending,
    place,
}: {
    detail: Detail;
    canResolve: boolean;
    pending: number;
    place: QueuePlace;
}) {
    return (
        <section
            id="correction-detail"
            aria-label="Detalle de la solicitud"
            className="@container flex min-w-0 scroll-mt-4 flex-col gap-6 card p-6"
        >
            <CorrectionHeading detail={detail} place={place} />
            {detail.status === 'pending' ? (
                <CorrectionOpen
                    key={detail.items.map((item) => item.id).join()}
                    detail={detail}
                    canResolve={canResolve}
                />
            ) : (
                <CorrectionResolved
                    detail={detail}
                    pending={pending}
                    q={place.q}
                />
            )}
        </section>
    );
}
