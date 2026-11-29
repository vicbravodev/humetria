import { Head } from '@inertiajs/react';
import { Archive } from 'lucide-react';
import StatusMessage from '@/components/humetria/status-message';
import CareersShell from '@/components/recruitment/careers-shell';
import { Button } from '@/components/ui/button';
import type { CareersClosedProps } from '@/types';

/** A vacancy that no longer takes applications (board estado-vacante-cerrada): answered with 410, and the way to the others. */
export default function CareersClosed({
    company,
    title,
    boardUrl,
}: CareersClosedProps) {
    return (
        <CareersShell company={company}>
            <Head title="Vacante cerrada" />
            <div className="flex flex-1 items-center justify-center px-4 py-8">
                <StatusMessage
                    icon={Archive}
                    caption="Vacante cerrada"
                    title="Esta vacante ya se cerró"
                    actions={
                        <Button
                            asChild
                            size="lg"
                            className="h-12 text-base font-semibold"
                        >
                            <a href={boardUrl}>Ver otras vacantes</a>
                        </Button>
                    }
                >
                    {title} ya no recibe postulaciones. Si ya se había
                    postulado, le avisamos por correo cómo quedó su proceso.
                </StatusMessage>
            </div>
        </CareersShell>
    );
}
