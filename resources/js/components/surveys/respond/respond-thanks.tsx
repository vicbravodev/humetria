import { CircleCheck } from 'lucide-react';
import ToneTile from '@/components/humetria/tone-tile';
import type { SurveyMode } from '@/lib/survey-definition';

/** The answers are in (board ContestarGracias): what was kept, said as it is, and that the page may be closed. */
export default function RespondThanks({ mode }: { mode: SurveyMode }) {
    return (
        <section role="status" className="flex flex-col items-center gap-4">
            <ToneTile icon={CircleCheck} tone="ok" size="portal" appear />
            <h1 className="text-[26px] leading-[34px] font-semibold tracking-[-0.01em] text-balance">
                Gracias por contestar
            </h1>
            <p className="text-muted-foreground">
                {mode === 'anonymous'
                    ? 'Sus respuestas llegaron. No se guardó su nombre ni la hora. Puede cerrar esta pantalla.'
                    : 'Sus respuestas llegaron con su nombre. Puede cerrar esta pantalla.'}
            </p>
        </section>
    );
}
