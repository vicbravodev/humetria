import { describe, expect, it } from 'vite-plus/test';

import {
    addStage,
    changeStage,
    fixedStage,
    moveStage,
    removeStage,
} from '@/lib/recruitment/stages';
import type { RecruitmentStage } from '@/types';

const stage = (
    name: string,
    type: RecruitmentStage['type'],
): RecruitmentStage => ({ name, type, notifyCandidate: false });
const pipeline = [
    stage('Postulación', 'applied'),
    stage('Filtro', 'screening'),
    stage('Entrevista', 'interview'),
    stage('Contratado', 'hired'),
];
const names = (stages: RecruitmentStage[]) => stages.map((s) => s.name);

describe('editing the stages of a pipeline', () => {
    it('moves a stage one place and leaves the ends alone', () => {
        expect(names(moveStage(pipeline, 2, -1))).toEqual([
            'Postulación',
            'Entrevista',
            'Filtro',
            'Contratado',
        ]);
        expect(names(moveStage(pipeline, 1, 1))).toEqual([
            'Postulación',
            'Entrevista',
            'Filtro',
            'Contratado',
        ]);
        expect(moveStage(pipeline, 0, -1)).toBe(pipeline);
        expect(moveStage(pipeline, 3, 1)).toBe(pipeline);
    });

    it('adds an interview just before the hiring', () => {
        expect(addStage(pipeline).map((s) => s.type)).toEqual([
            'applied',
            'screening',
            'interview',
            'interview',
            'hired',
        ]);
        expect(addStage([])).toEqual([
            { name: '', type: 'interview', notifyCandidate: false },
        ]);
    });

    it('changes and removes one stage', () => {
        expect(
            changeStage(pipeline, 1, {
                name: 'Revisión',
                notifyCandidate: true,
            })[1],
        ).toEqual({
            name: 'Revisión',
            type: 'screening',
            notifyCandidate: true,
        });
        expect(names(changeStage(pipeline, 1, { name: 'Revisión' }))[2]).toBe(
            'Entrevista',
        );
        expect(names(removeStage(pipeline, 1))).toEqual([
            'Postulación',
            'Entrevista',
            'Contratado',
        ]);
    });

    it('keeps the postulación and the contratación fixed', () => {
        expect(pipeline.map(fixedStage)).toEqual([true, false, false, true]);
    });
});
