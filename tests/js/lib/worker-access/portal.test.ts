import { describe, expect, it } from 'vite-plus/test';

import { elsewhere, splitSections } from '@/lib/worker-access/portal';
import type { WorkerSection } from '@/types';

const section = (key: string, pending: number | null): WorkerSection => ({
    key,
    label: key,
    description: '',
    href: `/me/acme/${key}`,
    pending,
});

describe('splitSections', () => {
    it('puts what waits for the person first, and the rest as their tools, each in its order', () => {
        const { waiting, tools } = splitSections([
            section('attendance', null),
            section('survey', 1),
            section('vacations', 0),
            section('engagement', 2),
        ]);

        expect(waiting.map((s) => s.key)).toEqual(['survey', 'engagement']);
        expect(tools.map((s) => s.key)).toEqual(['attendance', 'vacations']);
    });

    it('has nothing waiting when no tool counts anything', () => {
        expect(splitSections([section('team', null)]).waiting).toEqual([]);
        expect(splitSections([])).toEqual({ waiting: [], tools: [] });
    });
});

describe('elsewhere', () => {
    it('leaves out the tools that lead to the page the person is on, in their order', () => {
        const here = section('agreement', 1);
        const sections = [
            section('attendance', 1),
            here,
            section('vacations', null),
        ];

        expect(elsewhere(sections, here.href).map((s) => s.key)).toEqual([
            'attendance',
            'vacations',
        ]);
        expect(elsewhere(sections, '/me/acme/punch')).toEqual(sections);
    });

    it('leaves out «Marcar» on Marcar while nothing waits: it leads to the Inicio and counts nothing', () => {
        const idle: WorkerSection = {
            key: 'attendance',
            label: 'Marcar',
            description: 'Su entrada y su salida',
            href: '/me/acme/punch',
            pending: null,
        };

        expect(elsewhere([idle], '/me/acme/punch')).toEqual([]);
        expect(splitSections([idle]).waiting).toEqual([]);
    });
});
