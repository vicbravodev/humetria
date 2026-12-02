import { describe, expect, it } from 'vite-plus/test';

import {
    POLICY_NUMBERS,
    steppedNumber,
    typedNumber,
} from '@/lib/attendance/policy-numbers';

describe('steppedNumber', () => {
    it('moves by the step of the setting and stays inside its limits', () => {
        expect(steppedNumber('retentionMonths', 24, 1)).toBe(36);
        expect(steppedNumber('retentionMonths', 12, -1)).toBe(12);
        expect(steppedNumber('retentionMonths', 114, 1)).toBe(120);
        expect(steppedNumber('lateToleranceMinutes', 10, -1)).toBe(5);
        expect(steppedNumber('lateToleranceMinutes', 0, -1)).toBe(0);
        expect(steppedNumber('maxAccuracyM', 100, 1)).toBe(110);
        expect(steppedNumber('maxAccuracyM', 500, 1)).toBe(500);
    });

    it('keeps the limits the server validates', () => {
        expect(POLICY_NUMBERS.retentionMonths).toMatchObject({
            min: 12,
            max: 120,
        });
        expect(POLICY_NUMBERS.lateToleranceMinutes).toMatchObject({
            min: 0,
            max: 120,
        });
        expect(POLICY_NUMBERS.maxAccuracyM).toMatchObject({
            min: 10,
            max: 500,
        });
    });
});

describe('typedNumber', () => {
    it('keeps only the digits typed, zero when empty', () => {
        expect(typedNumber('45 min')).toBe(45);
        expect(typedNumber('')).toBe(0);
    });
});
