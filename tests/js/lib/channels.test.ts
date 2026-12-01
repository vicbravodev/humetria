import { describe, expect, it } from 'vitest';
import {
    capCost,
    capOptions,
    capPick,
    channelsPayload,
    initialChoice,
    needsConsent,
    whatsAppPaused,
} from '@/lib/channels';
import type { CompanyChannelsPage } from '@/types';

const page = (
    over: Partial<CompanyChannelsPage> = {},
): CompanyChannelsPage => ({
    channels: [
        {
            channel: 'mail',
            enabled: true,
            preference: 1,
            monthlyCap: null,
            consentVersion: null,
        },
        {
            channel: 'whatsapp',
            enabled: false,
            preference: 2,
            monthlyCap: null,
            consentVersion: null,
        },
    ],
    whatsAppAvailable: true,
    hasPlan: true,
    consent: { version: '2026-11-18', text: 'Acepto' },
    costNotice: 'Cuesta',
    whatsAppQuota: { used: 0, quota: 1000 },
    whatsAppPrice: { micros: 130_000, currency: 'MXN' },
    isDemo: false,
    ...over,
});

describe('initialChoice', () => {
    it('starts from what the company has, with the words not accepted', () => {
        expect(initialChoice(page())).toEqual({
            mail: true,
            whatsapp: false,
            preferred: 'mail',
            cap: '',
            accepted: false,
        });
    });

    it('starts with the channel that goes first and the cap the owner set', () => {
        const choice = initialChoice(
            page({
                channels: [
                    {
                        channel: 'whatsapp',
                        enabled: true,
                        preference: 1,
                        monthlyCap: 300,
                        consentVersion: '2026-11-18',
                    },
                    {
                        channel: 'mail',
                        enabled: true,
                        preference: 2,
                        monthlyCap: null,
                        consentVersion: null,
                    },
                ],
            }),
        );

        expect(choice).toEqual({
            mail: true,
            whatsapp: true,
            preferred: 'whatsapp',
            cap: '300',
            accepted: false,
        });
    });
});

describe('needsConsent', () => {
    it('asks for the words when WhatsApp is turned on', () => {
        expect(
            needsConsent(page(), {
                mail: true,
                whatsapp: true,
                preferred: 'mail',
                cap: '',
                accepted: false,
            }),
        ).toBe(true);
    });

    it('does not ask while WhatsApp stays off', () => {
        expect(
            needsConsent(page(), {
                mail: true,
                whatsapp: false,
                preferred: 'mail',
                cap: '',
                accepted: false,
            }),
        ).toBe(false);
    });

    it('does not ask when the current version was already accepted, and asks again for another', () => {
        const accepted = page({
            channels: [
                {
                    channel: 'mail',
                    enabled: true,
                    preference: 1,
                    monthlyCap: null,
                    consentVersion: null,
                },
                {
                    channel: 'whatsapp',
                    enabled: true,
                    preference: 2,
                    monthlyCap: null,
                    consentVersion: '2026-11-18',
                },
            ],
        });
        const old = page({
            channels: [
                {
                    channel: 'mail',
                    enabled: true,
                    preference: 1,
                    monthlyCap: null,
                    consentVersion: null,
                },
                {
                    channel: 'whatsapp',
                    enabled: true,
                    preference: 2,
                    monthlyCap: null,
                    consentVersion: '2025-01-01',
                },
            ],
        });
        const choice = {
            mail: true,
            whatsapp: true,
            preferred: 'mail' as const,
            cap: '',
            accepted: false,
        };

        expect(needsConsent(accepted, choice)).toBe(false);
        expect(needsConsent(old, choice)).toBe(true);
    });
});

describe('channelsPayload', () => {
    it('sends an explicit yes or no for each channel and a numeric cap', () => {
        expect(
            channelsPayload({
                mail: true,
                whatsapp: true,
                preferred: 'whatsapp',
                cap: ' 250 ',
                accepted: true,
            }),
        ).toEqual({
            mail_enabled: true,
            whatsapp_enabled: true,
            preferred: 'whatsapp',
            whatsapp_monthly_cap: 250,
            consent_accepted: true,
        });
    });

    it('sends no cap when WhatsApp is off or the field is empty', () => {
        expect(
            channelsPayload({
                mail: true,
                whatsapp: false,
                preferred: 'mail',
                cap: '100',
                accepted: false,
            }).whatsapp_monthly_cap,
        ).toBeNull();
        expect(
            channelsPayload({
                mail: true,
                whatsapp: true,
                preferred: 'mail',
                cap: '',
                accepted: true,
            }).whatsapp_monthly_cap,
        ).toBeNull();
    });

    it('never prefers a channel that is off', () => {
        expect(
            channelsPayload({
                mail: true,
                whatsapp: false,
                preferred: 'whatsapp',
                cap: '',
                accepted: false,
            }).preferred,
        ).toBe('mail');
        expect(
            channelsPayload({
                mail: false,
                whatsapp: true,
                preferred: 'mail',
                cap: '',
                accepted: true,
            }).preferred,
        ).toBe('whatsapp');
    });
});

describe('capOptions', () => {
    it("offers the plan's ceiling, twice and five times it, and one of its own", () => {
        expect(capOptions(1000)).toEqual([
            { value: 'plan', label: 'El de tu plan · 1,000' },
            { value: '2000', label: '2,000' },
            { value: '5000', label: '5,000' },
            { value: 'other', label: 'Otro' },
        ]);
    });

    it('leaves out a multiple over the most a month can have, 20,000', () => {
        expect(capOptions(5000).map(({ value }) => value)).toEqual([
            'plan',
            '10000',
            'other',
        ]);
        expect(capOptions(20_000).map(({ value }) => value)).toEqual([
            'plan',
            'other',
        ]);
    });
});

describe('capPick', () => {
    it('reads the chosen cap as one of the options', () => {
        expect(capPick('', 1000, false)).toBe('plan');
        expect(capPick('2000', 1000, false)).toBe('2000');
        expect(capPick('730', 1000, false)).toBe('other');
        expect(capPick('2000', 1000, true)).toBe('other');
    });
});

describe('capCost', () => {
    it('says the most the month can cost by WhatsApp, more VAT', () => {
        expect(capCost(500, { micros: 130_000, currency: 'MXN' })).toBe(
            'Como máximo 500 mensajes al mes: hasta $65.00 MXN más IVA.',
        );
        expect(capCost(1, { micros: 133_333, currency: 'MXN' })).toBe(
            'Como máximo 1 mensaje al mes: hasta $0.13 MXN más IVA.',
        );
        expect(capCost(12_000, { micros: 130_000, currency: 'MXN' })).toBe(
            'Como máximo 12,000 mensajes al mes: hasta $1,560.00 MXN más IVA.',
        );
    });
});

describe('whatsAppPaused', () => {
    const whatsapp = (enabled: boolean, consentVersion: string | null) =>
        page({
            channels: [
                {
                    channel: 'whatsapp',
                    enabled,
                    preference: 2,
                    monthlyCap: null,
                    consentVersion,
                },
            ],
        });

    it('pauses WhatsApp that is on with words of another version', () => {
        expect(whatsAppPaused(whatsapp(true, '2026-11-01'))).toBe(true);
    });

    it('does not pause WhatsApp with the current words, nor one that is off', () => {
        expect(whatsAppPaused(whatsapp(true, '2026-11-18'))).toBe(false);
        expect(whatsAppPaused(whatsapp(false, '2026-11-01'))).toBe(false);
        expect(whatsAppPaused(page())).toBe(false);
    });
});
