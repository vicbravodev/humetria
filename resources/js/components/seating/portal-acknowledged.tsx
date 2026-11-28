import { Link } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import PortalDone from '@/components/seating/portal-done';
import { PORTAL_PRIVACY } from '@/lib/seating/portal-privacy';
import WorkerFrame from '@/components/worker-access/worker-frame';
import { Button } from '@/components/ui/button';
import { shortDate } from '@/lib/calendar-date';
import { show } from '@/routes/portal/seating';

/** Once the person confirmed (board SillaAcuseHecho): when, centered, and the way back to their Ley Silla tasks. */
export default function PortalAcknowledged({
    slug,
    company,
    acknowledgedOn,
}: {
    slug: string;
    company: string;
    acknowledgedOn: string;
}) {
    return (
        <WorkerFrame
            company={company}
            privacy={PORTAL_PRIVACY.identified}
            centered
            actions={
                <Button className="h-14 w-full text-lead font-semibold" asChild>
                    <Link href={show.url(slug)}>Volver a Ley Silla</Link>
                </Button>
            }
        >
            <PortalDone icon={ShieldCheck} title="Gracias, quedó registrado">
                Confirmó el {shortDate(acknowledgedOn)} que le informaron del
                resultado de su evaluación.
            </PortalDone>
        </WorkerFrame>
    );
}
