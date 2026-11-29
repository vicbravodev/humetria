import SegmentedBar from '@/components/humetria/segmented-bar';
import { cents } from '@/lib/expenses/case';
import { mxnText } from '@/lib/mxn';
import type { PortalExpenseAttention } from '@/types';

/** What is under the title: how much of the advance was proven, or what to do with the rest. */
export default function PortalAttentionProgress({
    item,
}: {
    item: PortalExpenseAttention;
}) {
    const given = cents(item.released);
    const proven = cents(item.proven);

    if (item.kind === 'fix') {
        return (
            <span className="text-sm text-muted-foreground">
                Contabilidad los rechazó. Reemplácelos o quítelos.
            </span>
        );
    }

    if (item.kind === 'return') {
        return (
            <span className="text-sm text-muted-foreground">
                Le sobró del anticipo. Entrégueselo a contabilidad.
            </span>
        );
    }

    const percent = given === 0 ? 0 : Math.min(100, (proven / given) * 100);

    return (
        <>
            <SegmentedBar
                label={`Comprobado ${mxnText(proven)} de ${mxnText(given)}`}
                segments={[
                    {
                        key: 'proven',
                        label: 'Comprobado',
                        percent: String(percent),
                        tone: 'bg-chart-1',
                    },
                    {
                        key: 'rest',
                        label: 'Por comprobar',
                        percent: String(100 - percent),
                        tone: 'bg-muted',
                    },
                ].filter((segment) => Number(segment.percent) > 0)}
            />
            <span className="text-sm text-muted-foreground">
                Comprobado{' '}
                <strong className="font-semibold whitespace-nowrap text-foreground tabular-nums">
                    {mxnText(proven)}
                </strong>{' '}
                de{' '}
                <span className="whitespace-nowrap tabular-nums">
                    {mxnText(given)}
                </span>
            </span>
        </>
    );
}
