import { ShieldCheck } from 'lucide-react';
import PillChoice from '@/components/humetria/pill-choice';

/** The consent for health-related answers and photos (criterio C-25): accept or decline, both let them send the list. */
export default function ChecklistConsent({
    text,
    consent,
    onDecide,
}: {
    text: string;
    consent: boolean | null;
    onDecide: (consent: boolean) => void;
}) {
    return (
        <section
            aria-labelledby="consent-title"
            className="grid gap-3 card p-6"
        >
            <h2
                id="consent-title"
                className="flex items-center gap-2 text-xl font-semibold"
            >
                <ShieldCheck aria-hidden className="size-5 text-primary" />
                Consentimiento
            </h2>
            <p className="text-base whitespace-pre-line text-muted-foreground">
                {text}
            </p>
            <PillChoice
                name="checklist-consent"
                legend="Consentimiento"
                legendHidden
                size="portal"
                options={[
                    { value: 'yes', label: 'Acepto' },
                    { value: 'no', label: 'No acepto' },
                ]}
                value={consent === null ? null : consent ? 'yes' : 'no'}
                onChange={(answer) => onDecide(answer === 'yes')}
            />
            {consent === false && (
                <p className="text-base text-muted-foreground">
                    Podrá enviar su lista igual: las preguntas de salud y las
                    fotos quedarán sin contestar.
                </p>
            )}
        </section>
    );
}
