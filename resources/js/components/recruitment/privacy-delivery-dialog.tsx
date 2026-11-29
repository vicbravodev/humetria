import DatePicker from '@/components/humetria/date-picker';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { DataRequestRow } from '@/types';

/**
 * «Registrar entrega por otro medio» (R28): the answer reached the person some other way (someone without an email, an
 * email that never left). How and the day; the request is then fulfilled, and the bitácora keeps it.
 */
export default function PrivacyDeliveryDialog({
    request,
    today,
    onClose,
}: {
    request: DataRequestRow;
    today: string;
    onClose: () => void;
}) {
    return (
        <FormDialog
            open
            onOpenChange={(open) => !open && onClose()}
            title="Registrar entrega por otro medio"
            description={`Cómo y cuándo le hiciste llegar la respuesta a ${request.who}. Con esto la solicitud queda atendida.`}
            form={{ action: request.deliverUrl ?? '', method: 'post' }}
            submit="Registrar entrega"
        >
            {(errors) => (
                <>
                    <div className="grid gap-2">
                        <Label htmlFor="delivery-note">
                            Cómo se la entregaste
                        </Label>
                        <Textarea
                            id="delivery-note"
                            name="note"
                            maxLength={500}
                            placeholder="En mano, en una memoria USB en recepción"
                            aria-invalid={errors['note'] !== undefined}
                        />
                        <InputError message={errors['note']} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="delivery-day">Día de la entrega</Label>
                        <DatePicker
                            id="delivery-day"
                            name="delivered_on"
                            defaultValue={today}
                            max={today}
                            required
                            invalid={errors['delivered_on'] !== undefined}
                        />
                        <InputError message={errors['delivered_on']} />
                    </div>
                </>
            )}
        </FormDialog>
    );
}
