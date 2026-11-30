import { describe, expect, it } from 'vitest';
import {
    KIOSK_IDLE_ASK_MS,
    KIOSK_IDLE_DISCARD_MS,
    kioskIdleStage,
} from '@/lib/kiosk-idle';

describe('kioskIdleStage', () => {
    it('asks after two minutes and discards thirty seconds later', () => {
        expect(KIOSK_IDLE_ASK_MS).toBe(120_000);
        expect(KIOSK_IDLE_DISCARD_MS).toBe(30_000);
    });

    it.each([
        [0, 'active'],
        [119_999, 'active'],
        [120_000, 'asking'],
        [149_999, 'asking'],
        [150_000, 'discard'],
        [600_000, 'discard'],
    ] as const)('after %i ms idle on a started survey: %s', (idle, stage) => {
        expect(kioskIdleStage(true, idle)).toBe(stage);
    });

    it('never asks nor discards a survey nobody started', () => {
        expect(kioskIdleStage(false, 600_000)).toBe('active');
    });
});
