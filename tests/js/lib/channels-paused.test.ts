import { describe, expect, it } from 'vitest';
import { whatsAppPausedNotice } from '@/lib/channels';
import type { CompanyChannelsPage } from '@/types';

const page = (
    over: Partial<CompanyChannelsPage> = {},
): CompanyChannelsPage => ({
    channels: [],
    whatsAppAvailable: true,
    hasPlan: true,
    consent: { version: '2026-11-18', text: 'Acepto' },
    costNotice: 'Cuesta',
    whatsAppQuota: { used: 0, quota: 1000 },
    whatsAppPrice: { micros: 130_000, currency: 'MXN' },
    marketingPrice: { micros: 650_000, currency: 'MXN' },
    noticeTopics: [],
    consentPaused: false,
    isDemo: false,
    ...over,
});

describe('whatsAppPausedNotice', () => {
    const whatsapp = (
        enabled: boolean,
        consentVersion: string | null,
        whatsAppAvailable = true,
    ) =>
        page({
            whatsAppAvailable,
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

    it('says WhatsApp is paused, in the approved words, while it is on with words of another version', () => {
        expect(whatsAppPausedNotice(whatsapp(true, '2026-11-01'))).toBe(
            'WhatsApp en pausa: acepta el texto nuevo para volver a escribirle a tu gente por WhatsApp.',
        );
    });

    it('says nothing with the current words, with WhatsApp off, or with WhatsApp off for the whole platform', () => {
        expect(whatsAppPausedNotice(whatsapp(true, '2026-11-18'))).toBeNull();
        expect(whatsAppPausedNotice(whatsapp(false, '2026-11-01'))).toBeNull();
        expect(
            whatsAppPausedNotice(whatsapp(true, '2026-11-01', false)),
        ).toBeNull();
        expect(whatsAppPausedNotice(page())).toBeNull();
    });
});
