import SegmentedControl from '@/components/humetria/segmented-control';
import InputError from '@/components/humetria/input-error';
import { PAID_WITH_CHOICES } from '@/lib/expenses/paid-with';
import type { ExpensePaidWith } from '@/types';

/** How the person paid what they spent of their advance (C-27): their money or the advance unless they say otherwise, or the company's card or wallet, and under it what the chosen one means. */
export default function PortalPaidWithField({
    value,
    onChange,
    error,
    name = 'lines[0][paid_with]',
}: {
    value: ExpensePaidWith;
    onChange: (paidWith: ExpensePaidWith) => void;
    error: string | undefined;
    /** The first line of a form's, unless said (an expense kept to ask for later, moved to an advance: `paid_with`). */
    name?: string;
}) {
    return (
        <div className="grid gap-2">
            <span aria-hidden className="text-sm font-medium">
                ¿Cómo lo pagó?
            </span>
            <SegmentedControl
                name={name}
                label="¿Cómo lo pagó?"
                options={PAID_WITH_CHOICES}
                value={value}
                onChange={onChange}
            />
            <p aria-live="polite" className="text-meta text-muted-foreground">
                {
                    PAID_WITH_CHOICES.find((choice) => choice.value === value)
                        ?.help
                }
            </p>
            <InputError message={error} />
        </div>
    );
}
