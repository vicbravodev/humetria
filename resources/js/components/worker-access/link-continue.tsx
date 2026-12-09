import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { MailCheck } from 'lucide-react';
import LinkFirstUse from '@/components/worker-access/link-first-use';
import WorkerFrame from '@/components/worker-frame';
import StateMessage from '@/components/worker-access/state-message';
import { Button } from '@/components/ui/button';

/** A one-time link that still works: «Continuar» spends it (opening it does not, so a mail filter cannot use it up). */
export default function LinkContinue({
    company,
    firstUse,
    firstStep,
    appCode,
    appQr,
}: {
    company: string;
    firstUse: boolean;
    firstStep: 'attendance' | 'onboarding';
    appCode: string | null;
    appQr: string | null;
}) {
    const { url } = usePage();
    const [working, setWorking] = useState(false);
    const open = () =>
        router.post(
            url,
            {},
            {
                onStart: () => setWorking(true),
                onFinish: () => setWorking(false),
            },
        );

    return (
        <WorkerFrame
            company={company}
            centered={!firstUse}
            actions={
                <Button
                    loading={working}
                    className="h-14 w-full text-lead font-semibold [&>[data-slot=button-spinner]>svg]:size-6"
                    onClick={open}
                >
                    Continuar
                </Button>
            }
        >
            {firstUse ? (
                <LinkFirstUse
                    firstStep={firstStep}
                    appCode={appCode}
                    appQr={appQr}
                />
            ) : (
                <StateMessage icon={MailCheck} title="Su enlace está listo">
                    Toque «Continuar» para entrar. El enlace sirve una sola vez.
                </StateMessage>
            )}
        </WorkerFrame>
    );
}
