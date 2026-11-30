import type { InertiaLinkProps } from '@inertiajs/react';
import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { extendTailwindMerge, validators } from 'tailwind-merge';

// The type scale's own sizes (app.css @theme), so `text-caption` and a text color don't cancel each other; and the pill
// utility of app.css, so a later `pill-5` or `pill-pad-2` replaces the base one as `h-*` and `px-*` do; and `caps`
// (capitals with their tracking), so a later `normal-case` undoes it and it replaces a hand-made pair.
const length = [validators.isNumber, validators.isArbitraryValue];
const twMerge = extendTailwindMerge<
    'pill-h' | 'pill-pad' | 'pill-lead' | 'pill-trail' | 'caps'
>({
    extend: {
        classGroups: {
            'font-size': [
                {
                    text: [
                        'caption',
                        'meta',
                        'lead',
                        'question',
                        'h1',
                        'h3',
                        'card-title',
                        'title-portal',
                        'report-title',
                        'kpi',
                    ],
                },
            ],
            'pill-h': [{ pill: length }],
            'pill-pad': [{ 'pill-pad': [validators.isNumber] }],
            'pill-lead': [{ 'pill-lead': [validators.isNumber] }],
            'pill-trail': [{ 'pill-trail': [validators.isNumber] }],
            caps: ['caps'],
        },
        // A pill on a piece with its own height, radius and padding (a Button) takes their place.
        conflictingClassGroups: {
            'pill-h': ['h', 'rounded', 'px', 'ps', 'pe'],
            'pill-lead': ['ps'],
            'pill-trail': ['pe'],
            caps: ['text-transform', 'tracking'],
            'text-transform': ['caps'],
        },
    },
});

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function toUrl(url: NonNullable<InertiaLinkProps['href']>): string {
    return typeof url === 'string' ? url : url.url;
}

/** The page a link opens, without its query: a sidebar link may open its page on a view (`?view=board`). */
export function toPath(url: NonNullable<InertiaLinkProps['href']>): string {
    return toUrl(url).split(/[?#]/, 1)[0] ?? '';
}
