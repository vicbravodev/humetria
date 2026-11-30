import { describe, expect, it } from 'vite-plus/test';

import { formSnapshot } from '@/lib/form-snapshot';

function data(entries: [string, string | File][]): FormData {
    const form = new FormData();
    entries.forEach(([name, value]) => form.append(name, value));

    return form;
}

describe('formSnapshot', () => {
    it('reads the same for the same values, in the same order', () => {
        expect(
            formSnapshot(
                data([
                    ['name', 'Día'],
                    ['date', ''],
                ]),
            ),
        ).toBe(
            formSnapshot(
                data([
                    ['name', 'Día'],
                    ['date', ''],
                ]),
            ),
        );
    });

    it('changes when a value changes, even a hidden one', () => {
        expect(formSnapshot(data([['date', '2026-12-24']]))).not.toBe(
            formSnapshot(data([['date', '']])),
        );
    });

    it('changes when a field repeats or goes away', () => {
        expect(
            formSnapshot(
                data([
                    ['ids[]', '1'],
                    ['ids[]', '2'],
                ]),
            ),
        ).not.toBe(formSnapshot(data([['ids[]', '1']])));
    });

    it('tells a chosen file from none, and one file from another', () => {
        const empty = new File([], '', { type: 'application/octet-stream' });
        const photo = new File(['abc'], 'foto.jpg', { type: 'image/jpeg' });
        const other = new File(['abcd'], 'otra.jpg', { type: 'image/jpeg' });

        expect(formSnapshot(data([['evidence', photo]]))).not.toBe(
            formSnapshot(data([['evidence', empty]])),
        );
        expect(formSnapshot(data([['evidence', photo]]))).not.toBe(
            formSnapshot(data([['evidence', other]])),
        );
    });
});
