import { useState } from 'react';
import CandidateEraseDialog from '@/components/recruitment/candidate-erase-dialog';
import CandidateRequestButton from '@/components/recruitment/candidate-request-button';
import CandidateRequestDialog from '@/components/recruitment/candidate-request-dialog';
import { Button } from '@/components/ui/button';
import type { WordedRequestKind } from '@/hooks/use-candidate-data-request';
import { useSingleSend } from '@/hooks/use-single-send';
import type { CandidateStatusProps } from '@/types';

type Props = Pick<
    CandidateStatusProps,
    | 'dataRequests'
    | 'opposesAi'
    | 'dataRequestDays'
    | 'urls'
    | 'talentPoolLeftOn'
>;

/**
 * «Sus datos y su decisión» (C-09): a copy of their data, a correction, an erasure, an opposition to their use and to the
 * review of the CV with AI. A request on its way shows instead of its button until its answer reaches them.
 */
export default function CandidatePrivacyActions({
    dataRequests,
    opposesAi,
    dataRequestDays,
    urls,
    talentPoolLeftOn,
}: Props) {
    const { sending, send } = useSingleSend();
    const [writing, setWriting] = useState<WordedRequestKind | null>(null);
    const [erasing, setErasing] = useState(false);

    return (
        <section aria-labelledby="data" className="flex flex-col gap-3">
            <h2 id="data" className="text-h3">
                Sus datos y su decisión
            </h2>
            <p>
                Puede pedir una copia de sus datos, corregirlos, pedir que los
                borremos u oponerse a su uso. La empresa responde en{' '}
                {dataRequestDays} días.
            </p>
            <div className="grid gap-2.5 md:grid-cols-2">
                {talentPoolLeftOn !== null && (
                    <p
                        role="status"
                        className="text-base text-muted-foreground md:col-span-2"
                    >
                        Salió de la bolsa de talento el {talentPoolLeftOn}.
                    </p>
                )}
                <CandidateRequestButton
                    kind="access"
                    filed={dataRequests.access}
                    disabled={sending}
                    onClick={() => send(urls.data)}
                >
                    Pedir mis datos
                </CandidateRequestButton>
                <CandidateRequestButton
                    kind="rectification"
                    filed={dataRequests.rectification}
                    disabled={sending}
                    onClick={() => setWriting('rectification')}
                >
                    Corregir mis datos
                </CandidateRequestButton>
                <CandidateRequestButton
                    kind="opposition"
                    filed={dataRequests.opposition}
                    disabled={sending}
                    onClick={() => setWriting('opposition')}
                >
                    Oponerme al uso de mis datos
                </CandidateRequestButton>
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
                <CandidateRequestButton
                    kind="cancellation"
                    filed={dataRequests.cancellation}
                    disabled={sending}
                    onClick={() => setErasing(true)}
                >
                    Borrar mis datos
                </CandidateRequestButton>
            </div>
            {writing !== null && (
                <CandidateRequestDialog
                    kind={writing}
                    url={urls.data}
                    days={dataRequestDays}
                    onClose={() => setWriting(null)}
                />
            )}
            <CandidateEraseDialog
                open={erasing}
                days={dataRequestDays}
                onOpenChange={setErasing}
                onConfirm={() => send(urls.data, { type: 'cancellation' })}
            />
        </section>
    );
}
