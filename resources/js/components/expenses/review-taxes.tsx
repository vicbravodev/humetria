import { Info } from 'lucide-react';
import { useId } from 'react';
import { pesosText } from '@/lib/expenses/pesos';
import type { ExpenseInvoiceTaxes } from '@/types';

/**
 * The taxes of the invoice of a receipt, for accounting (C-23 to C-25): each amount at the right with the base of an IVA
 * under its name, how it was paid and its use, and the notices that apply. They inform; nothing here blocks.
 */
export default function ReviewTaxes({ taxes }: { taxes: ExpenseInvoiceTaxes }) {
    const id = useId();

    return (
        <section aria-labelledby={id} className="flex flex-col gap-3">
            <h3
                id={id}
                className="text-caption text-muted-foreground uppercase"
            >
                Impuestos de la factura
            </h3>
            <dl
                aria-label="Importes de la factura"
                className="flex flex-col gap-1.5 text-sm"
            >
                {taxes.rows.map((row, index) => (
                    <div
                        key={`${row.label}-${index}`}
                        className="flex items-baseline justify-between gap-4"
                    >
                        <dt className="min-w-0 break-words text-muted-foreground">
                            {row.label}
                            {row.base !== null && (
                                <span className="block text-caption">
                                    Base {pesosText(row.base)}
                                </span>
                            )}
                        </dt>
                        <dd className="whitespace-nowrap tabular-nums">
                            {pesosText(row.amount)}
                        </dd>
                    </div>
                ))}
            </dl>
            <dl className="grid grid-cols-[minmax(0,7rem)_1fr] gap-x-3 gap-y-2 text-sm">
                {taxes.payment.map((fact) => (
                    <div key={fact.label} className="contents">
                        <dt className="text-muted-foreground">{fact.label}</dt>
                        <dd className="break-words">{fact.value}</dd>
                    </div>
                ))}
            </dl>
            {taxes.notices.length > 0 && (
                <ul
                    aria-label="Avisos para contabilidad"
                    className="flex flex-col gap-2 rounded-lg bg-muted p-3 text-sm"
                >
                    {taxes.notices.map((notice) => (
                        <li key={notice} className="flex items-start gap-2">
                            <Info
                                aria-hidden
                                className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                            />
                            <span>{notice}</span>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
