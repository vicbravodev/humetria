import { describe, expect, it } from 'vitest';
import { attentionItems } from '@/lib/attendance/attention';
import type { AttentionInput } from '@/lib/attendance/attention';
import { none } from './attention-fixture';

describe('attentionItems: the last closed week, while the one shown is under way', () => {
    const running: AttentionInput = {
        ...none,
        week: '2026-11-30',
        over: false,
        lastClosed: {
            start: '2026-11-23',
            end: '2026-11-29',
            pending: 6,
            disputed: 1,
        },
    };

    it('says who has not confirmed it and who disputed it, with the way to that week', () => {
        const items = attentionItems('acme', running);

        expect(
            items.map((item) => [item.title, item.action, item.href]),
        ).toEqual([
            [
                'Semana del 23 al 29 de nov: 1 persona objetó',
                'Ver la objeción',
                '/admin/acme/attendance?status=disputed&week=2026-11-23',
            ],
            [
                'Semana del 23 al 29 de nov: 6 personas sin confirmar',
                'Ver esa semana',
                '/admin/acme/attendance?status=pending&week=2026-11-23',
            ],
        ]);
    });

    it('counts one and many in its words, and keeps quiet when it lacks nothing', () => {
        const items = attentionItems('acme', {
            ...running,
            lastClosed: {
                start: '2026-11-23',
                end: '2026-11-29',
                pending: 1,
                disputed: 2,
            },
        });

        expect(items.map((item) => item.title)).toEqual([
            'Semana del 23 al 29 de nov: 2 personas objetaron',
            'Semana del 23 al 29 de nov: 1 persona sin confirmar',
        ]);
        expect(
            attentionItems('acme', {
                ...running,
                lastClosed: {
                    start: '2026-11-23',
                    end: '2026-11-29',
                    pending: 0,
                    disputed: 0,
                },
            }),
        ).toEqual([]);
    });
});
