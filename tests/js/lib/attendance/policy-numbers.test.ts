import { describe, expect, it } from 'vite-plus/test';

import {
    POLICY_NUMBERS,
    latenessFrom,
    steppedCapHours,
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

describe('latenessFrom', () => {
    it('gives the minute from which a start is late: the one after the tolerance', () => {
        expect(latenessFrom(10)).toBe(11);
        expect(latenessFrom(0)).toBe(1);
    });
});

describe('steppedCapHours', () => {
    it('moves the internal cap an hour at a time, from 1 to the legal cap of the year', () => {
        expect(steppedCapHours(6, 1, 9)).toBe(7);
        expect(steppedCapHours(9, 1, 9)).toBe(9);
        expect(steppedCapHours(1, -1, 9)).toBe(1);
        expect(steppedCapHours(12, -1, 9)).toBe(9);
    });
});
