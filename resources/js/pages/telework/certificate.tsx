import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { ArrowLeft, FileSignature, PenLine } from 'lucide-react';
import CertificateSheet from '@/components/humetria/certificate-sheet';
import type { CertificateCenter } from '@/components/humetria/certificate-sheet';
import PrintButton from '@/components/humetria/print-button';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { dashboard } from '@/routes/tenant';
import { index } from '@/routes/tenant/telework';

type Props = {
    workCenter: CertificateCenter & { id: string };
    /** "3 de febrero de 2026". */
    declaredOn: string;
    declaredBy: string | null;
    /** The address of its printed sheet. */
    printUrl: string;
    /** Where whoever declared it signs it, while it is unsigned; null for anyone else. */
    signUrl: string | null;
    /** Its signature's acta, once signed: never the stroke nor the acta's text. */
    acta: {
        folio: string;
        levelLabel: string;
        signedAt: string;
        actaUrl: string;
    } | null;
};

/** The certificate that NOM-037 does not apply to a center, to print (decisiones A2 y D6). */
export default function TeleworkCertificate(props: Props) {
    const tenantSlug = useTenantSlug();
    setLayoutProps({
        breadcrumbs: [
            { title: 'NOM-037', href: index(tenantSlug) },
            { title: props.workCenter.name },
            { title: 'Constancia de que no aplica' },
        ],
    });

    return (
        <>
            <Head title={`Constancia NOM-037 · ${props.workCenter.name}`} />
            <div className="flex w-full max-w-[880px] flex-col gap-8 px-4 py-6 md:px-10 md:py-8 print:max-w-none print:p-0">
                <div className="flex flex-wrap items-center justify-between gap-3 print:hidden">
                    <Button variant="outline" asChild>
                        <Link href={dashboard(tenantSlug)}>
                            <ArrowLeft aria-hidden />
                            Volver al panel
                        </Link>
                    </Button>
                    <div className="flex flex-wrap items-center gap-3">
                        {props.signUrl !== null && (
                            <Button asChild>
                                <Link href={props.signUrl}>
                                    <PenLine aria-hidden />
                                    Firmar la constancia
                                </Link>
                            </Button>
                        )}
                        {props.acta !== null && (
                            <Button variant="outline" asChild>
                                <a href={props.acta.actaUrl}>
                                    <FileSignature aria-hidden />
                                    Ver el acta de firma
                                </a>
                            </Button>
                        )}
                        <PrintButton href={props.printUrl} />
                    </div>
                </div>
                {/* TODO-LEGAL: la redacción de la constancia la valida un abogado antes de producción. */}
                <CertificateSheet
                    standard="NOM-037-STPS-2023 · Teletrabajo"
                    center={props.workCenter}
                    declaredOn={props.declaredOn}
                    declaredBy={props.declaredBy}
                    signed={
                        props.acta === null
                            ? null
                            : `${props.acta.levelLabel} el ${props.acta.signedAt} · folio ${props.acta.folio}. Esta acta de firma se verifica con su folio y su código QR.`
                    }
                >
                    Se declaró que en este centro de trabajo nadie labora fuera
                    de sus instalaciones más del 40 % de su tiempo. Por eso no
                    tiene personas en teletrabajo en los términos del artículo
                    330-A de la Ley Federal del Trabajo, y la NOM-037-STPS-2023
                    no le aplica mientras eso no cambie.
                </CertificateSheet>
            </div>
        </>
    );
}
