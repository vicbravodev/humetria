import type { PunchPortal } from '@/components/attendance/punch-ready';
import PersonHeading from '@/components/humetria/person-heading';
import Notice from '@/components/humetria/notice';
import WorkerFrame from '@/components/worker-frame';
import { TIME_RECORD } from '@/lib/attendance/punch-view';

/**
 * Marcar for the person of the session it cannot greet (a hire RH has not finished placing): they are identified already, so
 * no «Identificarme» and no step to mark; their bar and what waits for them in their tools, and whom to ask.
 */
export default function PunchCannotMark({
    company,
    portal,
}: {
    company: string;
    portal?: PunchPortal | undefined;
}) {
    return (
        <WorkerFrame
            company={company}
            area={TIME_RECORD}
            {...(portal === undefined ? {} : { bar: portal.bar })}
        >
            <div className="flex w-full max-w-md flex-col gap-4">
                <PersonHeading title="Marcar su jornada" />
                <Notice tone="info" size="portal">
                    Todavía no puede marcar. Pregunte a Recursos Humanos.
                </Notice>
                {portal?.content}
            </div>
        </WorkerFrame>
    );
}
