import { Head, Link } from '@inertiajs/react';
import { PartyPopper } from 'lucide-react';
import PortalHome from '@/components/telework/portal/portal-home';
import { Button } from '@/components/ui/button';
import StateMessage from '@/components/worker-access/state-message';
import WorkerFrame from '@/components/worker-frame';
import { nothingPending } from '@/lib/telework/portal';
import { show } from '@/routes/portal/notices';
import { home } from '@/routes/worker';
import type { PortalPending } from '@/types';

/** The person's telework section, in their session: the same frame with something pending or with nothing. */
export default function PortalSection({
    slug,
    company,
    canNotify,
    hasKey,
    pending,
}: {
    slug: string;
    company: string;
    canNotify: boolean;
    /** Whether the person has a key in use: with one, what they confirm here is signed. */
    hasKey: boolean;
    pending: PortalPending;
}) {
    const empty = nothingPending(pending);

    return (
        <WorkerFrame
            company={company}
            centered={empty}
            back={home.url(slug)}
            actions={
                empty && canNotify ? (
                    <Button
                        asChild
                        variant="outline"
                        className="h-14 w-full text-lead font-semibold"
                    >
                        <Link href={show.url(slug)}>
                            Sus avisos por escrito
                        </Link>
                    </Button>
                ) : undefined
            }
        >
            <Head title="Su teletrabajo" />
            {empty ? (
                <StateMessage
                    icon={PartyPopper}
                    tone="ok"
                    title="Nada pendiente por ahora"
                >
                    Cuando su empresa le pida algo, lo verá aquí y le avisaremos
                    por correo. Si necesita algo antes, pida a Recursos Humanos
                    de su empresa.
                </StateMessage>
            ) : (
                <PortalHome
                    slug={slug}
                    canNotify={canNotify}
                    hasKey={hasKey}
                    pending={pending}
                />
            )}
        </WorkerFrame>
    );
}
