import { describe, expect, it } from 'vite-plus/test';

import { cn, toUrl } from '@/lib/utils';

describe('cn', () => {
    it('joins class names', () => {
        expect(cn('a', 'b')).toBe('a b');
    });

    it('returns an empty string without input', () => {
        expect(cn()).toBe('');
    });

    it('drops falsy values', () => {
        expect(cn('a', false, null, undefined, 0, '', 'b')).toBe('a b');
    });

    it('applies conditional object and array syntax', () => {
        expect(cn(['a', { b: true, c: false }])).toBe('a b');
    });

    it('lets the last conflicting Tailwind class win', () => {
        expect(cn('p-2', 'p-4')).toBe('p-4');
        expect(cn('text-red-500', 'text-blue-500')).toBe('text-blue-500');
    });

    it('reads the type scale tokens as sizes, so a color next to them stays', () => {
        expect(cn('text-caption', 'text-muted-foreground')).toBe(
            'text-caption text-muted-foreground',
        );
        expect(cn('text-meta', 'text-caption')).toBe('text-caption');
        for (const size of [
            'lead',
            'question',
            'h1',
            'h3',
            'card-title',
            'title-portal',
            'report-title',
            'kpi',
        ]) {
            expect(cn(`text-${size}`, 'text-muted-foreground')).toBe(
                `text-${size} text-muted-foreground`,
            );
            expect(cn('text-sm', `text-${size}`)).toBe(`text-${size}`);
        }
    });

    it('keeps non-conflicting Tailwind classes', () => {
        expect(cn('px-2', 'py-4')).toBe('px-2 py-4');
    });
});

describe('toUrl', () => {
    it('returns a string href as is', () => {
        expect(toUrl('/dashboard')).toBe('/dashboard');
    });

    it('returns an empty string href as is', () => {
        expect(toUrl('')).toBe('');
    });

    it('extracts the url from a Wayfinder route object', () => {
        expect(toUrl({ url: '/settings', method: 'get' })).toBe('/settings');
    });
});
