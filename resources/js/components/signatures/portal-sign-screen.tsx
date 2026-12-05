import { Head } from '@inertiajs/react';
import { useState } from 'react';
import WorkerFrame from '@/components/worker-frame';
import SignSteps from '@/components/humetria/sign-steps';
import DocumentSheet from '@/components/signatures/document-sheet';
import SignForm from '@/components/signatures/sign-form';
import SignedSummary from '@/components/signatures/signed-summary';
import WorkerKeyNeeded from '@/components/signatures/worker-key-needed';
import type { PortalSignProps } from '@/types';

const STEPS = ['Lea el documento', 'Trace su firma', 'Confirme con su llave'];

/**
 * Signing in the person's pages, in their company's frame: the steps, the document in full, then the pad and the
 * confirmation with their key (or, without one, how to create it). Signed, the acta's summary.
 */
export default function PortalSignScreen({
    company,
    document,
    signed,
    returnUrl,
    hasKey,
    unsignedUrl,
    keyUrl,
    urls,
}: PortalSignProps) {
    const [step, setStep] = useState(1);

    if (signed !== null) {
        return (
            <WorkerFrame company={company} centered>
                <Head title="Firmado" />
                <SignedSummary
                    signed={signed}
                    lead="Su firma quedó registrada en su acta."
                    actaLabel="Ver mi acta"
                    backLabel="Volver"
                />
            </WorkerFrame>
        );
    }

    return (
        <WorkerFrame company={company} back={returnUrl}>
            <Head title="Firmar documento" />
            <h1 className="text-h1">Firmar documento</h1>
            <p className="text-muted-foreground">
                Lea el texto completo: es el que queda en el acta de su firma.
            </p>
            {document !== null && (
                <>
                    <SignSteps steps={STEPS} current={hasKey ? step : 0} />
                    <DocumentSheet document={document} />
                    {hasKey ? (
                        <SignForm
                            withStroke={document.withStroke}
                            urls={urls}
                            voice="usted"
                            onStep={setStep}
                        />
                    ) : (
                        <WorkerKeyNeeded
                            keyUrl={keyUrl}
                            unsignedUrl={unsignedUrl}
                        />
                    )}
                </>
            )}
        </WorkerFrame>
    );
}
