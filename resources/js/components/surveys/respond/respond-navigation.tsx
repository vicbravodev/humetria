import { ArrowLeft, ArrowRight } from 'lucide-react';
import { Button } from '@/components/ui/button';

/**
 * The actions of the screen, at the bottom: «Empezar» alone on the welcome; then «Atrás» and «Siguiente» («Enviar
 * respuestas» on the last section). Buttons of 48 px or more, and nothing moves on by itself. The preview of the builder
 * `stops` at its ends: nothing before the first section, nothing sent from the last.
 */
export default function RespondNavigation({
    welcome,
    last,
    sending,
    onBack,
    onNext,
    stops = { back: false, next: false },
}: {
    welcome: boolean;
    last: boolean;
    sending: boolean;
    onBack: () => void;
    onNext: () => void;
    stops?: { back: boolean; next: boolean };
}) {
    if (welcome) {
        return (
            <Button
                size="lg"
                className="h-14 w-full text-lead"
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
                className="min-h-12 px-2 text-lead"
                onClick={onBack}
                disabled={sending || stops.back}
            >
                <ArrowLeft aria-hidden="true" />
                Atrás
            </Button>
            <Button
                loading={sending}
                size="lg"
                className="min-h-[3.25rem] flex-1 text-lead"
                onClick={onNext}
                disabled={stops.next}
            >
                {last ? 'Enviar respuestas' : 'Siguiente'}
                {!last && <ArrowRight aria-hidden="true" />}
            </Button>
        </div>
    );
}
