import { Link, useForm } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import PortalSignLink from '@/components/humetria/portal-sign-link';
import { Button } from '@/components/ui/button';
import { describeDate } from '@/lib/calendar-date';
import { acknowledge, file } from '@/routes/portal/documents';
import type { PortalDocument } from '@/types';
import PortalCard from '@/components/telework/portal/portal-card';

/**
 * A document the company published: the person reads it and signs, with a stroke and their key, that they did (spec «Firma
 * por documento» §7). Without a key they confirm it once without a signature, and are invited to sign.
 */
export default function PortalDocumentCard({
    document,
    slug,
    hasKey,
}: {
    document: PortalDocument;
    slug: string;
    hasKey: boolean;
}) {
    const form = useForm({});

    return (
        <PortalCard
            icon={FileText}
            title={document.title}
            detail={
                <>
                    Publicado el{' '}
                    {describeDate(document.publishedOn) ?? document.publishedOn}
                </>
            }
        >
            <p className="mt-1 text-base">
                {hasKey
                    ? 'Léalo y firme que lo leyó: va a trazar su firma y confirmarla con su llave. Queda en el acta de su firma.'
                    : 'Léalo y confirme que lo leyó. Queda constancia de la fecha, la hora y la dirección IP desde la que lo confirma.'}
            </p>
            <div className="mt-2 flex flex-wrap gap-2">
                <Button variant="outline" className="h-12 text-base" asChild>
                    <a
                        href={file.url({ tenant: slug, document: document.id })}
                        target="_blank"
                        rel="noreferrer"
                    >
                        Ver el documento
                    </a>
                </Button>
                {hasKey ? (
                    <Button className="h-12 text-base" asChild>
                        <Link href={document.signUrl}>Leer y firmar</Link>
                    </Button>
                ) : (
                    <Button
                        className="h-12 text-base"
                        disabled={form.processing}
                        onClick={() =>
                            form.post(
                                acknowledge.url({
                                    tenant: slug,
                                    document: document.id,
                                }),
                            )
                        }
                    >
                        Confirmo que lo leí
                    </Button>
                )}
            </div>
            {!hasKey && (
                <PortalSignLink signUrl={document.signUrl} primary={false} />
            )}
        </PortalCard>
    );
}
