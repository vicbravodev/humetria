import { pesosText } from '@/lib/expenses/pesos';

/** An amount on one line, «MXN» after it smaller: «$7,968.28 MXN». */
export default function ReviewAmount({ amount }: { amount: string }) {
    return (
        <span className="font-semibold whitespace-nowrap tabular-nums">
            {pesosText(amount)}
            {' '}
            <span className="text-meta font-normal text-muted-foreground">
                MXN
            </span>
        </span>
    );
}
