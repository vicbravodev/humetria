import { useState } from 'react';
import PageHeader from '@/components/humetria/page-header';
import SignSteps from '@/components/humetria/sign-steps';
import AccountKeyNeeded from '@/components/signatures/account-key-needed';
import DocumentSheet from '@/components/signatures/document-sheet';
import SignForm from '@/components/signatures/sign-form';
import SignedSummary from '@/components/signatures/signed-summary';
import type { PanelSignProps } from '@/types';

const STEPS = ['Lee el documento', 'Traza tu firma', 'Confirma con tu llave'];

/**
 * Signing in the panel: the steps, the document in full, then the pad and the confirmation with the account's passkey (or
 * where to create one). Signed, the acta's summary.
 */
export default function PanelSignScreen({
    document,
    signed,
    hasKey,
    securityUrl,
    urls,
}: PanelSignProps) {
    const [step, setStep] = useState(1);

    if (signed !== null) {
        return (
            <div className="mx-auto w-full max-w-md px-4 py-10">
                <SignedSummary
                    signed={signed}
                    lead="Tu firma quedó registrada en su acta."
                    actaLabel="Ver el acta"
                    backLabel="Volver"
                />
            </div>
        );
    }

    return (
        <div className="flex w-full max-w-[880px] flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
            <PageHeader
                title="Firmar documento"
                description="Lee el texto completo: es el que queda en el acta de tu firma."
            />
            {document !== null && (
                <>
                    <SignSteps steps={STEPS} current={hasKey ? step : 0} />
                    <DocumentSheet document={document} />
                    {hasKey ? (
                        <SignForm
                            withStroke={document.withStroke}
                            urls={urls}
                            voice="tu"
                            onStep={setStep}
                        />
                    ) : (
                        <AccountKeyNeeded securityUrl={securityUrl} />
                    )}
                </>
            )}
        </div>
    );
}
