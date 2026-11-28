import { Link } from '@inertiajs/react';
import { CircleCheck } from 'lucide-react';
import PortalDone from '@/components/seating/portal-done';
import { PORTAL_PRIVACY } from '@/lib/seating/portal-privacy';
import WorkerFrame from '@/components/worker-access/worker-frame';
import { Button } from '@/components/ui/button';
import { shortDate } from '@/lib/calendar-date';
import { show } from '@/routes/portal/seating';

/** After the two questions (board SillaEnviado): it was sent, when, and what happens with it; the person may change them. */
export default function PortalSent({
    slug,
    company,
    sentOn,
    onAgain,
}: {
    slug: string;
    company: string;
    sentOn: string;
    onAgain: () => void;
}) {
    return (
        <WorkerFrame
            company={company}
            privacy={PORTAL_PRIVACY.identified}
            centered
            actions={
                <>
                    <Button
                        className="h-14 w-full text-lead font-semibold"
                        asChild
                    >
                        <Link href={show.url(slug)}>Volver a Ley Silla</Link>
                    </Button>
                    <Button
                        variant="ghost"
                        className="h-12 w-full text-lead font-medium text-primary"
                        onClick={onAgain}
                    >
                        Cambiar mis respuestas
                    </Button>
                </>
            }
        >
            <PortalDone icon={CircleCheck} title="Gracias, quedó enviado">
                Nos contestó el {shortDate(sentOn)}. La Comisión lo tomará en
                cuenta en su evaluación.
            </PortalDone>
        </WorkerFrame>
    );
}
