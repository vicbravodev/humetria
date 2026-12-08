import BottomSheet from '@/components/humetria/bottom-sheet';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { ReturnReasonForm } from '@/hooks/use-return-reason';
import {
    RETURN_REASON_MAX,
    returnReason,
} from '@/lib/attendance/return-reason';

/**
 * «¿Regresó a trabajar hoy?» (spec 5): after a day closed with its end, the person says why they came back before the start is
 * marked; Recursos Humanos reads it. «Marcar mi regreso» goes on as any mark (the code, then their fingerprint, face or PIN);
 * «Cancelar» marks nothing.
 */
export default function PunchReturnForm({
    form,
    onSend,
}: {
    form: ReturnReasonForm;
    /** Marks the start, carrying what was written. */
    onSend: () => void;
}) {
    return (
        <BottomSheet
            open={form.open}
            onOpenChange={(open) => {
                if (!open) {
                    form.cancelled();
                }
            }}
            title="¿Regresó a trabajar hoy?"
            description="Ya marcó su salida. Para marcar su regreso, escriba por qué regresó."
        >
            <form
                className="flex flex-col gap-3"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.sent();
                    onSend();
                }}
            >
                <Label htmlFor="return-reason" className="text-base">
                    Motivo
                </Label>
                <Textarea
                    id="return-reason"
                    name="return_reason"
                    required
                    maxLength={RETURN_REASON_MAX}
                    rows={3}
                    className="text-base"
                    value={form.text}
                    onChange={(event) => form.setText(event.target.value)}
                    aria-describedby="return-reason-hint"
                />
                <p
                    id="return-reason-hint"
                    className="text-base text-muted-foreground"
                >
                    Lo ve Recursos Humanos.
                </p>
                <div className="flex flex-col gap-2.5 pt-1">
                    <Button
                        type="submit"
                        className="h-14 w-full text-lead font-semibold"
                        disabled={returnReason(form.text) === null}
                    >
                        Marcar mi regreso
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        className="h-14 w-full text-lead"
                        onClick={form.cancelled}
                    >
                        Cancelar
                    </Button>
                </div>
            </form>
        </BottomSheet>
    );
}
