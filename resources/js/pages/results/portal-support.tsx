import { Head } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import WorkerFrame from '@/components/worker-access/worker-frame';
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
        <WorkerFrame company={company} back={home.url(slug)}>
            <Head title="Un mensaje de su empresa" />
            <p className="flex items-center gap-1.5 self-start rounded-full bg-accent px-3 py-1 text-sm font-medium text-accent-foreground">
                <Lock aria-hidden className="size-4" />
                Confidencial
            </p>
            <section
                aria-labelledby="support-title"
                className="flex flex-col gap-4"
            >
                <p className="text-sm text-muted-foreground">{on}</p>
                <h1 id="support-title" className="text-title-portal">
                    Hola, {name}
                </h1>
                <p className="rounded-xl bg-accent px-4 py-4 text-lg leading-7">
                    {message}
                </p>
                <p className="text-sm text-muted-foreground">
                    Solo usted ve este mensaje, en su portal.
                </p>
            </section>
        </WorkerFrame>
    );
}
