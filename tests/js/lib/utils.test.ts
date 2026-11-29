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

    it('lets a later normal-case undo caps, and caps replace a hand-made pair', () => {
        expect(cn('font-medium caps', 'tracking-normal normal-case')).toBe(
            'font-medium tracking-normal normal-case',
        );
        expect(cn('tracking-wide uppercase', 'caps')).toBe('caps');
    });

    it('lets a later pill height or padding replace the base one, as h-* and px-* did', () => {
        expect(cn('pill-[26px] pill-lead-1.5', 'pill-5 pill-pad-2')).toBe(
            'pill-lead-1.5 pill-5 pill-pad-2',
        );
        expect(cn('pill-pad-3', 'pill-pad-2')).toBe('pill-pad-2');
        expect(cn('pill-lead-1.5', 'pill-lead-4')).toBe('pill-lead-4');
        expect(cn('pill-trail-3', 'pill-trail-5.5')).toBe('pill-trail-5.5');
        expect(cn('pill-lead-6', 'pill-trail-3')).toBe(
            'pill-lead-6 pill-trail-3',
        );
        expect(cn('pill-11', 'xl:pill-9')).toBe('pill-11 xl:pill-9');
    });

    it('lets a pill replace the height, radius and padding of a piece it lands on, as a Button', () => {
        expect(cn('h-9 rounded-md px-3', 'pill-9 pill-pad-4')).toBe(
            'pill-9 pill-pad-4',
        );
        expect(cn('ps-2.5', 'pill-lead-4')).toBe('pill-lead-4');
        expect(cn('pe-2.5', 'pill-trail-3.5')).toBe('pill-trail-3.5');
        expect(cn('max-sm:h-11', 'max-sm:pill-11')).toBe('max-sm:pill-11');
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
