import { Head, setLayoutProps } from '@inertiajs/react';
import Notice from '@/components/humetria/notice';
import PageHeader from '@/components/humetria/page-header';
import PrintButton from '@/components/humetria/print-button';
import ContractDocument from '@/components/onboarding/contract-document';
import ContractFractions from '@/components/onboarding/contract-fractions';
import ContractTermsSheet from '@/components/onboarding/contract-terms-sheet';
import PrintLetterhead from '@/components/print-letterhead';
import { Badge } from '@/components/ui/badge';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { shortDate } from '@/lib/calendar-date';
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
            <div className="flex w-full flex-col px-4 py-6 md:px-10 md:pt-8 md:pb-16 print:p-0">
                <div className="flex w-full max-w-[880px] flex-col gap-8 print:max-w-none">
                    <div className="print:hidden">
                        <PageHeader
                            caption={`Ingreso · ${person}`}
                            title="Contrato individual de trabajo"
                            status={
                                missing === null ? (
                                    <Badge variant="success">
                                        Listo para imprimir
                                    </Badge>
                                ) : (
                                    <Badge variant="warning">
                                        Falta un dato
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
                            {missing === null && (
                                <PrintButton label="Imprimir contrato" />
                            )}
                        </PageHeader>
                    </div>
                    {missing === null ? (
                        <>
                            <div className="print:hidden">
                                <Notice>
                                    <strong>
                                        La firma en papel es la que vale ante la
                                        autoridad laboral.
                                    </strong>{' '}
                                    El acuse con su llave en el portal solo
                                    confirma que recibió y leyó su contrato.
                                    Este aviso no se imprime.
                                </Notice>
                            </div>
                            <article
                                aria-label="Hoja del contrato"
                                className="flex w-full max-w-[816px] flex-col gap-5 rounded-sm border bg-card px-6 py-10 leading-relaxed [page:dossier] md:px-18 md:pt-14 md:pb-18 print:max-w-none print:border-0 print:p-0"
                            >
                                <PrintLetterhead
                                    center={contract.center ?? ''}
                                    issued={shortDate(props.issuedOn)}
                                />
                                <ContractDocument
                                    contract={contract}
                                    worker={person}
                                    signatures
                                />
                            </article>
                        </>
                    ) : (
                        <>
                            <Notice>
                                <strong>
                                    Falta la fracción {missing.number}:{' '}
                                    {missing.text}.
                                </strong>{' '}
                                Sin eso no se puede imprimir.{' '}
                                {missing.byPerson
                                    ? 'La persona lo captura en «Mi ingreso».'
                                    : 'Escríbelo en «Completar contrato».'}
                            </Notice>
                            <ContractFractions fractions={contract.fractions} />
                        </>
                    )}
                </div>
            </div>
        </>
    );
}
