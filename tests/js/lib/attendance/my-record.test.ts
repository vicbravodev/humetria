import { afterEach, describe, expect, it, vi } from 'vitest';
import {
    downloadRecord,
    recordAddress,
    recordFilename,
} from '@/lib/attendance/my-record';

describe('recordAddress', () => {
    it('asks the record of the period picked', () => {
        expect(
            recordAddress(
                'https://humetria.test/me/acme/week/record',
                'last_month',
            ),
        ).toBe('https://humetria.test/me/acme/week/record?period=last_month');
    });
});

describe('recordFilename', () => {
    it('keeps the name the server gave the PDF', () => {
        expect(
            recordFilename(
                'attachment; filename=mi-registro-2027-01-01-al-2027-01-31.pdf',
            ),
        ).toBe('mi-registro-2027-01-01-al-2027-01-31.pdf');
        expect(recordFilename('attachment; filename="mi-registro.pdf"')).toBe(
            'mi-registro.pdf',
        );
    });

    it('names it «mi-registro.pdf» when the server gave no name', () => {
        expect(recordFilename(null)).toBe('mi-registro.pdf');
        expect(recordFilename('attachment')).toBe('mi-registro.pdf');
    });
});

describe('downloadRecord', () => {
    afterEach(() => {
        vi.useRealTimers();
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    /** A document whose link only remembers what it was told and whether it was clicked. */
    function phone() {
        const link = {
            href: '',
            download: '',
            clicked: false,
            click() {
                this.clicked = true;
            },
        };
        vi.stubGlobal('document', { createElement: () => link });
        vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:pdf');
        const revoke = vi
            .spyOn(URL, 'revokeObjectURL')
            .mockImplementation(() => undefined);

        return { link, revoke };
    }

    it('downloads the PDF with its name, asked with the session of the page, and lets the file go after', async () => {
        vi.useFakeTimers();
        const { link, revoke } = phone();
        const fetcher = vi.fn(
            async () =>
                new Response('%PDF', {
                    headers: {
                        'Content-Disposition':
                            'attachment; filename=mi-registro-2027-01-01-al-2027-01-31.pdf',
                    },
                }),
        );
        vi.stubGlobal('fetch', fetcher);

        expect(
            await downloadRecord('/me/acme/week/record?period=last_month'),
        ).toBe(true);
        expect(fetcher).toHaveBeenCalledWith(
            '/me/acme/week/record?period=last_month',
            {
                credentials: 'same-origin',
                headers: { Accept: 'application/pdf' },
            },
        );
        expect(link).toMatchObject({
            href: 'blob:pdf',
            download: 'mi-registro-2027-01-01-al-2027-01-31.pdf',
            clicked: true,
        });
        expect(revoke).not.toHaveBeenCalled();
        vi.runAllTimers();
        expect(revoke).toHaveBeenCalledWith('blob:pdf');
    });

    it('says it failed when the server refused it, and downloads nothing', async () => {
        const { link } = phone();
        vi.stubGlobal('fetch', async () => new Response('', { status: 403 }));

        expect(await downloadRecord('/me/acme/week/record?period=week')).toBe(
            false,
        );
        expect(link.clicked).toBe(false);
    });

    it('says it failed when there was no connection', async () => {
        phone();
        vi.stubGlobal('fetch', async () => {
            throw new TypeError('Failed to fetch');
        });

        expect(await downloadRecord('/me/acme/week/record?period=year')).toBe(
            false,
        );
    });
});
