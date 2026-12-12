import { describe, expect, it } from 'vite-plus/test';

import { linesWithoutReceipt, reasonsAsked } from '@/lib/expenses/proof';
import { line } from '../../support/expense-case';

describe('what an advance being proven still needs before its proof goes', () => {
    it('names what was spent without its receipt yet, never an estimate', () => {
        expect(
            linesWithoutReceipt([
                line({ id: 'hotel' }),
                line({ id: 'toll', category: 'Casetas', receipts: [] }),
                line({ id: 'plan', phase: 'estimate', receipts: [] }),
            ]).map((one) => one.category),
        ).toEqual(['Casetas']);
    });

    it('asks why for what goes past the policy with its receipt and nobody said why, or the server says it is missing', () => {
        const lines = [
            line({ id: 'over', exceedsPolicy: true }),
            line({ id: 'said', exceedsPolicy: true, overrunReason: 'Feria' }),
            line({ id: 'bare', exceedsPolicy: true, receipts: [] }),
            line({ id: 'fine' }),
            line({ id: 'plan', phase: 'estimate', exceedsPolicy: true }),
        ];

        expect(reasonsAsked(lines, {}).map((one) => one.id)).toEqual(['over']);
        expect(
            reasonsAsked(lines, {
                'lines.fine.overrun_reason': 'Diga por qué.',
            }).map((one) => one.id),
        ).toEqual(['over', 'fine']);
    });
});
