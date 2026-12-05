import { describe, expect, it } from 'vitest';
import {
    loosensTime,
    timeChoiceText,
    timeRuleChoiceOf,
    timeRuleChoices,
    timeRuleState,
    timeRulesWith,
} from '@/lib/attendance/center-time-rules';
import type { TimeRule } from '@/types';

const TOLERANCE: TimeRule = {
    key: 'late_tolerance_minutes',
    own: 15,
    company: 10,
};
const AUTHORIZATION: TimeRule = {
    key: 'overtime_requires_authorization',
    own: null,
    company: false,
};
const CAP: TimeRule = {
    key: 'internal_overtime_cap_hours',
    own: 6,
    company: null,
};
const ITEMS = [TOLERANCE, AUTHORIZATION, CAP];

/** A rule of the company's with a value, and the center's own (null inherits). */
function tolerance(company: number, own: number | null): TimeRule {
    return { key: 'late_tolerance_minutes', own, company };
}

function authorization(company: boolean, own: boolean | null): TimeRule {
    return { key: 'overtime_requires_authorization', own, company };
}

function cap(company: number | null, own: number | null): TimeRule {
    return { key: 'internal_overtime_cap_hours', own, company };
}

describe('timeRuleState', () => {
    it('reads its own with the company’s beside it, the tolerance with the minute from which a start is late', () => {
        expect(timeRuleState(TOLERANCE, true)).toEqual({
            state: 'own',
            value: '15 min · retardo a partir del minuto 16',
            note: 'La empresa: 10 min.',
        });
        expect(timeRuleState(CAP, true)).toEqual({
            state: 'own',
            value: '6 h a la semana',
            note: 'La empresa: sin tope.',
        });
        expect(timeRuleState(authorization(false, true), true)).toEqual({
            state: 'own',
            value: 'Se exige',
            note: 'La empresa: no se exige.',
        });
    });

    it('reads the company’s while it has none of its own; a cap of 0 is none', () => {
        expect(timeRuleState(AUTHORIZATION, true)).toEqual({
            state: 'inherited',
            value: 'No se exige',
            note: null,
        });
        expect(timeRuleState(cap(6, null), true).value).toBe('6 h a la semana');
        expect(timeRuleState(cap(6, 0), true).value).toBe('Sin tope');
        expect(timeRuleState(tolerance(0, null), true).value).toBe(
            '0 min · retardo a partir del minuto 1',
        );
    });

    it('is locked to the company’s while the company does not let its centers, saying what it keeps unapplied', () => {
        expect(timeRuleState(TOLERANCE, false)).toEqual({
            state: 'locked',
            value: '10 min · retardo a partir del minuto 11',
            note: 'Guardada sin aplicar: 15 min. La política de la empresa no deja que los centros la cambien.',
        });
        expect(timeRuleState(AUTHORIZATION, false).note).toBe(
            'La política de la empresa no deja que los centros la cambien.',
        );
        expect(timeRuleState(cap(6, 0), false).note).toBe(
            'Guardada sin aplicar: sin tope. La política de la empresa no deja que los centros la cambien.',
        );
    });
});

describe('the choices', () => {
    it('offers the company’s first, then the tolerance by 5 minutes up to 120, keeping one of its own off the step', () => {
        const choices = timeRuleChoices(tolerance(10, null), 9);

        expect(choices[0]).toEqual({
            value: 'inherit',
            label: 'Como la empresa',
        });
        expect(choices[1]).toEqual({ value: '0', label: '0 min' });
        expect(choices.at(-1)).toEqual({ value: '120', label: '120 min' });
        expect(choices).toHaveLength(26);
        expect(
            timeRuleChoices(tolerance(10, 7), 9).map((c) => c.value),
        ).toContain('7');
    });

    it('offers the authorization asked or not, and the cap from 1 h to the legal one of the year, or none', () => {
        expect(timeRuleChoices(AUTHORIZATION, 9)).toEqual([
            { value: 'inherit', label: 'Como la empresa' },
            { value: 'yes', label: 'Se exige' },
            { value: 'no', label: 'No se exige' },
        ]);
        expect(timeRuleChoices(CAP, 9).map((c) => c.value)).toEqual([
            'inherit',
            '1',
            '2',
            '3',
            '4',
            '5',
            '6',
            '7',
            '8',
            '9',
            'none',
        ]);
        expect(timeRuleChoices(CAP, 9).at(-1)).toEqual({
            value: 'none',
            label: 'Sin tope',
        });
        expect(timeRuleChoices(CAP, 9)[1]).toEqual({
            value: '1',
            label: '1 h',
        });
    });

    it('holds the choice of what it keeps now', () => {
        expect(timeRuleChoiceOf(TOLERANCE)).toBe('15');
        expect(timeRuleChoiceOf(AUTHORIZATION)).toBe('inherit');
        expect(timeRuleChoiceOf(authorization(true, false))).toBe('no');
        expect(timeRuleChoiceOf(authorization(false, true))).toBe('yes');
        expect(timeRuleChoiceOf(CAP)).toBe('6');
        expect(timeRuleChoiceOf(cap(6, 0))).toBe('none');
    });

    it('says a choice as RH reads it', () => {
        expect(timeChoiceText(TOLERANCE, '20')).toBe('20 min');
        expect(timeChoiceText(CAP, 'none')).toBe('Sin tope');
        expect(timeChoiceText(AUTHORIZATION, 'no')).toBe('No se exige');
        expect(timeChoiceText(CAP, 'inherit')).toBe('Como la empresa');
    });
});

describe('timeRulesWith', () => {
    it('sends the three with the one changed: empty to inherit, «0» for no cap, «1» or «0» for a yes or a no', () => {
        expect(
            timeRulesWith(ITEMS, 'internal_overtime_cap_hours', 'none'),
        ).toEqual({
            late_tolerance_minutes: '15',
            overtime_requires_authorization: '',
            internal_overtime_cap_hours: '0',
        });
        expect(
            timeRulesWith(ITEMS, 'late_tolerance_minutes', 'inherit'),
        ).toEqual({
            late_tolerance_minutes: '',
            overtime_requires_authorization: '',
            internal_overtime_cap_hours: '6',
        });
        expect(
            timeRulesWith(ITEMS, 'overtime_requires_authorization', 'yes'),
        ).toMatchObject({ overtime_requires_authorization: '1' });
        expect(
            timeRulesWith(
                [authorization(false, true)],
                'late_tolerance_minutes',
                '5',
            ),
        ).toMatchObject({ overtime_requires_authorization: '1' });
        expect(
            timeRulesWith(
                [authorization(true, false)],
                'late_tolerance_minutes',
                '5',
            ),
        ).toMatchObject({ overtime_requires_authorization: '0' });
    });
});

describe('loosensTime', () => {
    it.each([
        ['tolerance 10 to 20', tolerance(10, null), '20'],
        ['authorization asked to not asked', authorization(true, null), 'no'],
        ['cap 6 to 8', cap(6, null), '8'],
        ['cap 6 to none', cap(6, null), 'none'],
        ['back to the company’s looser tolerance', tolerance(10, 5), 'inherit'],
        [
            'back to the company’s authorization not asked',
            authorization(false, true),
            'inherit',
        ],
        ['back to the company’s no cap', cap(null, 6), 'inherit'],
    ])('loosens: %s', (_, rule, choice) => {
        expect(loosensTime(rule, choice)).toBe(true);
    });

    it.each([
        ['tolerance 20 to 10', tolerance(20, null), '10'],
        ['the same tolerance', tolerance(10, null), '10'],
        ['start asking authorization', authorization(false, null), 'yes'],
        ['cap 8 to 6', cap(8, null), '6'],
        ['the same cap', cap(6, null), '6'],
        ['no cap to 6', cap(null, null), '6'],
        ['no cap to none', cap(null, null), 'none'],
        [
            'back to the company’s tighter tolerance',
            tolerance(5, 10),
            'inherit',
        ],
    ])('does not loosen: %s', (_, rule, choice) => {
        expect(loosensTime(rule, choice)).toBe(false);
    });
});
