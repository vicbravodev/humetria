import Initials from '@/components/humetria/initials';
import CorrectionStep from '@/components/attendance/correction-step';
import { requestTitle } from '@/lib/attendance/correction-blocks';
import type { QueuePlace } from '@/lib/attendance/correction-queue';
import { waitingFor } from '@/lib/attendance/corrections';
import type { CorrectionDetail } from '@/types';

/** «Abigail pide agregar su salida del martes 24», who she is and how long it waits; at its right, «2 de 12» and the arrows. */
export default function CorrectionHeading({
    detail,
    place,
}: {
    detail: CorrectionDetail;
    place: QueuePlace;
}) {
    const { position } = place;

    return (
        <div className="flex flex-wrap items-start justify-between gap-4">
            <div className="flex min-w-0 flex-[1_1_18rem] items-center gap-3.5">
                <Initials name={detail.person.name} />
                <div className="flex min-w-0 flex-col">
                    <h2 className="text-h3 text-balance">
                        {requestTitle(detail)}
                    </h2>
                    <span className="text-sm text-muted-foreground">
                        {detail.person.name} · {detail.person.jobTitle}
                        {detail.status === 'pending' &&
                            ` · espera desde ${waitingFor(detail.ageDays)}`}
                    </span>
                </div>
            </div>
            {position !== null && (
                <div className="flex items-center gap-1">
                    <span className="mr-1 text-sm text-muted-foreground tabular-nums">
                        {position.position} de {position.total}
                    </span>
                    <CorrectionStep
                        to={position.previous}
                        at={place}
                        direction="previous"
                    />
                    <CorrectionStep
                        to={position.next}
                        at={place}
                        direction="next"
                    />
                </div>
            )}
        </div>
    );
}
