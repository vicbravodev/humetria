import HomeStart from '@/components/worker-access/home-start';
import PortalTabBar from '@/components/humetria/portal-tab-bar';
import WorkerFrame from '@/components/worker-frame';
import { usePassRenewal } from '@/hooks/use-pass-renewal';
import { splitSections } from '@/lib/worker-access/portal';
import type { PortalFrame, WorkerDay } from '@/types';

/** Each page of the bar fades in as it opens. */
const PAGE =
    'flex w-full animate-in flex-col gap-6 duration-base ease-out fade-in';

/**
 * The person's start (findings 3 and 29): what waits for them first, their tools, and the bar to Mi semana, Pendientes and
 * Cuenta, each a page of its own.
 */
export default function HomeScreen({
    company,
    name,
    slug,
    frame,
    day,
    now,
}: {
    company: string;
    name: string;
    slug: string;
    frame: PortalFrame;
    day: WorkerDay | null;
    now: number;
}) {
    usePassRenewal(slug);
    const { waiting, tools } = splitSections(frame.sections);

    return (
        <WorkerFrame
            company={company}
            bar={<PortalTabBar current="home" frame={frame} />}
        >
            <div className={PAGE}>
                <HomeStart
                    company={company}
                    name={name}
                    slug={slug}
                    waiting={waiting}
                    tools={tools}
                    day={day}
                    links={frame.links}
                    serverNow={now}
                />
            </div>
        </WorkerFrame>
    );
}
