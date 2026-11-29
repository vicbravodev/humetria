import { describe, expect, it } from 'vite-plus/test';

import {
    careersItems,
    heroFacts,
    fieldName,
    hiddenFields,
    itemSummary,
    sectionsText,
    withoutItem,
} from '@/lib/recruitment/careers';
import type { CareersContent } from '@/types';

const content: CareersContent = {
    headline: null,
    pitch: null,
    facts: [{ value: '420', label: 'personas' }],
    values: [{ icon: 'shield', title: 'Seguridad', text: 'Primero.' }],
    benefits: ['Vales', 'Comedor'],
    steps: [{ title: 'Se postula', text: null, time: 'Unos 5 minutos' }],
    testimonials: [
        {
            id: 't1',
            text: 'Aquí crecí.',
            name: 'Martha',
            role: 'Coordinadora',
            tenure: null,
            consentAt: '2026-11-28T18:00:00+00:00',
        },
        {
            id: 't2',
            text: 'Bien.',
            name: 'Pedro',
            role: 'Operador',
            tenure: '2 años',
            consentAt: null,
        },
    ],
    coverUrl: null,
    sections: 4,
    totalSections: 7,
};

describe('careersItems', () => {
    it('gives every list its items as strings', () => {
        expect(careersItems(content, 'facts')).toEqual([
            { value: '420', label: 'personas' },
        ]);
        expect(careersItems(content, 'values')).toEqual([
            { icon: 'shield', title: 'Seguridad', text: 'Primero.' },
        ]);
        expect(careersItems(content, 'benefits')).toEqual([
            { text: 'Vales' },
            { text: 'Comedor' },
        ]);
        expect(careersItems(content, 'steps')).toEqual([
            { title: 'Se postula', text: '', time: 'Unos 5 minutos' },
        ]);
    });

    it('says consent as 1 or 0, never its date', () => {
        expect(careersItems(content, 'testimonials')).toEqual([
            {
                id: 't1',
                text: 'Aquí crecí.',
                name: 'Martha',
                role: 'Coordinadora',
                tenure: '',
                consent: '1',
            },
            {
                id: 't2',
                text: 'Bien.',
                name: 'Pedro',
                role: 'Operador',
                tenure: '2 años',
                consent: '0',
            },
        ]);
    });
});

describe('fieldName and hiddenFields', () => {
    it('names a field of a list of texts by its place alone', () => {
        expect(fieldName('benefits', 2, 'text')).toBe('benefits[2]');
        expect(fieldName('values', 1, 'title')).toBe('values[1][title]');
    });

    it('sends every item but the one being edited', () => {
        const items = careersItems(content, 'benefits');

        expect(hiddenFields('benefits', items, 0)).toEqual([
            { name: 'benefits[1]', value: 'Comedor' },
        ]);
        expect(
            hiddenFields('facts', careersItems(content, 'facts'), 1),
        ).toEqual([
            { name: 'facts[0][value]', value: '420' },
            { name: 'facts[0][label]', value: 'personas' },
        ]);
    });
});

describe('withoutItem', () => {
    it('sends the list without the item, texts as texts', () => {
        expect(
            withoutItem('benefits', careersItems(content, 'benefits'), 0),
        ).toEqual({ benefits: ['Comedor'] });
        expect(withoutItem('facts', careersItems(content, 'facts'), 0)).toEqual(
            { facts: [] },
        );
    });
});

describe('itemSummary', () => {
    it('reads each item in its list', () => {
        const [fact] = careersItems(content, 'facts');
        const [value] = careersItems(content, 'values');
        const [benefit] = careersItems(content, 'benefits');
        const [step] = careersItems(content, 'steps');
        const [testimonial] = careersItems(content, 'testimonials');

        expect(fact && itemSummary('facts', fact)).toBe('420 personas');
        expect(value && itemSummary('values', value)).toBe('Seguridad');
        expect(benefit && itemSummary('benefits', benefit)).toBe('Vales');
        expect(step && itemSummary('steps', step)).toBe(
            'Se postula · Unos 5 minutos',
        );
        expect(testimonial && itemSummary('testimonials', testimonial)).toBe(
            'Martha, Coordinadora',
        );
        expect(itemSummary('facts', {})).toBe(' ');
    });
});

describe('sectionsText', () => {
    it('counts the sections with content', () => {
        expect(sectionsText(3, 7)).toBe('3 de 7 secciones con contenido');
        expect(sectionsText(0, 1)).toBe('0 de 1 sección con contenido');
    });
});

describe('heroFacts', () => {
    const centers = [
        { value: '1', label: 'Planta Querétaro' },
        { value: '2', label: 'CEDIS Escobedo' },
    ];

    it('keeps the facts the company wrote', () => {
        const facts = [{ value: '35 años', label: 'en Querétaro' }];

        expect(heroFacts(facts, 4, centers)).toEqual(facts);
    });

    it('says what a person looks for when the company wrote none: how many vacancies are open and in how many centers', () => {
        expect(heroFacts([], 4, centers)).toEqual([
            { value: '4', label: 'vacantes abiertas' },
            { value: '2', label: 'centros de trabajo' },
        ]);
        expect(heroFacts([], 1, centers.slice(0, 1))).toEqual([
            { value: '1', label: 'vacante abierta' },
            { value: 'Planta Querétaro', label: 'centro de trabajo' },
        ]);
    });

    it('says nothing without an open vacancy', () => {
        expect(heroFacts([], 0, [])).toEqual([]);
    });
});
