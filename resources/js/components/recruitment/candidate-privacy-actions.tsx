import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import type { CandidateStatusProps } from '@/types';

/** «Sus datos y su decisión»: ask for a copy of their data (ARCO) and oppose the review of the CV with AI. */
export default function CandidatePrivacyActions({
    dataRequests,
    opposesAi,
    dataRequestDays,
    urls,
}: Pick<
    CandidateStatusProps,
    'dataRequests' | 'opposesAi' | 'dataRequestDays' | 'urls'
>) {
    const dataRequest = dataRequests.access;
    // One send at a time: a double tap files one request.
    const [sending, setSending] = useState(false);
    const send = (url: string) =>
        router.post(
            url,
            {},
            {
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
            },
        );

    return (
        <section aria-labelledby="data" className="flex flex-col gap-3">
            <h2 id="data" className="text-h3">
                Sus datos y su decisión
            </h2>
            <p>
                Puede pedir una copia de sus datos u oponerse a que se revise su
                CV con inteligencia artificial. La empresa responde en{' '}
                {dataRequestDays} días.
            </p>
            <div className="flex flex-col gap-2.5">
                {dataRequest === null ? (
                    <Button
                        variant="outline"
                        className="h-12 w-full text-base"
                        disabled={sending}
                        onClick={() => send(urls.data)}
                    >
                        Pedir mis datos
                    </Button>
                ) : (
                    <p
                        role="status"
                        className="text-base text-muted-foreground"
                    >
                        Pidió sus datos el {dataRequest.receivedOn}. La empresa
                        responde a más tardar el {dataRequest.dueOn}.
                    </p>
                )}
                {opposesAi ? (
                    <p
                        role="status"
                        className="text-base text-muted-foreground"
                    >
                        Se opuso a la revisión con IA: una persona revisa su CV.
                    </p>
                ) : (
                    <Button
                        variant="outline"
                        className="h-12 w-full text-base"
                        disabled={sending}
                        onClick={() => send(urls.ai)}
                    >
                        Me opongo a la revisión con IA
                    </Button>
                )}
            </div>
        </section>
    );
}
