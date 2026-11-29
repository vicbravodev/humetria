import { Head, usePage } from '@inertiajs/react';
import { Clock, Download } from 'lucide-react';
import StatusMessage from '@/components/humetria/status-message';
import CareersShell from '@/components/recruitment/careers-shell';
import { Button } from '@/components/ui/button';

/**
 * The link of the answer to a request for access: «Descargar mis datos» spends it (opening it does not, so a mail filter
 * cannot use it up). A download is a plain send of the browser, not a visit of Inertia. One that no longer works says so.
 */
export default function CandidateDataDownload({
    company,
    expired,
}: {
    company: string;
    expired: boolean;
}) {
    const { url } = usePage();

    return (
        <CareersShell company={company}>
            <Head title="Sus datos" />
            <div className="flex flex-1 items-center justify-center px-4 py-10">
                <div className="flex w-full max-w-[560px] justify-center">
                    {expired ? (
                        <StatusMessage
                            icon={Clock}
                            caption="Enlace vencido"
                            title="Este enlace ya no funciona"
                        >
                            Por seguridad, el enlace para descargar sus datos
                            sirve una sola vez y por 7 días. Escriba a {company}{' '}
                            y le mandarán uno nuevo.
                        </StatusMessage>
                    ) : (
                        <StatusMessage
                            icon={Download}
                            title="Su copia está lista"
                            actions={
                                <form method="post" action={url}>
                                    <Button
                                        type="submit"
                                        className="h-12 text-base font-semibold"
                                    >
                                        Descargar mis datos
                                    </Button>
                                </form>
                            }
                        >
                            Un archivo ZIP con sus datos y los archivos que nos
                            dio. El enlace sirve una sola vez: guarde el archivo
                            al descargarlo.
                        </StatusMessage>
                    )}
                </div>
            </div>
        </CareersShell>
    );
}
