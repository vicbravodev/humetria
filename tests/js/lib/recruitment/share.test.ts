import { describe, expect, it } from 'vite-plus/test';

import { copyLink, shareVacancy } from '@/lib/recruitment/share';

const data = {
    title: 'Técnico',
    url: 'https://humetria.test/empleos/acme/tecnico',
};

describe('copyLink', () => {
    it('puts the address on the clipboard', async () => {
        const written: string[] = [];

        expect(
            await copyLink(
                {
                    clipboard: {
                        writeText: async (text) => {
                            written.push(text);
                        },
                    },
                },
                data.url,
            ),
        ).toBe('copied');
        expect(written).toEqual([data.url]);
    });

    it('fails without a clipboard, or when the browser refuses it', async () => {
        expect(await copyLink({}, data.url)).toBe('failed');
        expect(
            await copyLink(
                {
                    clipboard: {
                        writeText: () => Promise.reject(new Error('denied')),
                    },
                },
                data.url,
            ),
        ).toBe('failed');
    });
});

describe('shareVacancy', () => {
    it('opens the share sheet where there is one', async () => {
        const shared: { title: string; url: string }[] = [];

        expect(
            await shareVacancy(
                {
                    share: async (sent) => {
                        shared.push(sent);
                    },
                },
                data,
            ),
        ).toBe('shared');
        expect(shared).toEqual([data]);
    });

    it('copies the link where there is no share sheet', async () => {
        expect(
            await shareVacancy(
                { clipboard: { writeText: async () => undefined } },
                data,
            ),
        ).toBe('copied');
    });

    it('is a failure, not a copy, when the sheet is closed', async () => {
        expect(
            await shareVacancy(
                {
                    share: () => Promise.reject(new Error('AbortError')),
                    clipboard: { writeText: async () => undefined },
                },
                data,
            ),
        ).toBe('failed');
    });
});
