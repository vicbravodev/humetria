import { CircleCheck } from 'lucide-react';
import ProgressBar from '@/components/humetria/progress-bar';
import ToneTile from '@/components/humetria/tone-tile';
import { Button } from '@/components/ui/button';
import { useKioskReset } from '@/hooks/use-kiosk-reset';
import type { SurveyMode } from '@/lib/survey-definition';

/**
 * The answers are in, on a tablet (board TabletaGracias): what was kept, and the screen clears itself for the next person
 * after a few seconds, or at once with «Empezar una encuesta nueva».
 */
export default function KioskThanks({
    mode,
    url,
    seconds,
}: {
    mode: SurveyMode;
    url: string;
    seconds: number;
}) {
    const { left, restart } = useKioskReset(url, seconds);
    const countdown =
        left === 1
            ? 'Se limpia en 1 segundo.'
            : `Se limpia en ${left} segundos.`;

    return (
        <section className="flex w-full flex-col items-center gap-5">
            <ToneTile icon={CircleCheck} tone="ok" size="portal" appear />
            <div role="status" className="flex flex-col gap-3">
                <h1 className="text-[26px] leading-[34px] font-semibold tracking-[-0.01em] text-balance">
                    Gracias. Su respuesta llegó.
                </h1>
                <p className="text-muted-foreground">
                    {mode === 'anonymous'
                        ? 'No se guardó su nombre ni la hora. La pantalla queda en blanco para la siguiente persona.'
                        : 'Llegó con su nombre. La pantalla queda en blanco para la siguiente persona.'}
                </p>
            </div>
            <ProgressBar
                value={seconds - left}
                max={seconds}
                label={countdown}
            />
            <p className="text-sm text-muted-foreground">{countdown}</p>
            <Button
                variant="outline"
                size="lg"
                className="h-12"
                onClick={restart}
            >
                Empezar una encuesta nueva
            </Button>
        </section>
    );
}
