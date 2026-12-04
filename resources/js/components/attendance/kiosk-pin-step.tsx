import KioskStepFrame from '@/components/attendance/kiosk-step-frame';
import PinPad from '@/components/attendance/pin-pad';
import { Button } from '@/components/ui/button';

const TEXTS = {
    identify: {
        title: 'Escriba su PIN',
        lead: 'Sus seis números. La tableta todavía no muestra su nombre.',
        label: 'Su PIN',
    },
    choose: {
        title: 'Elija su PIN',
        lead: 'Seis números que solo usted sabrá: Recursos Humanos no los ve. Los pedirá cada vez que marque aquí.',
        label: 'Elija su PIN',
    },
    repeat: {
        title: 'Repita su PIN',
        lead: 'Escriba otra vez los mismos seis números.',
        label: 'Repita su PIN',
    },
};

/**
 * The PIN of the badge read: to name the person (their name only after it), or the first time, to choose it and repeat it.
 * At the sixth number it goes on by itself. «Es mi primera vez» is always offered: a badge without a PIN is told nothing.
 */
export default function KioskPinStep({
    purpose,
    busy,
    idle,
    onPin,
    onFirstTime,
    onCancel,
}: {
    purpose: 'identify' | 'choose' | 'repeat';
    busy: boolean;
    idle: string | null;
    onPin: (pin: string) => void;
    onFirstTime: () => void;
    onCancel: () => void;
}) {
    const text = TEXTS[purpose];

    return (
        <KioskStepFrame title={text.title} lead={text.lead} idle={idle}>
            <PinPad
                key={purpose}
                label={text.label}
                busy={busy}
                onComplete={onPin}
                onCancel={onCancel}
            />
            {purpose === 'identify' && (
                <Button
                    variant="link"
                    className="text-lg"
                    disabled={busy}
                    onClick={onFirstTime}
                >
                    Es mi primera vez: elegir mi PIN
                </Button>
            )}
        </KioskStepFrame>
    );
}
