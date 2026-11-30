import { useState } from 'react';
import InputError from '@/components/humetria/input-error';
import PesosInput from '@/components/humetria/pesos-input';
import RulesStepper from '@/components/expenses/rules-stepper';
import SettingLine from '@/components/expenses/setting-line';
import SettingsSection from '@/components/expenses/settings-section';
import { thresholdShown } from '@/lib/expenses/rules';
import type {
    ExpenseRulesDraft,
    ExpenseRulesSetter,
} from '@/lib/expenses/rules';

type Errors = Partial<Record<string, string>>;

/**
 * «Aprobación»: how many managers approve, the amount above which one more does (written as pesos, «10,000.00», once the
 * field is left) and the days before the next one steps in.
 */
export default function RulesApproval({
    rules,
    errors,
    set,
}: {
    rules: ExpenseRulesDraft;
    errors: Errors;
    set: ExpenseRulesSetter;
}) {
    const [focused, setFocused] = useState(false);

    return (
        <SettingsSection
            title="Aprobación"
            description="Quién revisa antes de que llegue a contabilidad."
        >
            <RulesStepper
                id="approval_levels"
                label="Niveles de aprobación"
                hint="Jefes de la línea de mando que aprueban, de 1 a 5."
                unit={['nivel', 'niveles']}
                range={[1, 5]}
                value={rules.approval_levels}
                error={errors['approval_levels']}
                onChange={(value) => set('approval_levels', value)}
            />
            <SettingLine
                id="threshold-label"
                label="Un nivel más arriba de"
                hint="Las solicitudes de más de este monto suben un jefe. Vacío si no hace falta."
            >
                <div className="grid w-[13.5rem] gap-1.5">
                    <PesosInput
                        id="threshold"
                        name="threshold"
                        placeholder="Sin umbral"
                        value={thresholdShown(rules.threshold, focused)}
                        onChange={(event) =>
                            set('threshold', event.target.value)
                        }
                        onFocus={() => setFocused(true)}
                        onBlur={() => setFocused(false)}
                        aria-labelledby="threshold-label"
                        aria-describedby="threshold-label-hint"
                        aria-invalid={
                            errors['threshold'] !== undefined || undefined
                        }
                        className="h-12 [&_input]:text-right"
                    />
                    <InputError message={errors['threshold']} />
                </div>
            </SettingLine>
            <RulesStepper
                id="escalation_business_days"
                label="Plazo para contestar"
                hint="Si el jefe no contesta, pasa al siguiente hacia arriba. De 1 a 30."
                unit={['día hábil', 'días hábiles']}
                range={[1, 30]}
                value={rules.escalation_business_days}
                error={errors['escalation_business_days']}
                onChange={(value) => set('escalation_business_days', value)}
            />
        </SettingsSection>
    );
}
