import { Head, router, usePage } from '@inertiajs/react';
import { MailCheck } from 'lucide-react';
import { useState } from 'react';
import StatusMessage from '@/components/humetria/status-message';
import CareersShell from '@/components/recruitment/careers-shell';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

/** A personal link that still works: «Ver mi postulación» spends it (opening it does not, so a mail filter cannot use it up). */
export default function CandidateLink({ company }: { company: string }) {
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
        <CareersShell company={company}>
            <Head title="Su postulación" />
            <div className="flex flex-1 items-center justify-center px-4 py-10">
                <StatusMessage
                    icon={MailCheck}
                    title="Su enlace está listo"
                    actions={
                        <Button
                            className="h-12 text-base font-semibold"
                            disabled={working}
                            onClick={open}
                        >
                            {working && <Spinner />}
                            Ver mi postulación
                        </Button>
                    }
                >
                    Toque «Ver mi postulación» para entrar. El enlace sirve una
                    sola vez.
                </StatusMessage>
            </div>
        </CareersShell>
    );
}
