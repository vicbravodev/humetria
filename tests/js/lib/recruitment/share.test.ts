import { describe, expect, it } from 'vite-plus/test';

import { copyAd, copyLink, shareVacancy } from '@/lib/recruitment/share';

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

describe('copyAd', () => {
    const clipboard = (written: string[]) => ({
        writeText: async (text: string) => {
            written.push(text);
        },
    });

    it('copies the text the server answered', async () => {
        const written: string[] = [];

        expect(
            await copyAd({ clipboard: clipboard(written) }, async () => ({
                text: 'Técnico · Acme',
            })),
        ).toBe('copied');
        expect(written).toEqual(['Técnico · Acme']);
    });

    it('fails when the server answers no text or the request fails', async () => {
        const written: string[] = [];

        expect(
            await copyAd({ clipboard: clipboard(written) }, async () => ({
                message: 'x',
            })),
        ).toBe('failed');
        expect(
            await copyAd({ clipboard: clipboard(written) }, () =>
                Promise.reject(new Error('500')),
            ),
        ).toBe('failed');
        expect(written).toEqual([]);
    });
});
