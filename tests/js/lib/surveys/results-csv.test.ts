import { describe, expect, it } from 'vite-plus/test';

import { resultsCsvUrl } from '@/lib/surveys/results-csv';
import type { SurveyResultsApplication } from '@/types';

const survey = {
    id: 'srv-1',
    name: 'Capacitación',
    mode: 'anonymous' as const,
};
const application: SurveyResultsApplication = {
    id: 'app-1',
    name: 'Montacargas',
    status: 'closed',
    entry: 'roster',
    closesOn: '5 de diciembre',
    fields: [],
};

describe('resultsCsvUrl', () => {
    it('downloads an application with the cut on screen', () => {
        const scope = { kind: 'application' as const, application };

        expect(
            resultsCsvUrl('acme', {
                available: true,
                survey,
                scope,
                cut: null,
            }),
        ).toBe('/admin/acme/surveys/srv-1/applications/app-1/export');
        expect(
            resultsCsvUrl('acme', {
                available: true,
                survey,
                scope,
                cut: 'area',
            }),
        ).toBe('/admin/acme/surveys/srv-1/applications/app-1/export?cut=area');
    });

    it('downloads a sum with its field and value', () => {
        const scope = {
            kind: 'pool' as const,
            field: { key: 'f_teacher1', label: 'Instructor' },
            value: 'Laura Pérez',
            fields: [],
            applications: [],
        };

        expect(
            resultsCsvUrl('acme', {
                available: true,
                survey,
                scope,
                cut: null,
            }),
        ).toBe(
            '/admin/acme/surveys/srv-1/export?field=f_teacher1&value=Laura+P%C3%A9rez',
        );
        expect(
            resultsCsvUrl('acme', {
                available: true,
                survey,
                scope: { ...scope, value: null },
                cut: null,
            }),
        ).toBeNull();
        expect(
            resultsCsvUrl('acme', {
                available: true,
                survey,
                scope: { ...scope, field: null },
                cut: null,
            }),
        ).toBeNull();
    });

    it('offers nothing while there is nothing to read', () => {
        expect(
            resultsCsvUrl('acme', {
                available: false,
                survey,
                scope: { kind: 'application', application },
                cut: null,
            }),
        ).toBeNull();
    });
});
