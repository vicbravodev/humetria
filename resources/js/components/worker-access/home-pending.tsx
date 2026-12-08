import { CircleCheck } from 'lucide-react';
import PersonHeading from '@/components/humetria/person-heading';
import PortalSectionList from '@/components/humetria/portal-section-list';
import PortalTabBar from '@/components/humetria/portal-tab-bar';
import StateMessage from '@/components/worker-access/state-message';
import WorkerFrame from '@/components/worker-frame';
import { usePassRenewal } from '@/hooks/use-pass-renewal';
import { splitSections } from '@/lib/worker-access/portal';
import type { PortalFrame } from '@/types';

/** Each page of the bar fades in as it opens. */
const PAGE =
    'flex w-full animate-in flex-col gap-6 duration-base ease-out fade-in';

/**
 * «Pendientes»: what waits for the person's answer or confirmation across their tools (the week to confirm and the agreement
 * to sign among them), or that they are up to date.
 */
export default function HomePending({
    company,
    slug,
    frame,
}: {
    company: string;
    slug: string;
    frame: PortalFrame;
}) {
    usePassRenewal(slug);
    const { waiting } = splitSections(frame.sections);

    return (
        <WorkerFrame
            company={company}
            centered={waiting.length === 0}
            bar={<PortalTabBar current="pending" frame={frame} />}
        >
            <div className={PAGE}>
                {waiting.length === 0 ? (
                    <StateMessage
                        icon={CircleCheck}
                        tone="ok"
                        title="Está al día"
                    >
                        Nada espera su respuesta. Cuando llegue algo, aparecerá
                        aquí.
                    </StateMessage>
                ) : (
                    <>
                        <PersonHeading title="Pendientes">
                            Lo que espera su respuesta o su confirmación.
                        </PersonHeading>
                        <PortalSectionList
                            sections={waiting}
                            label="Esperan su respuesta"
                            plain
                        />
                    </>
                )}
            </div>
        </WorkerFrame>
    );
}
