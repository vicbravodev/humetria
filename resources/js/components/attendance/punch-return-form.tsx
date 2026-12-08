import PersonHeading from '@/components/humetria/person-heading';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import WorkerFrame from '@/components/worker-frame';
import type { ReturnReasonForm } from '@/hooks/use-return-reason';
import {
    RETURN_REASON_MAX,
    returnReason,
} from '@/lib/attendance/return-reason';

const FORM = 'return-reason-form';

/**
 * «¿Regresó a trabajar hoy?» (spec 5, board 3): after a day closed with its end, a screen of its own where the person says why
 * they came back before the start is marked; Recursos Humanos reads it. «Marcar mi regreso» goes on as any mark (the code, then
 * their fingerprint, face or PIN); «Cancelar» marks nothing and goes back to Marcar.
 */
export default function PunchReturnForm({
    company,
    endedAt,
    form,
    onSend,
}: {
    company: string;
    /** When the day ended («18:04»), for the person of the session; null for a phone that only knows the name. */
    endedAt: string | null;
    form: ReturnReasonForm;
    /** Marks the start, carrying what was written. */
    onSend: () => void;
}) {
    return (
        <WorkerFrame
            company={company}
            actions={
                <>
                    <Button
                        type="submit"
                        form={FORM}
                        className="h-14 w-full text-lead font-semibold"
                        disabled={returnReason(form.text) === null}
                    >
                        Marcar mi regreso
                    </Button>
                    <Button
                        type="button"
                        variant="link"
                        className="h-11 w-full text-base"
                        onClick={form.cancelled}
                    >
                        Cancelar
                    </Button>
                </>
            }
        >
            <form
                id={FORM}
                className="flex flex-col gap-3"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.sent();
                    onSend();
                }}
            >
                <PersonHeading title="¿Regresó a trabajar hoy?">
                    {endedAt === null
                        ? 'Su jornada ya terminó.'
                        : `Su jornada terminó a las ${endedAt}.`}{' '}
                    Esta será una segunda entrada.
                </PersonHeading>
                <Label htmlFor="return-reason" className="pt-2 text-base">
                    Motivo
                </Label>
                <Textarea
                    id="return-reason"
                    name="return_reason"
                    required
                    maxLength={RETURN_REASON_MAX}
                    rows={4}
                    className="text-base"
                    placeholder="Por ejemplo: una urgencia en la línea"
                    value={form.text}
                    onChange={(event) => form.setText(event.target.value)}
                    aria-describedby="return-reason-hint"
                />
                <p
                    id="return-reason-hint"
                    className="text-base text-muted-foreground"
                >
                    El motivo es obligatorio. Lo ve Recursos Humanos.
                </p>
            </form>
        </WorkerFrame>
    );
}
