import { Head, setLayoutProps } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import PageHeader from '@/components/humetria/page-header';
import PrintButton from '@/components/humetria/print-button';
import ContractActa from '@/components/onboarding/contract-acta';
import ContractMissing from '@/components/onboarding/contract-missing';
import ContractRequestButton from '@/components/onboarding/contract-request-button';
import ContractSheet from '@/components/onboarding/contract-sheet';
import ContractTermsSheet from '@/components/onboarding/contract-terms-sheet';
import { Badge } from '@/components/ui/badge';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { acknowledgementText } from '@/lib/hiring/contract-acknowledgement';
import { onboardingTrail } from '@/lib/hiring/onboarding-trail';
import { index } from '@/routes/tenant/onboarding';
import { show } from '@/routes/tenant/onboarding/files';
import type { ContractPrintProps } from '@/types';

/**
 * «Contrato» (artboards contrato and estado-contrato-bloqueado): a person's contract of art. 25 LFT, printed with the
 * browser on the company's letterhead and signed on paper. While a fraction is missing it does not print: the page says
 * which one and lists the ten.
 */
export default function ContractPrint(props: ContractPrintProps) {
    const { fileId, person, contract } = props;
    const tenantSlug = useTenantSlug();
    const missing = contract.missing;
    const owed = contract.fractions.filter(
        (fraction) => fraction.missing !== null,
    ).length;

    setLayoutProps({
        breadcrumbs: onboardingTrail(
            { title: 'Ingresos', href: index.url(tenantSlug) },
            {
                title: person,
                href: show.url({ tenant: tenantSlug, file: fileId }),
            },
            'Contrato',
        ),
    });

    return (
        <>
            <Head title={`Contrato de ${person}`} />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8 print:p-0">
                <div className="flex w-full max-w-[880px] flex-col gap-8 print:max-w-none">
                    <div className="flex flex-col gap-3 print:hidden">
                        <PageHeader
                            caption={`Ingreso · ${person}`}
                            title="Contrato individual de trabajo"
                            facts={[
                                {
                                    icon: KeyRound,
                                    text: acknowledgementText(
                                        props.acknowledgement,
                                    ),
                                },
                            ]}
                            status={
                                missing === null ? (
                                    <Badge variant="success">
                                        Listo para imprimir
                                    </Badge>
                                ) : (
                                    <Badge variant="warning">
                                        {owed === 1
                                            ? 'Falta 1 fracción'
                                            : `Faltan ${owed} fracciones`}
                                    </Badge>
                                )
                            }
                            description={
                                missing === null
                                    ? 'Se llena con la oferta aceptada y los datos que capturó la persona. Se imprime y se firma en papel.'
                                    : 'El contrato se imprime cuando tiene las diez fracciones del artículo 25.'
                            }
                        >
                            <ContractTermsSheet
                                fileId={fileId}
                                terms={props.terms}
                                contractTypes={props.contractTypes}
                                salaryUnits={props.salaryUnits}
                            />
                            {props.requestUrl !== null && (
                                <ContractRequestButton url={props.requestUrl} />
                            )}
                            {missing === null && (
                                <PrintButton
                                    label="Imprimir contrato"
                                    href={props.printUrl}
                                />
                            )}
                        </PageHeader>
                        {props.acta !== null && (
                            <ContractActa acta={props.acta} />
                        )}
                    </div>
                    {missing === null ? (
                        <ContractSheet
                            contract={contract}
                            worker={person}
                            issuedOn={props.issuedOn}
                        />
                    ) : (
                        <ContractMissing
                            missing={missing}
                            fractions={contract.fractions}
                        />
                    )}
                </div>
            </div>
        </>
    );
}
