import InstallGuide from '@/components/humetria/install-guide';
import PortalSectionList from '@/components/humetria/portal-section-list';
import HomeGreeting from '@/components/worker-access/home-greeting';
import HomeDay from '@/components/worker-access/home-day';
import PushOffer from '@/components/worker-access/push-offer';
import type { PortalLinks, WorkerDay, WorkerSection } from '@/types';

/** «Inicio»: who the person is, what waits for their answer first, the rest of their tools and, last, how to install the app. */
export default function HomeStart({
    company,
    name,
    slug,
    waiting,
    tools,
    day,
    links,
    serverNow,
}: {
    company: string;
    name: string;
    slug: string;
    waiting: WorkerSection[];
    tools: WorkerSection[];
    /** Their day, where the company keeps one. */
    day: WorkerDay | null;
    /** The bar's addresses: where the company keeps a day, Inicio is Marcar and Mi semana is there. */
    links: PortalLinks;
    serverNow: number;
}) {
    return (
        <>
            {day !== null && links.weekUrl !== null ? (
                <HomeDay
                    name={name}
                    day={day}
                    punchUrl={links.homeUrl}
                    weekUrl={links.weekUrl}
                    serverNow={serverNow}
                />
            ) : (
                <HomeGreeting
                    name={name}
                    where={company}
                    serverNow={serverNow}
                />
            )}
            <PortalSectionList
                sections={waiting}
                label="Esperan su respuesta"
            />
            <PortalSectionList sections={tools} label="Sus herramientas" />
            <PushOffer slug={slug} />
            <InstallGuide company={company} />
        </>
    );
}
