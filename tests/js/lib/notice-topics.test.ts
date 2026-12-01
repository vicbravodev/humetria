import { describe, expect, it } from 'vitest';
import {
    initialMuted,
    messagePrice,
    mutedLabel,
    noticePreferencesError,
    noticesPayload,
    topicCost,
} from '@/lib/notice-topics';
import type { NoticePreference, NoticeTopicRow } from '@/types';

const row = (over: Partial<NoticeTopicRow> = {}): NoticeTopicRow => ({
    topic: 'leave',
    label: 'Vacaciones',
    whatsAppEnabled: true,
    personCanMute: true,
    personMayMute: true,
    monthlyCostMicros: null,
    mutedCount: 0,
    ...over,
});

describe('messagePrice', () => {
    it('says what one message costs, with the fractions of a centavo that matter', () => {
        expect(messagePrice({ micros: 221_000, currency: 'MXN' })).toBe(
            '$0.221 MXN',
        );
        expect(messagePrice({ micros: 975_000, currency: 'MXN' })).toBe(
            '$0.975 MXN',
        );
        expect(messagePrice({ micros: 130_000, currency: 'MXN' })).toBe(
            '$0.13 MXN',
        );
    });
});

describe('topicCost', () => {
    it('says the approximate pesos of a month, rounded to centavos', () => {
        expect(topicCost(70_040_000)).toBe('≈ $70.04');
        expect(topicCost(1_234_565_000)).toBe('≈ $1,234.57');
        expect(topicCost(0)).toBe('≈ $0.00');
    });

    it('says «—» without messages to go by', () => {
        expect(topicCost(null)).toBe('—');
    });
});

describe('mutedLabel', () => {
    it('counts the people who muted a topic, never who', () => {
        expect(mutedLabel(row({ mutedCount: 6 }))).toBe('6 personas');
        expect(mutedLabel(row({ mutedCount: 1 }))).toBe('1 persona');
        expect(mutedLabel(row({ mutedCount: 0 }))).toBe('Nadie');
    });

    it('says «—» for a topic nobody may mute', () => {
        expect(
            mutedLabel(
                row({
                    topic: 'documents',
                    personMayMute: false,
                    mutedCount: 0,
                }),
            ),
        ).toBe('—');
    });
});

describe('noticesPayload', () => {
    it('sends every topic with its two choices, and never a mutable mandatory one', () => {
        expect(
            noticesPayload([
                row({ whatsAppEnabled: false }),
                row({
                    topic: 'documents',
                    personMayMute: false,
                    personCanMute: true,
                }),
            ]),
        ).toEqual({
            topics: [
                {
                    topic: 'leave',
                    whatsapp_enabled: false,
                    person_can_mute: true,
                },
                {
                    topic: 'documents',
                    whatsapp_enabled: true,
                    person_can_mute: false,
                },
            ],
        });
    });
});

describe('noticePreferencesError', () => {
    it('says what was wrong with the list, or with one of its topics', () => {
        expect(noticePreferencesError({})).toBeUndefined();
        expect(
            noticePreferencesError({ muted: 'El campo debe ser una lista.' }),
        ).toBe('El campo debe ser una lista.');
        expect(
            noticePreferencesError({ 'muted.2': 'El tema no es válido.' }),
        ).toBe('El tema no es válido.');
    });
});

describe('initialMuted', () => {
    const topic = (over: Partial<NoticePreference>): NoticePreference => ({
        topic: 'leave',
        label: 'Vacaciones',
        muted: false,
        canMute: true,
        ...over,
    });

    it('starts the form with what the person muted and may still mute', () => {
        expect(
            initialMuted([
                topic({ topic: 'attendance', muted: true }),
                topic({ topic: 'leave', muted: false }),
                topic({ topic: 'expenses', muted: true, canMute: false }),
            ]),
        ).toEqual(['attendance']);
    });
});
