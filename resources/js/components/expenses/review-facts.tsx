import { Download } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { paidWithText } from '@/lib/expenses/paid-with';
import { shortDate } from '@/lib/leave/format';
import type { ReviewExpenseLine } from '@/types';

const FILE_NAMES = { xml: 'XML', pdf: 'PDF', photo: 'Foto' } as const;

/** What a receipt is: its concept, why it went past the policy, the day it was spent, how it was paid, its files to download and why it was rejected. */
export default function ReviewFacts({
    line,
    href,
}: {
    line: ReviewExpenseLine;
    href: (kind: ReviewExpenseLine['receipts'][number]) => string;
}) {
    const facts: [string, string | null][] = [
        ['Concepto', line.description],
        ['Por qué se pasó', line.overrunReason],
        [
            'Fecha del gasto',
            line.spentOn === null ? null : shortDate(line.spentOn),
        ],
        // What the company paid is never owed to the person (C-27); its wallet is reconciled with the statement.
        ['Pagado con', paidWithText(line.paidWith)],
    ];

    return (
        <dl className="grid grid-cols-[minmax(0,7.5rem)_1fr] gap-x-3 gap-y-2 text-sm">
            {facts.map(([label, value]) =>
                value === null ? null : (
                    <div key={label} className="contents">
                        <dt className="text-muted-foreground">{label}</dt>
                        <dd className="break-words">{value}</dd>
                    </div>
                ),
            )}
            <dt className="text-muted-foreground">Archivos</dt>
            <dd className="flex flex-wrap gap-2">
                {line.receipts.map((receipt) => (
                    <Button
                        key={receipt}
                        variant="outline"
                        size="sm"
                        className="max-sm:h-11"
                        asChild
                    >
                        <a
                            href={href(receipt)}
                            download
                            aria-label={`Descargar ${FILE_NAMES[receipt]}`}
                        >
                            <Download aria-hidden />
                            {FILE_NAMES[receipt]}
                        </a>
                    </Button>
                ))}
            </dd>
            {line.rejectionReason !== null && (
                <>
                    <dt className="text-muted-foreground">
                        Motivo del rechazo
                    </dt>
                    <dd className="break-words">{line.rejectionReason}</dd>
                </>
            )}
        </dl>
    );
}
