import { Head } from '@inertiajs/react';
import PersonHeading from '@/components/humetria/person-heading';
import PortalOnboardingSteps from '@/components/onboarding/portal-onboarding-steps';
import WorkerFrame from '@/components/worker-access/worker-frame';
import { firstDayText } from '@/lib/hiring/onboarding-files';
import { owedText } from '@/lib/hiring/my-onboarding';
import { home } from '@/routes/worker';
import type { MyOnboardingProps } from '@/types';

/**
 * «Mi ingreso» in the person's portal, in usted (artboard mi-ingreso), one step at a time: their documents, each sent from
 * the phone as soon as it is chosen, their data for the contract, their beneficiaries, and last their contract to read and
 * acknowledge with their key.
 */
export default function MyOnboarding(props: MyOnboardingProps) {
    const { slug, company, center, documents, contract, contractSheet } = props;
    const owed = documents.filter(
        (document) =>
            document.status === 'pending' || document.status === 'rejected',
    ).length;
    const day = firstDayText(props, 'person');
    const entry =
        day === null
            ? ''
            : `${day}${center === null || props.move ? '' : ` a ${center}`}. `;

    return (
        <WorkerFrame company={company} back={home.url(slug)}>
            <Head title="Mi ingreso" />
            <PersonHeading title="Mi ingreso">
                {entry}
                {owedText(owed, {
                    data: contract.maritalStatus === null,
                    beneficiaries: contract.beneficiaries.length === 0,
                    acknowledgement:
                        contractSheet.printable && !contractSheet.acknowledged,
                })}
            </PersonHeading>
            <PortalOnboardingSteps page={props} owed={owed} />
        </WorkerFrame>
    );
}
