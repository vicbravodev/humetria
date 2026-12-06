import { describe, expect, it } from 'vitest';
import { attentionItems } from '@/lib/attendance/attention';
import { none } from './attention-fixture';

describe('attentionItems: the internal cap (criterio 2.3)', () => {
    it('says nothing when nobody went past it', () => {
        expect(attentionItems('acme', none)).toEqual([]);
    });

    it('only informs, in a tone of its own, after what is at risk or missing and before the puesta en marcha', () => {
        const items = attentionItems('acme', {
            ...none,
            counts: { ...none.counts, at_risk: 1 },
            centersWithoutZones: 1,
            internalCapExceeded: 3,
            setup: { done: 2, total: 4, daysLeft: 30 },
        });

        expect(items.map((item) => [item.key, item.tone])).toEqual([
            ['at_risk', 'warn'],
            ['zones', 'warn'],
            ['internal_cap', 'info'],
            ['setup', 'warn'],
        ]);
        expect(items[2]).toEqual({
            key: 'internal_cap',
            tone: 'info',
            title: '3 personas pasaron tu tope interno de horas extra',
            text: 'Solo te avisa: no bloquea marcas ni cambia los avisos legales ni el pago doble y triple.',
            action: 'Ver la semana',
            href: '#personas',
        });
    });

    it('speaks of one in the singular', () => {
        const [item] = attentionItems('acme', {
            ...none,
            internalCapExceeded: 1,
        });

        expect(item?.title).toBe(
            '1 persona pasó tu tope interno de horas extra',
        );
    });
});
