import { useState } from 'react';
import DatePicker from '@/components/humetria/date-picker';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';

/** The first and the last day of the expense: from today on, and the last never before the first. */
export default function PortalDatesField({
    today,
    firstError,
    lastError,
}: {
    today: string;
    firstError: string | undefined;
    lastError: string | undefined;
}) {
    const [first, setFirst] = useState('');
    const [last, setLast] = useState('');

    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <div className="grid gap-2">
                <Label htmlFor="expense-starts-on">Primer día</Label>
                <DatePicker
                    id="expense-starts-on"
                    name="starts_on"
                    min={today}
                    value={first}
                    onChange={setFirst}
                    invalid={firstError !== undefined}
                    prompt="Elija una fecha"
                    voice="usted"
                />
                <InputError message={firstError} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="expense-ends-on">Último día</Label>
                <DatePicker
                    id="expense-ends-on"
                    name="ends_on"
                    min={first === '' ? today : first}
                    value={last}
                    onChange={setLast}
                    invalid={lastError !== undefined}
                    prompt="Elija una fecha"
                    voice="usted"
                />
                <InputError message={lastError} />
            </div>
        </div>
    );
}
