import { useState } from 'react';
import FlowNav from '@/components/humetria/flow-nav';
import FlowProgress from '@/components/humetria/flow-progress';
import ProgressBar from '@/components/humetria/progress-bar';
import PortalContract from '@/components/onboarding/portal-contract';
import PortalDataForm from '@/components/onboarding/portal-data-form';
import PortalDocuments from '@/components/onboarding/portal-documents';
import PortalStepList from '@/components/onboarding/portal-step-list';
import { useMyOnboardingForm } from '@/hooks/use-my-onboarding-form';
import { firstOpenStep, myOnboardingSteps } from '@/lib/hiring/my-onboarding';
import type { MyOnboardingProps } from '@/types';

/**
 * «Mi ingreso» one step at a time (documents, data, beneficiaries, contract), opening on the first one still pending: the
 * list (from a wider screen) says how each stands and opens any of them; «Anterior» goes back, «Siguiente» moves on from
 * the documents, and the data and the beneficiaries, which share one form, move on with «Guardar y seguir» once saved.
 * Nothing moves on by itself.
 */
export default function PortalOnboardingSteps({
    page,
    owed,
}: {
    page: MyOnboardingProps;
    /** Documents still to hand in, or sent back. */
    owed: number;
}) {
    const { slug, progress, contract, contractSheet } = page;
    const steps = myOnboardingSteps({
        owed,
        data: contract.maritalStatus !== null,
        beneficiaries: contract.beneficiaries.length > 0,
        contract: contractSheet,
    });
    const [current, setCurrent] = useState(() => firstOpenStep(steps));
    // Without a CURP on file, the field starts with the one read from the PDF they handed in: they check it and save it.
    const form = useMyOnboardingForm(
        slug,
        { ...page.identity, curp: page.identity.curp ?? page.curpFromPdf },
        contract,
    );
    const go = (index: number) => {
        setCurrent(index);
        document.getElementById('my-step')?.scrollIntoView({ block: 'start' });
    };
    // What came back wrong opens its step: the beneficiaries', or the data's.
    const onError = (errors: Record<string, string>) =>
        go(
            Object.keys(errors).every((key) => key.startsWith('beneficiaries'))
                ? 2
                : 1,
        );
    const key = steps[current]?.key ?? 'documents';
    const formStep = key === 'data' || key === 'beneficiaries';

    return (
        <>
            {/* On a phone «Paso N de 4» alone says where the person is; the list waits for a wider screen. */}
            <div className="hidden sm:block">
                <PortalStepList steps={steps} current={current} onOpen={go} />
            </div>
            <div id="my-step" className="flex scroll-mt-20 flex-col gap-6">
                <FlowProgress
                    label={`Paso ${current + 1} de ${steps.length}`}
                    left={null}
                    value={current + 1}
                    max={steps.length}
                />
                {key === 'documents' && (
                    <>
                        <div className="flex flex-col gap-2 card p-4">
                            <span className="font-semibold tabular-nums">
                                {progress.ready} de {progress.total} documentos
                                listos
                            </span>
                            <ProgressBar
                                value={progress.ready}
                                max={progress.total}
                                label="Documentos listos"
                            />
                        </div>
                        <PortalDocuments
                            slug={slug}
                            documents={page.documents}
                        />
                    </>
                )}
                {(key === 'data' || key === 'beneficiaries') && (
                    <PortalDataForm
                        part={key}
                        data={form}
                        maritalStatuses={page.maritalStatuses}
                        curpFromPdf={page.curpFromPdf}
                        onError={onError}
                        onSaved={() => go(current + 1)}
                    />
                )}
                {key === 'contract' && <PortalContract sheet={contractSheet} />}
                <FlowNav
                    first={current === 0}
                    // A step with a form moves on with its own «Guardar y seguir»: no second primary.
                    last={current === steps.length - 1 || formStep}
                    note="Puede volver a cualquier paso"
                    onBack={() => go(current - 1)}
                    onNext={() => go(current + 1)}
                />
            </div>
        </>
    );
}
