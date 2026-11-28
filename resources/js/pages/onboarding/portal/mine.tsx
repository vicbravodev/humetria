import { Head } from '@inertiajs/react';
import PersonHeading from '@/components/humetria/person-heading';
import ProgressBar from '@/components/humetria/progress-bar';
import PortalDataForm from '@/components/onboarding/portal-data-form';
import PortalDocuments from '@/components/onboarding/portal-documents';
import WorkerFrame from '@/components/worker-access/worker-frame';
import { describeDate } from '@/lib/calendar-date';
import { owedText } from '@/lib/hiring/my-onboarding';
import { home } from '@/routes/worker';
import type { MyOnboardingProps } from '@/types';

/**
 * «Mi ingreso» in the person's portal, in usted (artboard mi-ingreso): their documents, each sent from the phone as soon as
 * it is chosen, then their data for the contract and their beneficiaries, saved together.
 */
export default function MyOnboarding(props: MyOnboardingProps) {
    const { slug, company, startsOn, center, progress, documents, contract } =
        props;
    const owed = documents.filter(
        (document) =>
            document.status === 'pending' || document.status === 'rejected',
    ).length;
    const day = startsOn === null ? undefined : describeDate(startsOn);
    const entry =
        day === undefined
            ? ''
            : `Entra el ${day}${center === null ? '' : ` a ${center}`}. `;

    return (
        <WorkerFrame company={company} back={home.url(slug)}>
            <Head title="Mi ingreso" />
            <PersonHeading title="Mi ingreso">
                {entry}
                {owedText(
                    owed,
                    contract.maritalStatus === null,
                    contract.beneficiaries.length === 0,
                )}
            </PersonHeading>
            <div className="flex flex-col gap-2 card p-4">
                <span className="font-semibold tabular-nums">
                    {progress.ready} de {progress.total} documentos listos
                </span>
                <ProgressBar
                    value={progress.ready}
                    max={progress.total}
                    label="Documentos listos"
                />
            </div>
            <PortalDocuments slug={slug} documents={documents} />
            <PortalDataForm
                slug={slug}
                data={{ identity: props.identity, contract }}
                maritalStatuses={props.maritalStatuses}
            />
        </WorkerFrame>
    );
}
