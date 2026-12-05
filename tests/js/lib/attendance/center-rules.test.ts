import { describe, expect, it } from 'vitest';
import {
    centerRulesLine,
    isRuleChoice,
    loosens,
    placeRulesSent,
    ruleChoices,
    ruleChoiceOf,
    ruleState,
    rulesWith,
} from '@/lib/attendance/center-rules';
import type { CenterRule } from '@/types';

const OUT: CenterRule = { key: 'out_of_zone', own: null, company: 'block' };
const ONSITE: CenterRule = {
    key: 'require_qr_onsite',
    own: false,
    company: true,
};
const BREAKS: CenterRule = {
    key: 'require_qr_breaks',
    own: null,
    company: false,
};
const ITEMS = [OUT, ONSITE, BREAKS];
const READY = { allowed: true, zones: 2 };

describe('ruleState', () => {
    it('is inherited with nothing of its own, and its own otherwise', () => {
        expect(ruleState(OUT, READY)).toEqual({
            state: 'inherited',
            value: 'Bloquear la marca',
            note: null,
        });
        expect(ruleState(ONSITE, READY)).toEqual({
            state: 'own',
            value: 'No pedir el QR',
            note: 'La empresa: pedir el QR.',
        });
    });

    it('is locked to the company’s while the company does not let its centers, saying what it keeps unapplied', () => {
        expect(ruleState(ONSITE, { ...READY, allowed: false })).toEqual({
            state: 'locked',
            value: 'Pedir el QR',
            note: 'Guardada sin aplicar: no pedir el QR. La política de la empresa no deja que los centros la cambien.',
        });
        expect(ruleState(OUT, { ...READY, allowed: false }).note).toBe(
            'La política de la empresa no deja que los centros la cambien.',
        );
    });

    it('locks the QR of a center without zones: it is asked on every mark (criterio 4.2.1)', () => {
        expect(ruleState(BREAKS, { ...READY, zones: 0 })).toEqual({
            state: 'locked',
            value: 'Pedir el QR',
            note: 'Sin zonas, el QR se pide en toda marca: nada más prueba dónde está la persona.',
        });
        expect(ruleState(OUT, { ...READY, zones: 0 }).state).toBe('inherited');
    });

    it('says the QR is asked in a center without zones even while the company does not let its centers, and what it keeps', () => {
        expect(
            ruleState(ONSITE, { ...READY, zones: 0, allowed: false }),
        ).toEqual({
            state: 'locked',
            value: 'Pedir el QR',
            note: 'Sin zonas, el QR se pide en toda marca: nada más prueba dónde está la persona. Guardada sin aplicar: no pedir el QR.',
        });
        expect(
            ruleState(BREAKS, { ...READY, zones: 0, allowed: false }).value,
        ).toBe('Pedir el QR');
    });
});

describe('the choices', () => {
    it('offers the company’s value first, then each own value', () => {
        expect(ruleChoices(OUT)).toEqual([
            { value: 'inherit', label: 'Como la empresa' },
            { value: 'block', label: 'Bloquear la marca' },
            { value: 'allow_and_flag', label: 'Permitir y señalar' },
        ]);
        expect(ruleChoices(BREAKS).map((choice) => choice.value)).toEqual([
            'inherit',
            'yes',
            'no',
        ]);
        expect(isRuleChoice(OUT, 'allow_and_flag')).toBe(true);
        expect(isRuleChoice(OUT, 'yes')).toBe(false);
        expect(ruleChoiceOf(OUT)).toBe('inherit');
        expect(ruleChoiceOf(ONSITE)).toBe('no');
    });

    it('sends the three rules with the one changed, empty to inherit', () => {
        expect(rulesWith(ITEMS, 'require_qr_breaks', 'yes')).toEqual({
            out_of_zone: '',
            require_qr_onsite: '0',
            require_qr_breaks: '1',
        });
        expect(rulesWith(ITEMS, 'require_qr_onsite', 'inherit')).toEqual({
            out_of_zone: '',
            require_qr_onsite: '',
            require_qr_breaks: '',
        });
        expect(rulesWith(ITEMS, 'out_of_zone', 'allow_and_flag')).toEqual({
            out_of_zone: 'allow_and_flag',
            require_qr_onsite: '0',
            require_qr_breaks: '',
        });
    });
});

describe('loosens', () => {
    it('is allowing out of zone, or no longer asking a QR, against what is in effect', () => {
        expect(loosens(OUT, 'allow_and_flag')).toBe(true);
        expect(loosens(OUT, 'block')).toBe(false);
        expect(loosens(BREAKS, 'no')).toBe(false);
        expect(loosens(BREAKS, 'yes')).toBe(false);
        expect(loosens({ ...BREAKS, own: true }, 'inherit')).toBe(true);
        expect(loosens(ONSITE, 'inherit')).toBe(false);
        expect(
            loosens(
                { key: 'out_of_zone', own: 'block', company: 'allow_and_flag' },
                'inherit',
            ),
        ).toBe(true);
    });
});

describe('centerRulesLine', () => {
    it('counts the centers with rules of their own, says when they are kept unapplied, and who moves it', () => {
        expect(
            centerRulesLine({ allowed: true, canChange: true, centers: 0 }),
        ).toBe('Ningún centro tiene reglas propias.');
        expect(
            centerRulesLine({ allowed: true, canChange: false, centers: 1 }),
        ).toBe('1 centro tiene reglas propias. Solo el dueño lo cambia.');
        expect(
            centerRulesLine({ allowed: false, canChange: true, centers: 2 }),
        ).toBe(
            '2 centros tienen reglas propias guardadas que no se aplican: marcan con esta política.',
        );
    });
});

describe('placeRulesSent', () => {
    it('sends the rules of zone and QR as they are, and empty in the field, where the server keeps them', () => {
        expect(placeRulesSent(ITEMS, false)).toEqual({
            out_of_zone: '',
            require_qr_onsite: '0',
            require_qr_breaks: '',
        });
        expect(
            placeRulesSent(
                [
                    {
                        key: 'out_of_zone',
                        own: 'allow_and_flag',
                        company: 'block',
                    },
                ],
                false,
            ),
        ).toMatchObject({ out_of_zone: 'allow_and_flag' });
        expect(placeRulesSent(ITEMS, true)).toEqual({
            out_of_zone: '',
            require_qr_onsite: '',
            require_qr_breaks: '',
        });
    });
});
