import { Link, useForm } from '@inertiajs/react';
import { House } from 'lucide-react';
import PortalEvidenceController from '@/actions/App/Modules/Telework/Http/Controllers/PortalEvidenceController';
import PortalSignLink from '@/components/humetria/portal-sign-link';
import { Button } from '@/components/ui/button';
import type { PortalVisit } from '@/types';
import PortalCard from '@/components/telework/portal/portal-card';

/**
 * A visit to authorize: the person signs, with a stroke and their key, that the Comisión may go to their workplace (spec
 * «Firma por documento» §7). Without a key they authorize it once without a signature, and are invited to sign.
 */
export default function PortalVisitCard({
    visit,
    slug,
    hasKey,
}: {
    visit: PortalVisit;
    slug: string;
    hasKey: boolean;
}) {
    const form = useForm({});

    return (
        <PortalCard
            icon={House}
            title={<>La Comisión pide visitar su lugar de trabajo</>}
            detail={visit.workplace}
        >
            <p className="mt-1 text-base">
                {hasKey
                    ? 'Solo irán con su permiso. Para autorizar, va a trazar su firma y confirmarla con su llave. Queda en el acta de su firma.'
                    : 'Solo irán con su permiso. Al autorizar, queda constancia de la fecha, la hora y la dirección IP desde la que lo confirma.'}
            </p>
            {hasKey ? (
                <Button className="mt-2 h-12 self-start text-base" asChild>
                    <Link href={visit.signUrl}>Leer y firmar</Link>
                </Button>
            ) : (
                <Button
                    className="mt-2 h-12 self-start text-base"
                    disabled={form.processing}
                    onClick={() =>
                        form.post(
                            PortalEvidenceController.confirmVisit.url({
                                tenant: slug,
                                authorization: visit.id,
                            }),
                        )
                    }
                >
                    Autorizo la visita
                </Button>
            )}
            {!hasKey && (
                <PortalSignLink signUrl={visit.signUrl} primary={false} />
            )}
        </PortalCard>
    );
}
