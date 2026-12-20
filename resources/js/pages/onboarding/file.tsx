import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { Briefcase, Building2, CalendarDays, FileText } from 'lucide-react';
import Notice from '@/components/humetria/notice';
import PageHeader from '@/components/humetria/page-header';
import DocumentTable from '@/components/onboarding/document-table';
import FileProgress from '@/components/onboarding/file-progress';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { FILE_STATUS, firstDayText } from '@/lib/hiring/onboarding-files';
import { onboardingTrail } from '@/lib/hiring/onboarding-trail';
import { index } from '@/routes/tenant/onboarding';
import type {
    CurpReading,
    OnboardingDocumentRow,
    OnboardingFileHeader,
    OnboardingFirstDay,
    PageFact,
} from '@/types';

/** «Expediente»: one person's onboarding, its progress and each document with its review. */
export default function OnboardingFile({
    file,
    documents,
    canReview,
    genderDisputed,
    contractUrl,
    curpReading,
}: {
    file: OnboardingFileHeader & OnboardingFirstDay;
    documents: OnboardingDocumentRow[];
    canReview: boolean;
    /** The person said the gender their CURP gives is wrong. */
    genderDisputed: boolean;
    /** The contract of art. 25, for whoever reviews the documents; null otherwise. */
    contractUrl: string | null;
    /** What the PDF of the «CURP» document says, for whoever reviews the documents; null otherwise. */
    curpReading: CurpReading | null;
}) {
    const tenantSlug = useTenantSlug();
    const status = FILE_STATUS[file.status];
    const starts = firstDayText(file, 'rh');
    const facts: PageFact[] = [
        ...(file.person.jobTitle === ''
            ? []
            : [{ icon: Briefcase, text: file.person.jobTitle }]),
        ...(file.person.center === null
            ? []
            : [{ icon: Building2, text: file.person.center }]),
        ...(starts === null ? [] : [{ icon: CalendarDays, text: starts }]),
    ];

    setLayoutProps({
        breadcrumbs: onboardingTrail(
            { title: 'Ingresos', href: index.url(tenantSlug) },
            file.person.name,
        ),
    });

    return (
        <>
            <Head title={`Expediente de ${file.person.name}`} />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <div className="flex w-full max-w-[960px] flex-col gap-8">
                    <PageHeader
                        caption="Expediente de ingreso"
                        title={file.person.name}
                        status={
                            file.progress.toReview > 0 ? (
                                <Badge variant="warning">
                                    {file.progress.toReview} por revisar
                                </Badge>
                            ) : (
                                <Badge variant={status.variant}>
                                    {status.label}
                                </Badge>
                            )
                        }
                        facts={facts}
                    >
                        {contractUrl !== null && (
                            <Button variant="outline" asChild>
                                <Link href={contractUrl}>
                                    <FileText aria-hidden="true" />
                                    Ver contrato
                                </Link>
                            </Button>
                        )}
                    </PageHeader>
                    {genderDisputed && (
                        <Notice>
                            <strong>
                                {file.person.name} dice que el sexo que da su
                                CURP no es correcto.
                            </strong>{' '}
                            Corrígelo con la persona en Empleados.
                        </Notice>
                    )}
                    <FileProgress progress={file.progress} />
                    <section
                        aria-labelledby="documents"
                        className="flex flex-col gap-3"
                    >
                        <h2 id="documents" className="text-h3">
                            Documentos
                        </h2>
                        <DocumentTable
                            documents={documents}
                            person={file.person.name}
                            canReview={canReview}
                            curpReading={curpReading}
                        />
                        <p className="max-w-[620px] text-sm text-muted-foreground">
                            El catálogo nunca pide certificado de no embarazo ni
                            prueba de VIH (LFT, art. 133, fr. XIV). Abrir un
                            documento queda en la bitácora.
                        </p>
                    </section>
                </div>
            </div>
        </>
    );
}
