import { Head } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import WorkerFrame from '@/components/worker-frame';
import { home } from '@/routes/worker';

/**
 * The message a person reads in their portal when their company channeled them through it (board V4-N035-Canalizacion,
 * «Aviso en su portal»), as «usted». Nothing of what they answered.
 */
export default function PortalSupport({
    slug,
    company,
    name,
    on,
    message,
}: {
    slug: string;
    company: string;
    name: string;
    /** "4 nov 2026". */
    on: string;
    message: string;
}) {
    return (
        <WorkerFrame
            company={company}
            back={home.url(slug)}
            privacy={{ icon: Lock, label: 'Confidencial' }}
        >
            <Head title="Un mensaje de su empresa" />
            <section
                aria-labelledby="support-title"
                className="flex flex-col gap-4"
            >
                <p className="text-muted-foreground">{on}</p>
                <h1 id="support-title" className="text-title-portal">
                    Hola, {name}
                </h1>
                <p className="rounded-xl bg-accent p-4 text-lg">
                    {message}
                </p>
                <p className="text-muted-foreground">
                    Solo usted ve este mensaje, en su portal.
                </p>
            </section>
        </WorkerFrame>
    );
}
