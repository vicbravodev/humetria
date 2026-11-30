import SurveyArc from '@/components/engagement/survey/survey-arc';
import { Button } from '@/components/ui/button';
import { percentLabel } from '@/lib/chart';
import { focusOnMount } from '@/lib/focus';
import type { Tally } from '@/lib/engagement/survey-flow';
import Notice from '@/components/humetria/notice';

/**
 * The step before sending (board «Pulso: paso de envío»), centered: the arch with how many questions were answered, that
 * the answers cannot change once sent, that the system does not keep who answered what, and the way back to a question
 * left blank. It only counts: no answer is shown here, and nothing is sent until «Enviar mis respuestas».
 */
export default function ReadyToSend({
    tally,
    onReview,
}: {
    tally: Tally;
    onReview: () => void;
}) {
    const { answered, total } = tally;

    return (
        <section className="flex flex-1 flex-col items-center justify-center gap-4 py-6 text-center">
            <SurveyArc
                value={answered}
                max={total}
                label={`${answered} de ${total} preguntas contestadas`}
            >
                <span className="text-kpi leading-none tabular-nums">
                    {percentLabel(answered, total)}
                </span>
                <span className="text-base font-medium text-muted-foreground">
                    {answered} de {total}
                </span>
            </SurveyArc>
            <h1
                ref={focusOnMount}
                tabIndex={-1}
                className="text-title-portal focus:outline-none"
            >
                Listo para enviar
            </h1>
            <p className="max-w-xs text-lead text-muted-foreground">
                Contestó {answered} de {total} preguntas. Cuando envíe sus
                respuestas ya no podrá cambiarlas.
            </p>
            <Notice
                tone="confidential"
                size="portal"
                className="max-w-xs text-left"
            >
                El sistema no guarda quién contestó qué.
            </Notice>
            {tally.firstOmitted !== null && (
                <Button
                    variant="link"
                    className="min-h-11 text-base font-medium underline underline-offset-[3px]"
                    onClick={onReview}
                >
                    Revisar la pregunta que omití
                </Button>
            )}
        </section>
    );
}
