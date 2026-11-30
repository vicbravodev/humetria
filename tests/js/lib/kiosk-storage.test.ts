import { describe, expect, it } from 'vitest';
import { forgetPanelStorage } from '@/lib/kiosk-storage';

/** A Storage held in memory, as a browser's. */
function storageWith(entries: Record<string, string>): Storage {
    const items = new Map(Object.entries(entries));

    return {
        get length() {
            return items.size;
        },
        key: (index: number) => [...items.keys()][index] ?? null,
        getItem: (key: string) => items.get(key) ?? null,
        setItem: (key: string, value: string) => void items.set(key, value),
        removeItem: (key: string) => void items.delete(key),
        clear: () => items.clear(),
    };
}

describe('forgetPanelStorage', () => {
    it('forgets everything the panel left on the tablet, and keeps only its light or dark', () => {
        const local = storageWith({
            appearance: 'dark',
            'humi.suggestions.7.acme': '{"off":true}',
        });
        const session = storageWith({
            'humetria:first-steps-tour': 'acme:team',
            'humi.suggestions.7.acme': '{}',
            historyKey: '[1,2,3]',
        });

        forgetPanelStorage(local, session);

        expect(local.length).toBe(1);
        expect(local.getItem('appearance')).toBe('dark');
        expect(session.length).toBe(0);
    });
});
