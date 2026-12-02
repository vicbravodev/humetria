import { describe, expect, it } from 'vite-plus/test';

import {
    aiBreakdown,
    aiPrivacyLine,
    applicationLine,
    averageText,
    consentLine,
    dispositionTag,
    offerLine,
    profileLead,
    recommendationTag,
    requestLine,
    verdictTag,
} from '@/lib/recruitment/candidate';
import type { ProfileAi, ProfileConsent, ProfilePrivacy } from '@/types';

const AI: ProfileAi = {
    when: '19 nov',
    model: 'claude-2026-10',
    requestedBy: 'Laura Garza',
    met: 2,
    of: 5,
    partial: 1,
    notMet: 1,
    noData: 1,
    criteria: [],
};

describe('tags', () => {
    it('names each state of an application, a verdict and a recommendation', () => {
        expect(dispositionTag('active')).toEqual({
            label: 'Activa',
            variant: 'default',
        });
        expect(dispositionTag('withdrawn').label).toBe('Retirada');
        expect(verdictTag('meets')).toEqual({
            label: 'Cumple',
            variant: 'success',
        });
        expect(verdictTag('partial').label).toBe('Parcial');
        expect(verdictTag('does_not_meet').label).toBe('No cumple');
        expect(verdictTag('no_data').label).toBe('Sin dato');
        expect(recommendationTag('strong_yes').label).toBe(
            'Definitivamente sí',
        );
        expect(recommendationTag('no').variant).toBe('warning');
    });
});

describe('applicationLine', () => {
    it('says where an active application is, and when the others came', () => {
        expect(
            applicationLine({
                stage: 'Filtro',
                disposition: 'active',
                appliedOn: '2026-11-18',
            }),
        ).toBe('En Filtro · desde el 18 de noviembre de 2026');
        expect(
            applicationLine({
                stage: 'Filtro',
                disposition: 'withdrawn',
                appliedOn: '2026-05-02',
            }),
        ).toBe('Filtro · se postuló el 2 de mayo de 2026');
    });
});

describe('aiBreakdown', () => {
    it('counts what is not met, and says nothing when all is', () => {
        expect(aiBreakdown(AI)).toBe('1 parcial · 1 no cumple · 1 sin dato');
        expect(
            aiBreakdown({ ...AI, partial: 0, notMet: 0, noData: 0, met: 5 }),
        ).toBe('');
    });
});

describe('averageText', () => {
    it('says the average out of four, or a dash', () => {
        expect(averageText(3.25)).toBe('3.3 de 4');
        expect(averageText(3)).toBe('3 de 4');
        expect(averageText(null)).toBe('—');
    });
});

describe('consentLine', () => {
    it('says what the person accepted, under which notice', () => {
        expect(
            consentLine({
                purpose: 'process',
                version: 3,
                givenOn: '2026-11-18',
                revoked: false,
            }),
        ).toBe(
            'Proceso de selección: aceptó el 18 de noviembre de 2026 (aviso versión 3).',
        );
        expect(
            consentLine({
                purpose: 'talent_pool',
                version: 3,
                givenOn: '2026-11-18',
                revoked: true,
            }),
        ).toBe(
            'Bolsa de talento: aceptó el 18 de noviembre de 2026 y luego lo retiró (aviso versión 3).',
        );
        expect(
            consentLine({
                purpose: 'whatsapp',
                version: 3,
                givenOn: '2026-11-18',
                revoked: false,
            }),
        ).toBe(
            'Avisos por WhatsApp: aceptó el 18 de noviembre de 2026 (aviso versión 3).',
        );
    });

    it('says whether the person opposed the AI after its notice', () => {
        const notice: Omit<ProfileConsent, 'revoked'> = {
            purpose: 'ai_assessment_notice',
            version: 2,
            givenOn: '2026-11-18',
        };

        expect(consentLine({ ...notice, revoked: false })).toBe(
            'IA de apoyo: se le avisó el 18 de noviembre de 2026 y no se opuso (aviso versión 2).',
        );
        expect(consentLine({ ...notice, revoked: true })).toBe(
            'IA de apoyo: se le avisó el 18 de noviembre de 2026 y se opuso (aviso versión 2).',
        );
    });
});

describe('aiPrivacyLine', () => {
    it.each([
        ['allowed', 'La IA puede leer su CV: se le avisó y no se opuso.'],
        ['opposed', 'Se opuso a la evaluación con IA: su CV no se evalúa.'],
        [
            'pending',
            'Aún no le llega el aviso de la IA: su CV no se evalúa hasta entonces.',
        ],
    ] satisfies [ProfilePrivacy['ai'], string][])('says %s', (state, line) => {
        expect(aiPrivacyLine(state)).toBe(line);
    });
});

describe('requestLine', () => {
    it('names the ARCO request and when it is due', () => {
        expect(
            requestLine({
                id: 'r',
                type: 'rectification',
                dueOn: '2026-12-15',
            }),
        ).toBe('Rectificación · vence el 15 de diciembre de 2026');
    });
});

describe('offerLine', () => {
    it('says the version, its state, the salary and the start', () => {
        expect(
            offerLine({
                version: 2,
                status: 'sent',
                salaryCents: 1_850_000,
                salaryUnit: 'MONTH',
                startOn: '2026-12-07',
            }),
        ).toBe(
            'Versión 2 · Enviada · $18,500.00\u00A0MXN al mes · entra el 7 de diciembre de 2026',
        );
    });
});

describe('profileLead', () => {
    const offer = {
        version: 1,
        status: 'sent',
        salaryCents: 40_000,
        salaryUnit: 'DAY',
        startOn: '2026-12-12',
    };

    it('leads with the step the stage asks for: hire an accepted offer, look at one in play, open the file of a hire', () => {
        expect(profileLead({ offer, hire: true, onboardingUrl: null })).toBe(
            'hire',
        );
        expect(profileLead({ offer, hire: false, onboardingUrl: null })).toBe(
            'offer',
        );
        expect(
            profileLead({
                offer: { ...offer, status: 'pending_approval' },
                hire: false,
                onboardingUrl: null,
            }),
        ).toBe('offer');
        expect(
            profileLead({
                offer: { ...offer, status: 'accepted' },
                hire: false,
                onboardingUrl: '/admin/acme/onboarding/files/1',
            }),
        ).toBe('onboarding');
    });

    it('leaves the usual actions while no offer is in play', () => {
        expect(
            profileLead({ offer: null, hire: false, onboardingUrl: null }),
        ).toBeNull();
        expect(
            profileLead({
                offer: { ...offer, status: 'declined' },
                hire: false,
                onboardingUrl: null,
            }),
        ).toBeNull();
    });
});

describe('profileLead for whoever does not make offers', () => {
    it('keeps the usual actions while an offer is in play: «Ver oferta» would lead nowhere for them', () => {
        expect(
            profileLead({
                offer: {
                    version: 1,
                    status: 'sent',
                    salaryCents: 40_000,
                    salaryUnit: 'DAY',
                    startOn: '2026-12-12',
                },
                hire: false,
                onboardingUrl: null,
                seesOffers: false,
            }),
        ).toBeNull();
    });
});

describe('applicationLine once the offer was accepted', () => {
    it('says the candidate accepted it, as the header does, instead of the stage', () => {
        expect(
            applicationLine(
                {
                    stage: 'Oferta',
                    disposition: 'active',
                    appliedOn: '2026-11-21',
                },
                true,
            ),
        ).toBe('Aceptó la oferta · desde el 21 de noviembre de 2026');
    });
});
