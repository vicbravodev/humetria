import { FileText, Hand, PencilLine, Trash2 } from 'lucide-react';
import { useState } from 'react';
import CandidateAiRow from '@/components/recruitment/candidate-ai-row';
import CandidateEraseDialog from '@/components/recruitment/candidate-erase-dialog';
import CandidatePoolLeftRow from '@/components/recruitment/candidate-pool-left-row';
import CandidateRequestButton from '@/components/recruitment/candidate-request-button';
import CandidateRequestDialog from '@/components/recruitment/candidate-request-dialog';
import CandidateWhatsAppConsent from '@/components/recruitment/candidate-whatsapp-consent';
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
    | 'whatsApp'
>;

/**
 * «Sus datos y su decisión» (C-09): each right as a row of one card, with its button, or what became of it while its
 * request is on its way: a copy, a correction, an opposition to their use, the review of the CV with AI and an erasure.
 */
export default function CandidatePrivacyActions({
    dataRequests,
    opposesAi,
    dataRequestDays,
    urls,
    talentPoolLeftOn,
    whatsApp,
}: Props) {
    const { sending, send } = useSingleSend();
    const [writing, setWriting] = useState<WordedRequestKind | null>(null);
    const [erasing, setErasing] = useState(false);

    return (
        <section aria-labelledby="data" className="flex flex-col gap-3">
            <h2 id="data" className="text-h3">
                Sus datos y su decisión
            </h2>
            <p className="text-base text-muted-foreground">
                Son sus derechos sobre sus datos personales. La empresa responde
                en {dataRequestDays} días.
            </p>
            <div className="flex flex-col gap-7 card p-6 [&>section:first-child]:border-t-0 [&>section:first-child]:pt-0">
                <CandidateRequestButton
                    kind="access"
                    icon={FileText}
                    title="Una copia de mis datos"
                    description="Le mandamos un enlace para descargar todo lo que la empresa guarda de usted: su CV, sus respuestas y sus evaluaciones."
                    filed={dataRequests.access}
                    disabled={sending}
                    onClick={() => send(urls.data)}
                >
                    Pedir mis datos
                </CandidateRequestButton>
                <CandidateRequestButton
                    kind="rectification"
                    icon={PencilLine}
                    title="Corregir mis datos"
                    description="Si un dato está mal, díganos cuál y cuál es el correcto."
                    filed={dataRequests.rectification}
                    disabled={sending}
                    onClick={() => setWriting('rectification')}
                >
                    Corregir mis datos
                </CandidateRequestButton>
                <CandidateRequestButton
                    kind="opposition"
                    icon={Hand}
                    title="Oponerme al uso de mis datos"
                    description="Díganos para qué no quiere que usemos sus datos."
                    filed={dataRequests.opposition}
                    disabled={sending}
                    onClick={() => setWriting('opposition')}
                >
                    Oponerme
                </CandidateRequestButton>
                <CandidateAiRow
                    opposesAi={opposesAi}
                    disabled={sending}
                    onOppose={() => send(urls.ai)}
                />
                <CandidateWhatsAppConsent
                    whatsApp={whatsApp}
                    disabled={sending}
                    onChoose={(given) =>
                        send(whatsApp.url, {
                            consent_whatsapp: given ? '1' : '0',
                        })
                    }
                />
                {talentPoolLeftOn !== null && (
                    <CandidatePoolLeftRow leftOn={talentPoolLeftOn} />
                )}
                <CandidateRequestButton
                    kind="cancellation"
                    icon={Trash2}
                    title="Borrar mis datos"
                    description="La empresa deja de usarlos, retira sus postulaciones en proceso y los borra al terminar el plazo de bloqueo."
                    filed={dataRequests.cancellation}
                    disabled={sending}
                    onClick={() => setErasing(true)}
                >
                    Pedir que los borren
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
