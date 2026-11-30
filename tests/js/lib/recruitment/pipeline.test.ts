import { describe, expect, it } from 'vite-plus/test';

import {
    ageText,
    boardQuery,
    knockoutReason,
    knockoutText,
    moveTargets,
    moreQuery,
} from '@/lib/recruitment/pipeline';
import type { PipelineCard, PipelineLane } from '@/types';

const card = (overrides: Partial<PipelineCard> = {}): PipelineCard => ({
    id: 'a1',
    candidateId: 'c1',
    name: 'Rogelio Cantú',
    source: 'Página de empleos',
    stageId: 's-applied',
    next: { text: 'Por revisar', icon: 'review' },
    score: null,
    knockout: false,
    days: 2,
    late: false,
    ...overrides,
});

const lane = (id: string, type: PipelineLane['type']): PipelineLane => ({
    id,
    name: id,
    type,
    count: 0,
    cards: [],
    more: 0,
});

const lanes = [
    lane('s-applied', 'applied'),
    lane('s-screening', 'screening'),
    lane('s-interview', 'interview'),
    lane('s-offer', 'offer'),
    lane('s-hired', 'hired'),
];

describe('boardQuery', () => {
    it('leaves out what is the default', () => {
        expect(
            boardQuery({
                view: 'active',
                q: '',
                knockout: false,
                stage: null,
                page: 1,
            }),
        ).toEqual({});
        expect(
            boardQuery({
                view: 'rejected',
                q: 'itzel',
                knockout: true,
                stage: 's-applied',
                page: 2,
            }),
        ).toEqual({
            view: 'rejected',
            q: 'itzel',
            knockout: '1',
            stage: 's-applied',
            page: '2',
        });
    });
});

describe('moreQuery', () => {
    const query = {
        view: 'active' as const,
        q: '',
        knockout: false,
        stage: 's-applied',
        page: 2,
    };

    it('asks for one more page of the lane in focus', () => {
        expect(moreQuery(query, 's-applied')).toEqual({
            stage: 's-applied',
            page: '3',
        });
    });

    it('starts another lane at its second page', () => {
        expect(moreQuery(query, 's-screening')).toEqual({
            stage: 's-screening',
            page: '2',
        });
    });
});

describe('ageText', () => {
    it('says how long ago it applied in the first stage', () => {
        expect(ageText(card({ days: 0 }), 'applied')).toBe('Hoy');
        expect(ageText(card({ days: 1 }), 'applied')).toBe('Hace 1 día');
        expect(ageText(card({ days: 6 }), 'applied')).toBe('Hace 6 días');
    });

    it('says how long it has been in any other stage', () => {
        expect(ageText(card({ days: 0 }), 'interview')).toBe(
            'En etapa desde hoy',
        );
        expect(ageText(card({ days: 1 }), 'interview')).toBe('En etapa 1 día');
        expect(ageText(card({ days: 3 }), 'screening')).toBe('En etapa 3 días');
    });
});

describe('moveTargets', () => {
    it('never offers the offer nor the hire, nor the stage it is in', () => {
        expect(moveTargets(lanes, card(), 'active').map((l) => l.id)).toEqual([
            's-screening',
            's-interview',
        ]);
    });

    it('returns a rejected one to any stage, its own too', () => {
        expect(moveTargets(lanes, card(), 'rejected').map((l) => l.id)).toEqual(
            ['s-applied', 's-screening', 's-interview'],
        );
    });

    it('moves neither a withdrawn one nor a hired one', () => {
        expect(moveTargets(lanes, card(), 'withdrawn')).toEqual([]);
        expect(
            moveTargets(lanes, card({ stageId: 's-hired' }), 'active'),
        ).toEqual([]);
    });
});

describe('knockoutText', () => {
    it('counts them', () => {
        expect(knockoutText(1)).toBe(
            '1 postulación no cumple un requisito indispensable.',
        );
        expect(knockoutText(4)).toBe(
            '4 postulaciones no cumplen un requisito indispensable.',
        );
    });
});

describe('knockoutReason', () => {
    it('names the questions that knock out, or nothing without them', () => {
        expect(knockoutReason([])).toBe('');
        expect(
            knockoutReason(['¿Cuenta con DC-3?', '¿Vive en Monterrey?']),
        ).toBe(
            'Su respuesta a «¿Cuenta con DC-3?» o a «¿Vive en Monterrey?» las descarta.',
        );
    });
});
