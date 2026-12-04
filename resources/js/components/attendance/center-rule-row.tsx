import InputError from '@/components/humetria/input-error';
import SettingOverride from '@/components/humetria/setting-override';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    RULE_TITLES,
    ruleChoiceOf,
    ruleChoices,
    ruleState,
} from '@/lib/attendance/center-rules';
import type { RuleChoice, RuleContext } from '@/lib/attendance/center-rules';
import type { CenterRule } from '@/types';

const STATE_LABELS = {
    inherited: 'De la empresa',
    own: 'Propia del centro',
    locked: 'Bloqueada',
} as const;

/** The choices of the menu, each as the value it sends. */
function isChoice(value: string, rule: CenterRule): value is RuleChoice {
    return ruleChoices(rule).some((choice) => choice.value === value);
}

/**
 * One rule of a center (criterio 4.1): where its value comes from and, for whoever manages attendance while it is not
 * locked, a menu with the company's value first and each value of its own.
 */
export default function CenterRuleRow({
    rule,
    context,
    canManage,
    error,
    onChoose,
}: {
    rule: CenterRule;
    context: RuleContext;
    canManage: boolean;
    error: string | undefined;
    onChoose: (rule: CenterRule, choice: RuleChoice) => void;
}) {
    const reading = ruleState(rule, context);
    const id = `regla-${rule.key}`;
    const editable = canManage && reading.state !== 'locked';

    return (
        <SettingOverride
            id={id}
            label={RULE_TITLES[rule.key]}
            state={reading.state}
            stateLabel={STATE_LABELS[reading.state]}
            value={reading.value}
            note={reading.note}
            control={
                editable ? (
                    <div className="flex flex-col gap-1.5">
                        <Select
                            value={ruleChoiceOf(rule)}
                            onValueChange={(value) =>
                                isChoice(value, rule) && onChoose(rule, value)
                            }
                        >
                            <SelectTrigger
                                aria-labelledby={id}
                                aria-invalid={error !== undefined}
                                className="w-full"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {ruleChoices(rule).map((choice) => (
                                    <SelectItem
                                        key={choice.value}
                                        value={choice.value}
                                    >
                                        {choice.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={error} />
                    </div>
                ) : undefined
            }
        />
    );
}
