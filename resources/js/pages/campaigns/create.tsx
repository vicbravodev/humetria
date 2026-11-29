import { Head, setLayoutProps } from '@inertiajs/react';
import { useState } from 'react';
import EvaluationCenterStep from '@/components/campaigns/evaluation-center-step';
import EvaluationGuidesStep from '@/components/campaigns/evaluation-guides-step';
import EvaluationSteps from '@/components/campaigns/evaluation-steps';
import PageHeader from '@/components/humetria/page-header';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { create, index } from '@/routes/tenant/campaigns';
import type { WorkCenterEvaluation } from '@/types';

/**
 * A new NOM-035 evaluation (pantalla NOM035-Nueva): the work center, then its guides and who answers Guía III. It
 * creates a draft; the date and the sending are its third step, on the draft. From a work center's card it opens at
 * the second step.
 */
export default function Create({
    workCenter,
    minGroup,
}: {
    workCenter: WorkCenterEvaluation | null;
    minGroup: number;
}) {
    const tenantSlug = useTenantSlug();
    const [center, setCenter] = useState(workCenter);
    const [step, setStep] = useState(workCenter === null ? 1 : 2);
    setLayoutProps({
        breadcrumbs: [
            { title: 'NOM-035', href: index(tenantSlug) },
            { title: 'Nueva evaluación', href: create(tenantSlug) },
        ],
    });

    return (
        <>
            <Head title="Nueva evaluación" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    title="Nueva evaluación"
                    description="Se prepara como borrador. Nadie recibe nada hasta que la lances."
                />
                <div className="w-full max-w-[880px] card p-0">
                    <div className="border-b px-6 pt-6 pb-4">
                        <EvaluationSteps current={step} />
                    </div>
                    {step === 2 && center !== null ? (
                        <EvaluationGuidesStep
                            center={center}
                            minGroup={minGroup}
                            onBack={() => setStep(1)}
                        />
                    ) : (
                        <EvaluationCenterStep
                            chosen={center}
                            onNext={(chosen) => {
                                setCenter(chosen);
                                setStep(2);
                            }}
                        />
                    )}
                </div>
            </div>
        </>
    );
}
