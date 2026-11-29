import SegmentedControl from '@/components/humetria/segmented-control';
import InputError from '@/components/humetria/input-error';
import { PAID_WITH_CHOICES } from '@/lib/expenses/paid-with';
import type { ExpensePaidWith } from '@/types';

/** How the person paid what they spent of their advance (C-27): their money or the advance unless they say otherwise, or the company's card or wallet. */
export default function PortalPaidWithField({
    value,
    onChange,
    error,
}: {
    value: ExpensePaidWith;
    onChange: (paidWith: ExpensePaidWith) => void;
    error: string | undefined;
}) {
    return (
        <div className="grid gap-2">
            <span aria-hidden className="text-sm font-medium">
                ¿Cómo lo pagó?
            </span>
            <SegmentedControl
                name="lines[0][paid_with]"
                label="¿Cómo lo pagó?"
                options={PAID_WITH_CHOICES}
                value={value}
                onChange={onChange}
            />
            <InputError message={error} />
        </div>
    );
}
