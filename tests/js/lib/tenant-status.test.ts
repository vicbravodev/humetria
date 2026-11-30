import { describe, expect, it } from 'vite-plus/test';

import {
    activationCopy,
    companiesQuery,
    companiesSummary,
    ownerAction,
    tenantsFiltered,
    tenantStatusVariant,
    trialLabel,
} from '@/lib/tenant-status';
import type { TenantRow } from '@/types';

const variants: [
    TenantRow['status'],
    'default' | 'secondary' | 'outline' | 'destructive',
][] = [
    ['active', 'default'],
    ['trial', 'default'],
    ['not_started', 'outline'],
    ['trial_ended', 'destructive'],
    ['expired', 'destructive'],
    ['read_only', 'secondary'],
    ['suspended', 'destructive'],
    ['archived', 'outline'],
];

describe('tenantStatusVariant', () => {
    it.each(variants)('shows %s as %s', (status, variant) => {
        expect(tenantStatusVariant(status)).toBe(variant);
    });
});

const restricted: TenantRow['status'][] = [
    'read_only',
    'suspended',
    'archived',
];

const activations: {
    status: TenantRow['status'];
    action: string;
    title: string;
    submit: string;
}[] = [
    {
        status: 'not_started',
        action: 'Activar',
        title: 'Activar empresa',
        submit: 'Activar',
    },
    {
        status: 'trial',
        action: 'Activar',
        title: 'Activar empresa',
        submit: 'Activar',
    },
    {
        status: 'active',
        action: 'Cambiar vigencia',
        title: 'Cambiar vigencia',
        submit: 'Guardar',
    },
    {
        status: 'trial_ended',
        action: 'Reactivar',
        title: 'Reactivar empresa',
        submit: 'Reactivar',
    },
    {
        status: 'expired',
        action: 'Reactivar',
        title: 'Reactivar empresa',
        submit: 'Reactivar',
    },
    ...restricted.map((status) => ({
        status,
        action: 'Reactivar',
        title: 'Reactivar empresa',
        submit: 'Reactivar',
    })),
];

describe('activationCopy', () => {
    it.each(activations)(
        'offers $status companies "$action"',
        ({ status, ...copy }) => {
            expect(activationCopy(status)).toEqual(copy);
        },
    );
});

describe('ownerAction', () => {
    it('invites an owner when the company has none, and changes it otherwise', () => {
        expect(ownerAction(null)).toBe('Invitar owner');
        expect(ownerAction({ name: 'Ana Pérez', email: 'ana@acme.mx' })).toBe(
            'Cambiar owner',
        );
    });
});

describe('trialLabel', () => {
    it.each([
        [1, 'Prueba · último día'],
        [2, 'Prueba · quedan 2 días'],
        [14, 'Prueba · quedan 14 días'],
    ])('says %i days left as "%s"', (daysLeft, label) => {
        expect(trialLabel(daysLeft)).toBe(label);
    });
});

describe('companiesSummary', () => {
    it('counts the companies and the trials that end this week', () => {
        expect(companiesSummary(1, 0)).toBe('1 empresa');
        expect(companiesSummary(4, 0)).toBe('4 empresas');
        expect(companiesSummary(4, 1)).toBe(
            '4 empresas · 1 prueba termina esta semana',
        );
        expect(companiesSummary(4, 2)).toBe(
            '4 empresas · 2 pruebas terminan esta semana',
        );
    });

    it('adds what the companies pay a month when they pay something', () => {
        expect(companiesSummary(48, 4, 18_460_000)).toBe(
            '48 empresas · $184,600.00\u00A0MXN al mes contratado · 4 pruebas terminan esta semana',
        );
        expect(companiesSummary(3, 0, 0)).toBe('3 empresas');
    });
});

describe('companiesQuery', () => {
    it('leaves out the default view and an empty search', () => {
        expect(companiesQuery({ q: '  ', status: 'all' })).toEqual({});
        expect(companiesQuery({ q: ' acme ', status: 'trial' })).toEqual({
            q: 'acme',
            status: 'trial',
        });
    });

    it('carries the chips that narrow the list, and leaves out the empty ones', () => {
        expect(
            companiesQuery({
                q: '',
                status: 'all',
                manager: '5',
                usage: 'high',
                plan: 'integral',
            }),
        ).toEqual({ manager: '5', usage: 'high', plan: 'integral' });
        expect(
            companiesQuery({
                q: '',
                status: 'all',
                manager: '',
                usage: '',
                plan: '',
            }),
        ).toEqual({});
    });
});

describe('tenantsFiltered', () => {
    it('is true when a chip narrows the list', () => {
        expect(
            tenantsFiltered(
                { all: 0 },
                { q: '', status: 'all', plan: 'integral' },
            ),
        ).toBe(true);
    });

    it('is true when a search matches nothing, even with no company counted', () => {
        expect(tenantsFiltered({ all: 0 }, { q: 'zzz', status: 'all' })).toBe(
            true,
        );
    });

    it('is true when a view matches nothing', () => {
        expect(tenantsFiltered({ all: 0 }, { q: '', status: 'trial' })).toBe(
            true,
        );
    });

    it('is true when there are companies, whatever the filters', () => {
        expect(tenantsFiltered({ all: 3 }, { q: '', status: 'all' })).toBe(
            true,
        );
    });

    it('is false for a console that has no companies and no filters', () => {
        expect(tenantsFiltered({ all: 0 }, { q: '', status: 'all' })).toBe(
            false,
        );
    });
});
