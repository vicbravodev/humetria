import { describe, expect, it } from 'vite-plus/test';

import { parseTextsPage, textsPageUrl } from '@/lib/surveys/results-texts';

describe('a page of texts read from the server', () => {
    it('keeps only the texts and where the page stands', () => {
        expect(
            parseTextsPage({
                data: [{ body: 'agua' }, { body: 'Baños' }, { id: 'x' }],
                total: 12,
                current_page: 1,
                last_page: 2,
                from: 1,
                to: 10,
            }),
        ).toEqual({
            texts: ['agua', 'Baños'],
            total: 12,
            currentPage: 1,
            lastPage: 2,
            from: 1,
            to: 10,
        });
    });

    it('reads anything else as nothing', () => {
        expect(parseTextsPage(null)).toBeNull();
        expect(parseTextsPage({ data: 'x' })).toBeNull();
        expect(parseTextsPage({ data: [], total: '3' })).toBeNull();
    });

    it('asks for a page of a question, keeping what the address already carries', () => {
        expect(
            textsPageUrl(
                '/admin/acme/surveys/s/applications/a/texts',
                'q_notes001',
                2,
            ),
        ).toBe(
            '/admin/acme/surveys/s/applications/a/texts?question=q_notes001&page=2',
        );
    });
});
