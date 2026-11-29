import { useState } from 'react';
import InputError from '@/components/humetria/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/**
 * The first and the last day of the expense, «Del» and «Al» side by side on the phone's own calendar, the last never before
 * the first: from today on for an advance, up to today for what was already spent.
 */
export default function PortalDatesField({
    today,
    spent,
    firstError,
    lastError,
}: {
    today: string;
    spent: boolean;
    firstError: string | undefined;
    lastError: string | undefined;
}) {
    const [first, setFirst] = useState('');

    return (
        <div className="grid grid-cols-2 gap-2">
            <div className="grid min-w-0 content-start gap-2">
                <Label htmlFor="expense-starts-on">Del</Label>
                <Input
                    id="expense-starts-on"
                    name="starts_on"
                    type="date"
                    {...(spent ? { max: today } : { min: today })}
                    value={first}
                    onChange={(event) => setFirst(event.target.value)}
                    className="h-12"
                    aria-invalid={firstError === undefined ? undefined : true}
                />
                <InputError message={firstError} />
            </div>
            <div className="grid min-w-0 content-start gap-2">
                <Label htmlFor="expense-ends-on">Al</Label>
                <Input
                    id="expense-ends-on"
                    name="ends_on"
                    type="date"
                    {...(spent ? { max: today } : {})}
                    {...(first !== ''
                        ? { min: first }
                        : spent
                          ? {}
                          : { min: today })}
                    className="h-12"
                    aria-invalid={lastError === undefined ? undefined : true}
                />
                <InputError message={lastError} />
            </div>
        </div>
    );
}
