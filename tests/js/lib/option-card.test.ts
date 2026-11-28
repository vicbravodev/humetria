import { describe, expect, it } from 'vitest';
import { isChosen, optionCardClass, optionInputClass } from '@/lib/option-card';

describe('optionCardClass', () => {
    it('turns a chosen card to a 2 px primary border, the accent and weight 500, and keeps the focus outline', () => {
        const card = optionCardClass({ compact: false, withHint: false });

        expect(card).toContain(
            'has-checked:border-2 has-checked:border-primary has-checked:bg-accent',
        );
        expect(card).toContain('has-checked:font-medium');
        expect(card).toContain('has-focus-visible:outline-ring');
        expect(card).toContain('items-center');
    });

    it('takes back the extra pixel of border from its padding, 16 px or 12 px when compact', () => {
        expect(optionCardClass({ compact: false, withHint: false })).toContain(
            'px-4 has-checked:px-[15px]',
        );
        expect(optionCardClass({ compact: true, withHint: false })).toContain(
            'px-3 has-checked:px-[11px]',
        );
    });

    it('aligns to the top when a hint goes under the label', () => {
        expect(optionCardClass({ compact: false, withHint: true })).toContain(
            'items-start',
        );
    });

    it('reads the focus and the disabled state of its own control only, when the card is a box with fields', () => {
        const box = optionCardClass({
            compact: false,
            withHint: false,
            boxed: true,
        });

        expect(box).toContain(
            'has-[>div>label>input:focus-visible]:outline-2',
        );
        expect(box).toContain('has-[>div>label>input:disabled]:opacity-60');
        expect(box).not.toContain('has-focus-visible:');
        expect(box).not.toContain('has-disabled:');
        expect(box).toContain('has-checked:border-primary');
    });

    it('lets the caller place the card, its later classes winning', () => {
        expect(
            optionCardClass({ compact: false, withHint: false }, 'inline-flex'),
        ).not.toMatch(/(?:^| )flex(?: |$)/);
    });
});

describe('optionInputClass', () => {
    it('shows a 20 px control, lowered to the label when a hint follows', () => {
        expect(optionInputClass({ hidden: false, withHint: false })).toBe(
            'size-5 shrink-0 accent-primary',
        );
        expect(optionInputClass({ hidden: false, withHint: true })).toBe(
            'size-5 shrink-0 accent-primary mt-0.5',
        );
    });

    it('only reads the control aloud when the card is the control', () => {
        expect(optionInputClass({ hidden: true, withHint: true })).toBe(
            'sr-only',
        );
    });
});

describe('isChosen', () => {
    it('says nothing when there is no value to compare with', () => {
        expect(isChosen(undefined, 'a')).toBeUndefined();
    });

    it('compares one value or looks for it among several', () => {
        expect(isChosen('a', 'a')).toBe(true);
        expect(isChosen('b', 'a')).toBe(false);
        expect(isChosen(['a', 'c'], 'c')).toBe(true);
        expect(isChosen(['a', 'c'], 'b')).toBe(false);
    });
});
