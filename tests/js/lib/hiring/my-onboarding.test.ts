import { describe, expect, it } from 'vite-plus/test';
import {
    beneficiariesTotal,
    curpGender,
    firstOpenStep,
    owedDocuments,
    myOnboardingSteps,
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

describe('myOnboardingSteps', () => {
    const owing = {
        owed: 2,
        data: false,
        beneficiaries: false,
        contract: { printable: false, acknowledged: false },
    };

    it('names the four steps with how each stands', () => {
        expect(myOnboardingSteps(owing)).toEqual([
            {
                key: 'documents',
                title: '1. Sus documentos',
                status: '2 por subir',
                done: false,
                tone: 'todo',
            },
            {
                key: 'data',
                title: '2. Sus datos para el contrato',
                status: 'Falta',
                done: false,
                tone: 'todo',
            },
            {
                key: 'beneficiaries',
                title: '3. Sus beneficiarios',
                status: 'Falta',
                done: false,
                tone: 'todo',
            },
            {
                key: 'contract',
                title: '4. Su contrato',
                status: 'Aún no está listo',
                done: false,
                tone: 'waiting',
            },
        ]);
    });

    it('says when each is done, and what the contract waits for', () => {
        const steps = myOnboardingSteps({
            owed: 0,
            data: true,
            beneficiaries: true,
            contract: { printable: true, acknowledged: false },
        });

        expect(steps.map((step) => step.status)).toEqual([
            'Listo',
            'Listo',
            'Listo',
            'Falta su acuse',
        ]);
        expect(
            myOnboardingSteps({
                ...owing,
                owed: 1,
                contract: { printable: true, acknowledged: true },
            }).map((step) => step.status),
        ).toEqual(['1 por subir', 'Falta', 'Falta', 'Listo']);
    });
});

describe('firstOpenStep', () => {
    it('opens the first step still pending, and the contract once everything is done', () => {
        const steps = myOnboardingSteps({
            owed: 0,
            data: true,
            beneficiaries: false,
            contract: { printable: false, acknowledged: false },
        });

        expect(firstOpenStep(steps)).toBe(2);
        expect(
            firstOpenStep(steps.map((step) => ({ ...step, done: true }))),
        ).toBe(3);
    });
});

describe('owedDocuments', () => {
    it('counts the required documents still to hand in or sent back, never an optional one', () => {
        const doc = (
            status: 'pending' | 'rejected' | 'uploaded' | 'accepted',
            required = true,
        ) => ({
            id: status,
            name: status,
            required,
            status,
            rejection: null,
        });

        expect(
            owedDocuments([
                doc('pending'),
                doc('rejected'),
                doc('uploaded'),
                doc('accepted'),
                doc('pending', false),
            ]),
        ).toBe(2);
    });
});

describe('myOnboardingSteps tone', () => {
    it('marks what waits on the person as to do, what waits on RH as waiting, and what is done', () => {
        expect(
            myOnboardingSteps({
                owed: 0,
                data: false,
                beneficiaries: true,
                contract: { printable: false, acknowledged: false },
            }).map((step) => step.tone),
        ).toEqual(['done', 'todo', 'done', 'waiting']);
    });
});
