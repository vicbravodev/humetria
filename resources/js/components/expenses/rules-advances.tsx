import Switch from '@/components/humetria/switch';
import RulesStepper from '@/components/expenses/rules-stepper';
import SettingLine from '@/components/expenses/setting-line';
import SettingsSection from '@/components/expenses/settings-section';
import type {
    ExpenseRulesDraft,
    ExpenseRulesSetter,
} from '@/lib/expenses/rules';

/** «Anticipos»: the days to prove the money given, and whether an advance not closed keeps the person from another. */
export default function RulesAdvances({
    rules,
    error,
    set,
}: {
    rules: ExpenseRulesDraft;
    error: string | undefined;
    set: ExpenseRulesSetter;
}) {
    return (
        <SettingsSection
            title="Anticipos"
            description="Cómo se comprueba el dinero entregado."
        >
            <RulesStepper
                id="proof_business_days"
                label="Plazo para comprobar"
                hint="Desde el último día del gasto, o desde la entrega si fue después. De 1 a 60."
                unit={['día hábil', 'días hábiles']}
                range={[1, 60]}
                value={rules.proof_business_days}
                error={error}
                onChange={(value) => set('proof_business_days', value)}
            />
            <SettingLine
                id="block_open_advances"
                label="Un anticipo a la vez"
                hint="No deja pedir otro mientras haya uno sin cerrar."
            >
                <Switch
                    checked={rules.block_open_advances}
                    aria-labelledby="block_open_advances"
                    aria-describedby="block_open_advances-hint"
                    onClick={() =>
                        set('block_open_advances', !rules.block_open_advances)
                    }
                />
            </SettingLine>
        </SettingsSection>
    );
}
