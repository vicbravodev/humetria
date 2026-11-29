import { ArrowLeft, ArrowRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

/**
 * The actions of the screen, at the bottom: «Empezar» alone on the welcome; then «Atrás» and «Siguiente» («Enviar
 * respuestas» on the last section). Buttons of 48 px or more, and nothing moves on by itself.
 */
export default function RespondNavigation({
    welcome,
    last,
    sending,
    onBack,
    onNext,
}: {
    welcome: boolean;
    last: boolean;
    sending: boolean;
    onBack: () => void;
    onNext: () => void;
}) {
    if (welcome) {
        return (
            <Button
                size="lg"
                className="h-14 w-full rounded-[10px] text-[17px] font-semibold"
                onClick={onNext}
            >
                Empezar
            </Button>
        );
    }

    return (
        <div className="flex items-center gap-3">
            <Button
                variant="ghost"
                size="lg"
                className="min-h-12 px-2 text-[17px]"
                onClick={onBack}
                disabled={sending}
            >
                <ArrowLeft aria-hidden="true" />
                Atrás
            </Button>
            <Button
                size="lg"
                className="min-h-[3.25rem] flex-1 rounded-[10px] text-[17px]"
                onClick={onNext}
                disabled={sending}
            >
                {sending && <Spinner />}
                {last ? 'Enviar respuestas' : 'Siguiente'}
                {!last && <ArrowRight aria-hidden="true" />}
            </Button>
        </div>
    );
}
