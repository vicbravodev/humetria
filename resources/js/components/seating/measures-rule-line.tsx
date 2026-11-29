import { Check } from 'lucide-react';
import Notice from '@/components/humetria/notice';
import { ruleLine } from '@/lib/seating/plan';
import type { MeasuresRule } from '@/lib/seating/plan';

/** Over the measures (board LS-Plan): whether each assessment of a medium or high level has its measure (R7). */
export default function MeasuresRuleLine({ rule }: { rule: MeasuresRule }) {
    const { met, text } = ruleLine(rule);

    if (!met) {
        return (
            <Notice>
                <strong>
                    {rule.state === 'pending'
                        ? 'R7 sin registros:'
                        : 'R7 falta:'}
                </strong>{' '}
                {text}
            </Notice>
        );
    }

    return (
        <Notice tone="info" icon={Check} role="status">
            <span>
                <strong className="font-semibold">R7 cumple:</strong> {text}
            </span>
        </Notice>
    );
}
