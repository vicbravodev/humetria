import { describe, expect, it } from 'vite-plus/test';

import { navSections } from '@/lib/nav-sections';
import { toUrl } from '@/lib/utils';

const sales = (options: {
    isStaff: boolean;
    isSuperadmin?: boolean;
    conversations?: number | null;
}) =>
    navSections({ tenant: null, ...options }).find(({ key }) => key === 'sales')
        ?.items;

describe('navSections for the WhatsApp conversations', () => {
    it('puts «Conversaciones» right after the demo requests, with what waits unread, for whoever attends them', () => {
        const items = sales({
            isStaff: true,
            isSuperadmin: true,
            conversations: 3,
        });

        expect(items?.map(({ title }) => title)).toEqual([
            'Solicitudes de demo',
            'Conversaciones',
            'Sala de demo',
        ]);
        expect(items?.[1]?.badge).toBe(3);
        expect(toUrl(items?.[1]?.href ?? '')).toBe('/admin/conversations');
        expect(
            sales({ isStaff: true, conversations: 0 })?.map(
                ({ title }) => title,
            ),
        ).toEqual(['Solicitudes de demo', 'Conversaciones']);
    });

    it('leaves it out for whoever does not attend them, and for anyone outside the staff', () => {
        expect(
            sales({ isStaff: true, conversations: null })?.map(
                ({ title }) => title,
            ),
        ).toEqual(['Solicitudes de demo']);
        expect(sales({ isStaff: false, conversations: 3 })).toBeUndefined();
    });
});
