import { Plus } from 'lucide-react';
import { useState } from 'react';
import PortalLineField from '@/components/expenses/portal-line-field';
import GroupHeading from '@/components/humetria/group-heading';
import InputError from '@/components/humetria/input-error';
import { useRevealAddedLine } from '@/hooks/use-reveal-added-line';
import { restWithoutInvoice } from '@/lib/expenses/overrun';
import { linesTotal } from '@/lib/expenses/portal';
import { mxnText } from '@/lib/mxn';
import type { ExpenseOption, PortalPolicy } from '@/types';

/** The most lines a request takes (PortalExpenseRequest::MOST_LINES). */
const MOST_LINES = 20;

const categoryFieldId = (index: number) => `expense-line-${index}-category`;

/**
 * What the request is for (lienzo PortalNueva, «Cuánto estima»): one line per expense in one grouped list, as many as the
 * person adds and never fewer than one, «＋ Agregar concepto» under them and the total at the foot, as it is written.
 */
export default function PortalLinesField({
    spentBy,
    categories,
    policy,
    errors,
}: {
    /** Today, Y-m-d, when the lines are what was spent; null when they are estimated. */
    spentBy: string | null;
    categories: ExpenseOption[];
    /** The person's policy: each line past it asks why (C-17). */
    policy: PortalPolicy;
    errors: Record<string, string | undefined>;
}) {
    // Each line keeps a key of its own, so taking one out never moves what was typed in the others.
    const [keys, setKeys] = useState([0]);
    // A concept just added comes into view above the sheet's foot, its category in focus.
    const revealAdded = useRevealAddedLine(keys.length, categoryFieldId);
    const [amounts, setAmounts] = useState<Record<number, string>>({});
    const [invoiced, setInvoiced] = useState<Record<number, boolean>>({});
    const total = linesTotal(keys.map((key) => amounts[key] ?? ''));
    // What was spent without invoice, line by line, for the cap per request: an estimate has no receipt.
    const typed = keys.map((key) => ({
        amount: amounts[key] ?? '',
        withoutInvoice: spentBy !== null && invoiced[key] !== true,
    }));

    return (
        <section aria-labelledby="expense-lines-field" className="grid gap-3">
            <GroupHeading id="expense-lines-field">
                {spentBy === null ? 'Cuánto estima' : 'Sus gastos'}
            </GroupHeading>
            <ul className="divide-y overflow-hidden card">
                {keys.map((key, index) => (
                    <PortalLineField
                        key={key}
                        index={index}
                        spentBy={spentBy}
                        categories={categories}
                        errors={errors}
                        policy={{
                            ...policy,
                            restCents: restWithoutInvoice(typed, index),
                        }}
                        onAmount={(text) =>
                            setAmounts((current) => ({
                                ...current,
                                [key]: text,
                            }))
                        }
                        onInvoiced={(withInvoice) =>
                            setInvoiced((current) => ({
                                ...current,
                                [key]: withInvoice,
                            }))
                        }
                        {...(keys.length > 1
                            ? {
                                  onRemove: () =>
                                      setKeys((current) =>
                                          current.filter(
                                              (other) => other !== key,
                                          ),
                                      ),
                              }
                            : {})}
                    />
                ))}
                {keys.length < MOST_LINES && (
                    <li>
                        <button
                            type="button"
                            className="flex min-h-14 w-full items-center gap-2 px-4 text-left font-medium text-primary transition-colors duration-fast ease-out hover:bg-accent focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring"
                            onClick={() => {
                                revealAdded();
                                setKeys((current) => [
                                    ...current,
                                    Math.max(...current) + 1,
                                ]);
                            }}
                        >
                            <Plus aria-hidden className="size-5" />
                            Agregar concepto
                        </button>
                    </li>
                )}
                <li className="flex min-h-14 items-center justify-between gap-3 bg-muted px-4 font-semibold">
                    <span>Total</span>
                    <span
                        className="whitespace-nowrap tabular-nums"
                        aria-live="polite"
                    >
                        {mxnText(total)}{' '}
                        <span className="text-meta font-normal text-muted-foreground">
                            MXN
                        </span>
                    </span>
                </li>
            </ul>
            <InputError message={errors['lines']} />
        </section>
    );
}
