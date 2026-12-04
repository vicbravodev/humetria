/** The three numbers of the policy: how far each button moves them and the limits the server validates (PolicyRequest). */
export const POLICY_NUMBERS = {
    retentionMonths: { min: 12, max: 120, step: 12 },
    lateToleranceMinutes: { min: 0, max: 120, step: 5 },
    maxAccuracyM: { min: 10, max: 500, step: 10 },
} as const;

export type PolicyNumber = keyof typeof POLICY_NUMBERS;

/** The value after a press of − or +, never outside its limits. */
export function steppedNumber(
    key: PolicyNumber,
    value: number,
    direction: 1 | -1,
): number {
    const { min, max, step } = POLICY_NUMBERS[key];

    return Math.min(max, Math.max(min, value + direction * step));
}

/** What a typed value counts as: its digits, zero when there is none (the server refuses what is out of range). */
export function typedNumber(value: string): number {
    return Number(value.replace(/\D/g, ''));
}
