import DatePicker from '@/components/humetria/date-picker';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';

/** The day of what the person spent, on the design system's calendar (a sheet on the phone), never after today. */
export default function PortalSpentDay({
    name,
    today,
    initial,
    error,
}: {
    name: string;
    today: string;
    initial: string | undefined;
    error: string | undefined;
}) {
    return (
        <div className="grid min-w-0 content-start gap-2 [&_[data-slot=input-group]]:h-12">
            <Label htmlFor="expense-line-0-spent-on">Día</Label>
            <DatePicker
                id="expense-line-0-spent-on"
                name={name}
                defaultValue={initial}
                required
                max={today}
                prompt="Elija una fecha"
                voice="usted"
                invalid={error !== undefined}
                describedBy="expense-line-0-spent-on-error"
            />
            <InputError id="expense-line-0-spent-on-error" message={error} />
        </div>
    );
}
