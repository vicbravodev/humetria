import InputError from '@/components/humetria/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/** Why the person asks for the money (`reason`): what the advance is for, or what the expenses of a reimbursement were for. */
export default function PortalReasonField({
    id,
    label,
    error,
}: {
    id: string;
    label: string;
    error: string | undefined;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <Input
                id={id}
                name="reason"
                maxLength={1000}
                placeholder="Por ejemplo: Visita a la planta de Monterrey"
                className="h-12"
                aria-invalid={error === undefined ? undefined : true}
            />
            <InputError message={error} />
        </div>
    );
}
