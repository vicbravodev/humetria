import { router } from '@inertiajs/react';
import { ShieldAlert } from 'lucide-react';
import { useState } from 'react';
import WorkerFrame from '@/components/worker-access/worker-frame';
import StateMessage from '@/components/worker-access/state-message';
import { Button } from '@/components/ui/button';

/** «No fui yo» (CUJ 6): what confirming does, before it does it. */
export default function NotMeConfirm({
    company,
    label,
    confirmUrl,
}: {
    company: string;
    label: string;
    confirmUrl: string;
}) {
    const [working, setWorking] = useState(false);
    const confirm = () =>
        router.post(
            confirmUrl,
            {},
            {
                onStart: () => setWorking(true),
                onFinish: () => setWorking(false),
            },
        );

    return (
        <WorkerFrame
            company={company}
            centered
            actions={
                <Button
                    loading={working}
                    variant="destructive"
                    className="h-14 w-full text-lg font-semibold [&>[data-slot=button-spinner]>svg]:size-6"
                    onClick={confirm}
                >
                    Anular esa llave
                </Button>
            }
        >
            <StateMessage
                icon={ShieldAlert}
                tone="warning"
                title={`¿No creó usted la llave «${label}»?`}
            >
                Al anularla se cierran todas sus sesiones y avisamos a Recursos
                Humanos. Para volver a entrar, pídales un enlace nuevo.
            </StateMessage>
        </WorkerFrame>
    );
}
