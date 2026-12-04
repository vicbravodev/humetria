import CorrectionBlocks from '@/components/attendance/correction-blocks';
import CorrectionConsequences from '@/components/attendance/correction-consequences';
import CorrectionDecision from '@/components/attendance/correction-decision';
import CorrectionHeading from '@/components/attendance/correction-heading';
import CorrectionResolved from '@/components/attendance/correction-resolved';
import CorrectionSupport from '@/components/attendance/correction-support';
import DayCompare from '@/components/attendance/day-compare';
import type { QueuePlace } from '@/lib/attendance/correction-queue';
import type { CorrectionDetail as Detail } from '@/types';

/**
 * The request in view (board Corrección): who asks what of which day, the three blocks (what the record says, what is asked,
 * what approving does), that day before and after on one scale, what backs it, what approving and rejecting would do, and the decision;
 * or how it ended. The effects come from the server before RH decides.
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
    const open = detail.status === 'pending';

    return (
        <section
            id="correction-detail"
            aria-label="Detalle de la solicitud"
            className="@container flex min-w-0 scroll-mt-4 flex-col gap-6 card p-6"
        >
            <CorrectionHeading detail={detail} place={place} />
            <CorrectionBlocks detail={detail} />
            {detail.day !== null && (
                <DayCompare day={detail.day} previousAt={detail.previousAt} />
            )}
            {open && detail.support !== null && detail.day !== null && (
                <CorrectionSupport
                    support={detail.support}
                    type={detail.type}
                    date={detail.day.date}
                />
            )}
            {open && (
                <CorrectionConsequences
                    detail={detail}
                    canResolve={canResolve}
                />
            )}
            {open &&
                (canResolve ? (
                    <CorrectionDecision key={detail.id} detail={detail} />
                ) : (
                    <p className="border-t pt-5 text-sm text-muted-foreground">
                        Solo el dueño y RH resuelven las solicitudes.
                    </p>
                ))}
            {!open && (
                <CorrectionResolved
                    detail={detail}
                    pending={pending}
                    q={place.q}
                />
            )}
        </section>
    );
}
