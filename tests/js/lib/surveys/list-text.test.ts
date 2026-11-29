import { describe, expect, it } from 'vite-plus/test';

import {
    anonymousMinimumFact,
    applicationsCount,
    applicationsNote,
    emptyTabText,
    modeLabel,
    ownerLine,
    surveyListQuery,
    versionLabel,
} from '@/lib/surveys/list-text';

const row = {
    owner: 'Jorge Salinas',
    mine: false,
    sharedWithMe: false,
    shares: 0,
};

describe('the text of a row of surveys', () => {
    it('names the mode', () => {
        expect(modeLabel('anonymous')).toBe('Anónima');
        expect(modeLabel('identified')).toBe('Identificada');
    });

    it('names the latest version and whether it is a draft', () => {
        expect(versionLabel(2, false)).toBe('Versión 2');
        expect(versionLabel(3, true)).toBe('Versión 3 · Borrador');
    });

    it('counts the applications in the singular and the plural', () => {
        expect(applicationsCount(0)).toBe('0 aplicaciones');
        expect(applicationsCount(1)).toBe('1 aplicación');
        expect(applicationsCount(6)).toBe('6 aplicaciones');
    });

    it('says which applications are open or scheduled', () => {
        expect(
            applicationsNote({ applications: 0, open: 0, scheduled: 0 }),
        ).toBe('Sin aplicaciones');
        expect(
            applicationsNote({ applications: 6, open: 1, scheduled: 1 }),
        ).toBe('1 abierta, 1 programada');
        expect(
            applicationsNote({ applications: 2, open: 2, scheduled: 0 }),
        ).toBe('2 abiertas');
        expect(
            applicationsNote({ applications: 3, open: 0, scheduled: 2 }),
        ).toBe('2 programadas');
        expect(
            applicationsNote({ applications: 1, open: 0, scheduled: 0 }),
        ).toBe('Ninguna abierta');
    });

    it('says who made it, from the eyes of the person', () => {
        expect(ownerLine({ ...row, mine: true, shares: 2 })).toEqual({
            owner: 'Tú',
            note: 'Compartida con 2',
            short: 'creada por ti',
        });
        expect(ownerLine({ ...row, mine: true })).toEqual({
            owner: 'Tú',
            note: 'Sin compartir',
            short: 'creada por ti',
        });
        expect(ownerLine({ ...row, sharedWithMe: true })).toEqual({
            owner: 'Jorge Salinas',
            note: 'Te la compartió',
            short: 'de Jorge Salinas',
        });
        expect(ownerLine(row)).toEqual({
            owner: 'Jorge Salinas',
            note: '',
            short: 'de Jorge Salinas',
        });
        expect(ownerLine({ ...row, owner: null })).toEqual({
            owner: 'Sin creador',
            note: 'Quien la creó ya no está en la empresa',
            short: 'sin creador',
        });
    });
});

describe('the minimum of the anonymous surveys', () => {
    it('says the minimum per group, or warns there is none', () => {
        expect(anonymousMinimumFact(5)).toBe(
            'En las anónimas, cada grupo con 5 respuestas o más',
        );
        expect(anonymousMinimumFact(1)).toBe(
            'En las anónimas no hay mínimo por grupo',
        );
    });
});

describe('the address of the list', () => {
    it('carries only what differs from every survey, unsearched', () => {
        expect(surveyListQuery({ q: '  ', tab: 'all' })).toEqual({});
        expect(surveyListQuery({ q: ' comedor ', tab: 'mine' })).toEqual({
            q: 'comedor',
            tab: 'mine',
        });
    });
});

describe('an empty tab', () => {
    it('says what fills it and how, when nothing was searched', () => {
        expect(emptyTabText({ q: '', tab: 'shared' })).toBe(
            'Nadie ha compartido una encuesta contigo. Cuando alguien lo haga, aparecerá aquí.',
        );
        expect(emptyTabText({ q: '', tab: 'mine' })).toBe(
            'Aún no creas una encuesta. Empieza con «Nueva encuesta» o con una plantilla.',
        );
        expect(emptyTabText({ q: '', tab: 'all' })).toBe(
            'Aún no hay encuestas. Empieza con «Nueva encuesta» o con una plantilla.',
        );
    });

    it('says nothing matched what was searched', () => {
        expect(emptyTabText({ q: ' comedor ', tab: 'mine' })).toBe(
            'Ninguna encuesta coincide con «comedor».',
        );
    });
});
