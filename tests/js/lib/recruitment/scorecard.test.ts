import { describe, expect, it } from 'vite-plus/test';

import {
    RECOMMENDATIONS,
    scaleOf,
    scorecardRows,
} from '@/lib/recruitment/scorecard';
import type { ProfileInterview } from '@/types';

describe('the scorecard', () => {
    it('numbers each level of a question from 1 to 4 with its anchor', () => {
        expect(
            scaleOf([
                'No lo demuestra',
                'Lo hace con ayuda',
                'Lo hace solo',
                'Lo enseña a otros',
            ]),
        ).toEqual([
            { value: '1', label: '1 · No lo demuestra' },
            { value: '2', label: '2 · Lo hace con ayuda' },
            { value: '3', label: '3 · Lo hace solo' },
            { value: '4', label: '4 · Lo enseña a otros' },
        ]);
    });

    it('recommends with no middle point', () => {
        expect(RECOMMENDATIONS.map((option) => option.value)).toEqual([
            'strong_no',
            'no',
            'yes',
            'strong_yes',
        ]);
    });
});

const INTERVIEW: ProfileInterview = {
    id: 'i1',
    stage: 'Entrevista',
    when: 'lun 1 dic, 12:00',
    date: '2026-12-01',
    starts: '12:00',
    ends: '13:00',
    location: 'Planta',
    meetingUrl: null,
    upcoming: true,
    interviewers: [
        { name: 'Laura Garza', status: 'shown' },
        { name: 'Jesús Treviño', status: 'pending' },
        { name: 'Arturo Leal', status: 'hidden' },
    ],
};

describe('the rows of the scorecards', () => {
    it('lists the ones read, then whoever is still to send theirs and whoever sent one still hidden', () => {
        expect(
            scorecardRows(
                [
                    {
                        who: 'Laura Garza',
                        stage: 'Entrevista',
                        recommendation: 'yes',
                        average: 3.25,
                        notes: 'Explica con orden.',
                    },
                ],
                [INTERVIEW],
            ),
        ).toEqual([
            {
                key: 'card-0',
                who: 'Laura Garza',
                stage: 'Entrevista',
                tag: { label: 'Sí', variant: 'success' },
                score: '3.3 de 4',
                notes: 'Explica con orden.',
            },
            {
                key: 'i1-0',
                who: 'Jesús Treviño',
                stage: 'Entrevista · lun 1 dic, 12:00',
                tag: { label: 'Por enviar', variant: 'secondary' },
                score: '—',
                notes: null,
            },
            {
                key: 'i1-1',
                who: 'Arturo Leal',
                stage: 'Entrevista · lun 1 dic, 12:00',
                tag: { label: 'Enviada', variant: 'secondary' },
                score: '—',
                notes: null,
            },
        ]);
    });

    it('has no rows before any interview', () => {
        expect(scorecardRows([], [])).toEqual([]);
    });
});
