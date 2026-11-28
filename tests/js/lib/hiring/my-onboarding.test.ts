import { describe, expect, it } from 'vite-plus/test';
import {
    beneficiariesTotal,
    curpGender,
    owedText,
} from '@/lib/hiring/my-onboarding';

describe('curpGender', () => {
    it('reads the gender at position 11 of a whole CURP, in any case', () => {
        expect(curpGender('GODE561231HDFRRN00')).toBe('hombre');
        expect(curpGender('hegg560427mvzrrl04')).toBe('mujer');
        expect(curpGender('PEXA010101XNLRRNA7')).toBe('no binario');
    });

    it('says nothing until the CURP is whole, or of a letter it does not know', () => {
        expect(curpGender('GODE561231H')).toBeNull();
        expect(curpGender('GODE561231ZDFRRN00')).toBeNull();
        expect(curpGender('')).toBeNull();
    });
});

describe('beneficiariesTotal', () => {
    it('adds the shares, a blank or a word counting as nothing', () => {
        expect(beneficiariesTotal(['60', '40'])).toBe(100);
        expect(beneficiariesTotal(['60', '', 'x'])).toBe(60);
        expect(beneficiariesTotal([])).toBe(0);
    });
});

describe('owedText', () => {
    it('says what the person still owes, joined as Spanish says it', () => {
        expect(
            owedText(2, {
                data: true,
                beneficiaries: true,
                acknowledgement: false,
            }),
        ).toBe('Le faltan 2 documentos, sus datos y sus beneficiarios.');
        expect(
            owedText(1, {
                data: false,
                beneficiaries: true,
                acknowledgement: false,
            }),
        ).toBe('Le falta 1 documento y sus beneficiarios.');
        expect(
            owedText(0, {
                data: true,
                beneficiaries: false,
                acknowledgement: false,
            }),
        ).toBe('Le faltan sus datos.');
    });

    it('names the acknowledgement of the contract last, as the artboard says it', () => {
        expect(
            owedText(2, {
                data: false,
                beneficiaries: true,
                acknowledgement: true,
            }),
        ).toBe(
            'Le faltan 2 documentos, sus beneficiarios y el acuse de su contrato.',
        );
        expect(
            owedText(0, {
                data: false,
                beneficiaries: false,
                acknowledgement: true,
            }),
        ).toBe('Le falta el acuse de su contrato.');
    });

    it('says when nothing is owed', () => {
        expect(
            owedText(0, {
                data: false,
                beneficiaries: false,
                acknowledgement: false,
            }),
        ).toBe('Ya entregó todo. Recursos Humanos lo está revisando.');
    });
});
