import { describe, expect, it } from 'vite-plus/test';
import {
    contextLabel,
    invitationPageOf,
    invitationQuestion,
    pageContextOf,
} from '@/lib/assistant/page-context';

const ID = '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c';

describe('pageContextOf', () => {
    it('is the campaign of its page and of the pages that hang from it', () => {
        expect(pageContextOf(`/admin/acme/campaigns/${ID}`)).toEqual({
            kind: 'campaign',
            id: ID,
        });
        expect(pageContextOf(`/admin/acme/campaigns/${ID}/results`)).toEqual({
            kind: 'campaign',
            id: ID,
        });
        expect(pageContextOf(`/admin/acme/campaigns/${ID}/report`)).toEqual({
            kind: 'campaign',
            id: ID,
        });
    });

    it('is the work center of its NOM-037 page', () => {
        expect(pageContextOf(`/admin/acme/telework/centers/${ID}`)).toEqual({
            kind: 'work_center',
            id: ID,
        });
        expect(
            pageContextOf(`/admin/acme/telework/centers/${ID}/dossier`),
        ).toEqual({ kind: 'work_center', id: ID });
    });

    it('ignores the query and the hash', () => {
        expect(pageContextOf(`/admin/acme/campaigns/${ID}?tab=1#top`)).toEqual({
            kind: 'campaign',
            id: ID,
        });
    });

    it('is nothing on any other page, or when the id is not an id', () => {
        expect(pageContextOf('/admin/acme')).toBeNull();
        expect(pageContextOf('/admin/acme/campaigns')).toBeNull();
        expect(pageContextOf('/admin/acme/campaigns/nueva')).toBeNull();
        expect(pageContextOf('/admin/acme/members')).toBeNull();
        expect(pageContextOf('')).toBeNull();
    });
});

describe('contextLabel', () => {
    it('says what the page is, or that Humi sees the whole compliance', () => {
        expect(contextLabel(null)).toBe('Cumplimiento general');
        expect(contextLabel({ kind: 'campaign', id: ID })).toBe('Esta campaña');
        expect(contextLabel({ kind: 'work_center', id: ID })).toBe(
            'Este centro de trabajo',
        );
    });
});

describe('invitationPageOf', () => {
    const id = '0f8fad5b-d9cb-469f-a165-70867728950e';

    it('names the four pages where the bubble may invite', () => {
        expect(invitationPageOf('/admin/acme/campaigns')).toBe('campaigns');
        expect(invitationPageOf('/admin/acme/campaigns/?page=2')).toBe(
            'campaigns',
        );
        expect(invitationPageOf(`/admin/acme/campaigns/${id}/results`)).toBe(
            'results',
        );
        expect(invitationPageOf('/admin/acme/work-centers#top')).toBe(
            'work_centers',
        );
        expect(invitationPageOf('/admin/acme/programs')).toBe('interventions');
        expect(invitationPageOf(`/admin/acme/campaigns/${id}/program`)).toBe(
            'interventions',
        );
    });

    it('names the vacancies and Ingresos, whose invitation is the fact of Reclutamiento or Ingresos', () => {
        expect(invitationPageOf('/admin/acme/recruitment/vacancies')).toBe(
            'recruitment',
        );
        expect(
            invitationPageOf('/admin/acme/recruitment/vacancies?status=open'),
        ).toBe('recruitment');
        expect(invitationPageOf('/admin/acme/onboarding/')).toBe('onboarding');
        expect(
            invitationPageOf(`/admin/acme/recruitment/vacancies/${id}`),
        ).toBeNull();
        expect(invitationPageOf(`/admin/acme/onboarding/${id}`)).toBeNull();
    });

    it('names no other page', () => {
        expect(invitationPageOf('/admin/acme')).toBeNull();
        expect(invitationPageOf(`/admin/acme/campaigns/${id}`)).toBeNull();
        expect(invitationPageOf('/admin/acme/employees')).toBeNull();
        expect(invitationPageOf('/admin/acme/assistant')).toBeNull();
        expect(invitationPageOf('/campaigns')).toBeNull();
    });
});

describe('invitationQuestion', () => {
    it('leaves in the box the question the invitation offered, for the person to send', () => {
        expect(invitationQuestion('campaigns')).toBe(
            '¿Cómo va la participación?',
        );
        expect(invitationQuestion('results')).toBe(
            '¿Dónde está el riesgo más alto?',
        );
        expect(invitationQuestion('work_centers')).toBe(
            '¿Qué le falta a mis centros en la NOM-037?',
        );
        expect(invitationQuestion('interventions')).toBe(
            '¿Qué pendientes tengo primero?',
        );
        expect(invitationQuestion('recruitment')).toBe(
            '¿Qué tengo pendiente en reclutamiento?',
        );
        expect(invitationQuestion('onboarding')).toBe(
            '¿Qué ingresos tienen documentos pendientes?',
        );
        expect(invitationQuestion('otra')).toBeNull();
    });
});
