import { Head, setLayoutProps } from '@inertiajs/react';
import { Copy } from 'lucide-react';
import { toast } from 'sonner';
import Notice from '@/components/humetria/notice';
import PageHeader from '@/components/humetria/page-header';
import PosterPage from '@/components/humetria/poster-page';
import PrintButton from '@/components/humetria/print-button';
import SignupPosterSheet from '@/components/organization/signup-poster-sheet';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { copyLink } from '@/lib/recruitment/share';
import { index as employees } from '@/routes/tenant/employees';
import { index as signupLinks } from '@/routes/tenant/employees/signup-links';

const TIPS = [
    'Imprímelo en tamaño carta y pégalo junto al checador o en el comedor.',
    'Si el cartel queda a la vista de gente de fuera, activa la palabra clave.',
    'Si cierras o pausas el enlace, el QR deja de recibir solicitudes.',
];

async function copyAddress(url: string): Promise<void> {
    if ((await copyLink(navigator, url)) === 'copied') {
        toast.success('Enlace copiado');
    } else {
        toast.error('No pudimos copiar el enlace. Inténtalo de nuevo.');
    }
}

/** «Cartel para imprimir» of a signup link (pantalla Cartel): one letter sheet per center; its printed sheet opens apart. */
export default function SignupPoster({
    company,
    center,
    url,
    shortUrl,
    qr,
    paused,
    expired,
    printUrl,
}: {
    company: string;
    center: string;
    url: string;
    shortUrl: string;
    qr: string;
    paused: boolean;
    expired: boolean;
    /** Its printed sheet, in a tab of its own. */
    printUrl: string;
}) {
    const tenantSlug = useTenantSlug();
    setLayoutProps({
        breadcrumbs: [
            { title: 'Empleados', href: employees(tenantSlug) },
            { title: 'Enlaces de alta', href: signupLinks(tenantSlug) },
            { title: 'Cartel' },
        ],
    });

    return (
        <>
            <Head title={`Cartel de ${center} · Enlaces de alta`} />
            <PosterPage
                tips={TIPS}
                controls={
                    <>
                        <PageHeader
                            caption={`Enlace de alta · ${center}`}
                            title="Cartel para imprimir"
                        />
                        <div className="flex flex-wrap gap-2">
                            <PrintButton
                                label="Imprimir cartel"
                                href={printUrl}
                            />
                            <Button
                                variant="outline"
                                onClick={() => void copyAddress(url)}
                            >
                                <Copy aria-hidden />
                                Copiar enlace
                            </Button>
                        </div>
                        {(paused || expired) && (
                            <Notice>
                                <strong>
                                    {paused
                                        ? 'El enlace está pausado.'
                                        : 'El enlace venció.'}
                                </strong>{' '}
                                Quien escanee este cartel verá que no recibe
                                registros por ahora.
                            </Notice>
                        )}
                    </>
                }
            >
                <SignupPosterSheet
                    company={company}
                    center={center}
                    qr={qr}
                    shortUrl={shortUrl}
                />
            </PosterPage>
        </>
    );
}
