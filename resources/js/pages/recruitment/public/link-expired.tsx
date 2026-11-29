import { Head } from '@inertiajs/react';
import { Clock } from 'lucide-react';
import StatusMessage from '@/components/humetria/status-message';
import CandidateLinkRequest from '@/components/recruitment/candidate-link-request';
import CareersShell from '@/components/recruitment/careers-shell';
import type { CandidateLinkExpiredProps } from '@/types';

/** A personal link or an hour that no longer opens anything (board enlace-vencido): one screen whatever the cause. */
export default function CandidateLinkExpired({
    company,
    requestUrl,
}: CandidateLinkExpiredProps) {
    return (
        <CareersShell company={company}>
            <Head title="Enlace vencido" />
            <div className="flex flex-1 items-center justify-center px-4 py-10">
                <div className="flex w-full max-w-[560px] justify-center">
                    <StatusMessage
                        icon={Clock}
                        caption="Enlace vencido"
                        title="Este enlace ya no funciona"
                        actions={<CandidateLinkRequest url={requestUrl} />}
                    >
                        Por seguridad, cada enlace para ver su postulación sirve
                        por poco tiempo. Escriba el correo con el que se postuló
                        y le mandamos uno nuevo.
                    </StatusMessage>
                </div>
            </div>
        </CareersShell>
    );
}
