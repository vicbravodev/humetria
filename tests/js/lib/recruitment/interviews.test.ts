import { describe, expect, it } from 'vite-plus/test';

import {
    interviewFieldValues,
    kitAction,
    kitLine,
    nextInterview,
} from '@/lib/recruitment/interviews';
import type { ProfileInterview, ProfileScheduling } from '@/types';

const HELD: ProfileInterview = {
    id: 'held',
    stage: 'Entrevista',
    when: 'lun 23 nov, 10:00',
    date: '2026-11-23',
    starts: '10:00',
    ends: '11:00',
    location: null,
    meetingUrl: 'https://meet.example.com/abc',
    upcoming: false,
    interviewers: [],
};
const COMING: ProfileInterview = {
    ...HELD,
    id: 'coming',
    date: '2026-12-01',
    starts: '12:00',
    ends: '13:00',
    location: 'Planta Escobedo',
    meetingUrl: null,
    upcoming: true,
};
const SCHEDULING: ProfileScheduling = { stageId: 's', stages: [], team: [] };

describe('the interview sheet', () => {
    it('starts empty for a new interview, and from the interview it moves', () => {
        expect(interviewFieldValues(null)).toEqual({
            date: '',
            starts: '',
            ends: '',
            location: '',
            meetingUrl: '',
        });
        expect(interviewFieldValues(COMING)).toEqual({
            date: '2026-12-01',
            starts: '12:00',
            ends: '13:00',
            location: 'Planta Escobedo',
            meetingUrl: '',
        });
        expect(interviewFieldValues(HELD).meetingUrl).toBe(
            'https://meet.example.com/abc',
        );
    });

    it('moves the next interview still to come, only while the application is in the process', () => {
        expect(nextInterview([HELD, COMING], SCHEDULING)).toBe(COMING);
        expect(nextInterview([HELD], SCHEDULING)).toBeNull();
        expect(nextInterview([HELD, COMING], null)).toBeNull();
    });

    it('never moves one that someone already scored', () => {
        const scored: ProfileInterview = {
            ...COMING,
            interviewers: [{ name: 'Laura Garza', status: 'hidden' }],
        };

        expect(nextInterview([scored], SCHEDULING)).toBeNull();
    });
});

describe('the kits of the vacancy', () => {
    const kit = (count: number, locked: boolean) => ({
        stageId: 's',
        stage: 'Entrevista',
        locked,
        questions: Array.from({ length: count }, (_, index) => ({
            id: `q${index}`,
            criterionId: 'c',
            text: 'Pregunta',
            anchors: ['1', '2', '3', '4'],
        })),
    });

    it('counts the questions and says when the kit is fixed', () => {
        expect(kitLine(kit(0, false))).toBe('Sin preguntas');
        expect(kitLine(kit(1, false))).toBe('1 pregunta');
        expect(kitLine(kit(3, true))).toBe(
            '3 preguntas · fijo: ya tiene evaluaciones',
        );
    });

    it('writes an open kit and only reads a fixed one', () => {
        expect(kitAction(kit(0, false))).toBe('Armar kit');
        expect(kitAction(kit(2, false))).toBe('Editar kit');
        expect(kitAction(kit(2, true))).toBe('Ver kit');
    });
});
