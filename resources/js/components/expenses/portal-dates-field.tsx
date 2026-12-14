import { useState } from 'react';
import DatePicker from '@/components/humetria/date-picker';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';

/**
 * The first and the last day of the expense of an advance, «Del» and «Al» side by side on the design system's calendar (a
 * sheet from the bottom on the phone), each 48 px tall, from today on and the last never before the first.
 */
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

    return (
        <div className="grid grid-cols-2 gap-2 [&_[data-slot=input-group]]:h-12">
            <div className="grid min-w-0 content-start gap-2">
                <Label htmlFor="expense-starts-on">Del</Label>
                <DatePicker
                    id="expense-starts-on"
                    name="starts_on"
                    required
                    min={today}
                    value={first}
                    onChange={setFirst}
                    prompt="Elija una fecha"
                    voice="usted"
                    invalid={firstError !== undefined}
                    describedBy="expense-starts-on-error"
                />
                <InputError id="expense-starts-on-error" message={firstError} />
            </div>
            <div className="grid min-w-0 content-start gap-2">
                <Label htmlFor="expense-ends-on">Al</Label>
                <DatePicker
                    id="expense-ends-on"
                    name="ends_on"
                    required
                    min={first !== '' ? first : today}
                    prompt="Elija una fecha"
                    voice="usted"
                    invalid={lastError !== undefined}
                    describedBy="expense-ends-on-error"
                />
                <InputError id="expense-ends-on-error" message={lastError} />
            </div>
        </div>
    );
}
