import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

/** The fewest characters of a reason to disagree (DisputeWeek::MIN_REASON). */
const MIN_REASON = 10;

/**
 * Why the person does not agree with their week, in their words, at the tablet. The text lives in the page's memory only (the
 * browser neither suggests nor keeps it) and survives a ticket that died: it is sent again after the badge and the PIN.
 */
export default function KioskDisputeForm({
    reason,
    busy,
    onReason,
    onSend,
    onCancel,
}: {
    reason: string;
    busy: boolean;
    onReason: (reason: string) => void;
    onSend: () => void;
    onCancel: () => void;
}) {
    return (
        <form
            className="flex flex-col gap-3"
            autoComplete="off"
            onSubmit={(event) => {
                event.preventDefault();
                onSend();
            }}
        >
            <Label htmlFor="kiosk-dispute" className="text-lg">
                ¿Qué no está bien en su semana?
            </Label>
            <Textarea
                id="kiosk-dispute"
                name="kiosk-dispute"
                required
                minLength={MIN_REASON}
                maxLength={1000}
                rows={4}
                autoFocus
                autoComplete="off"
                autoCorrect="off"
                spellCheck={false}
                className="text-lg"
                value={reason}
                aria-describedby="kiosk-dispute-hint"
                onChange={(event) => onReason(event.target.value)}
            />
            <p
                id="kiosk-dispute-hint"
                className="text-base text-muted-foreground"
            >
                Por ejemplo: «El jueves salí a las 20:00, no a las 18:00».
                Recursos Humanos lo revisará.
            </p>
            <div className="grid gap-3 sm:grid-cols-2">
                <Button
                    type="submit"
                    size="lg"
                    className="h-14 text-lead font-semibold"
                    disabled={busy}
                >
                    Enviar mi objeción
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="lg"
                    className="h-14 text-lead"
                    disabled={busy}
                    onClick={onCancel}
                >
                    Cancelar
                </Button>
            </div>
        </form>
    );
}
