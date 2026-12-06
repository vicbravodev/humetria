import { useCenterRulesSave } from '@/hooks/use-center-rules-save';
import {
    RULE_TITLES,
    isRuleChoice,
    loosens,
    placeRulesSent,
    ruleChoiceOf,
    ruleChoices,
    ruleState,
    rulesWith,
} from '@/lib/attendance/center-rules';
import type { RuleReading } from '@/lib/attendance/center-rules';
import {
    TIME_RULE_EFFECTS,
    TIME_RULE_TITLES,
    loosensTime,
    timeChoiceText,
    timeRuleChoiceOf,
    timeRuleChoices,
    timeRuleState,
    timeRulesWith,
} from '@/lib/attendance/center-time-rules';
import type {
    CenterMarkMode,
    CenterRule,
    CenterRules,
    TimeRule,
    TimeRules,
} from '@/types';

/** One row of «Reglas de este centro»: what it is, how it reads, its menu and what choosing in it does. */
export type CenterRuleRowData = {
    /** The field it is sent as, where the server's refusal comes back. */
    name: string;
    id: string;
    title: string;
    reading: RuleReading;
    choices: { value: string; label: string }[];
    choice: string;
    onChoose: (choice: string) => void;
};

/**
 * The rows of a center's rules as the policy reads them (criterio 4.1): the tolerance, then out of zone and the QR, then the
 * overtime. In the field only the tolerance and the overtime apply, so only they show, and the rules of zone and QR go empty
 * (the server keeps them). Choosing saves at once, or waits for the reason when it loosens.
 */
export function useCenterRuleRows({
    centerId,
    rules,
    timeRules,
    mode,
    zones,
}: {
    centerId: string;
    rules: CenterRules;
    timeRules: TimeRules;
    mode: CenterMarkMode;
    zones: number;
}) {
    const { errors, loosening, close, save } = useCenterRulesSave(centerId);
    const field = mode === 'field';
    const place = (rule: CenterRule): CenterRuleRowData => ({
        name: rule.key,
        id: `regla-${rule.key}`,
        title: RULE_TITLES[rule.key],
        reading: ruleState(rule, { allowed: rules.allowed, zones }),
        choices: ruleChoices(rule),
        choice: ruleChoiceOf(rule),
        onChoose: (choice) =>
            isRuleChoice(rule, choice) &&
            save(
                rulesWith(rules.items, rule.key, choice),
                loosens(rule, choice)
                    ? {
                          title: RULE_TITLES[rule.key],
                          value:
                              ruleChoices(rule).find((c) => c.value === choice)
                                  ?.label ?? '',
                          effect: 'Las marcas de este centro probarán menos.',
                      }
                    : null,
            ),
    });
    const time = (rule: TimeRule): CenterRuleRowData => ({
        name: rule.key,
        id: `regla-${rule.key}`,
        title: TIME_RULE_TITLES[rule.key],
        reading: timeRuleState(rule, rules.allowed),
        choices: timeRuleChoices(rule, timeRules.legalOvertimeCapHours),
        choice: timeRuleChoiceOf(rule),
        onChoose: (choice) =>
            save(
                {
                    ...placeRulesSent(rules.items, field),
                    ...timeRulesWith(timeRules.items, rule.key, choice),
                },
                loosensTime(rule, choice)
                    ? {
                          title: TIME_RULE_TITLES[rule.key],
                          value: timeChoiceText(rule, choice),
                          effect: TIME_RULE_EFFECTS[rule.key],
                      }
                    : null,
            ),
    });
    const [tolerance, ...overtime] = timeRules.items.map(time);
    const rows = [
        ...(tolerance === undefined ? [] : [tolerance]),
        ...(field ? [] : rules.items.map(place)),
        ...overtime,
    ];

    return { rows, errors, loosening, close };
}
