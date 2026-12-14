import Switch from '@/components/humetria/switch';
import SettingLine from '@/components/expenses/setting-line';
import RulesUndo from '@/components/expenses/rules-undo';
import SettingsSection from '@/components/expenses/settings-section';
import type {
    ExpenseRulesDraft,
    ExpenseRulesSetter,
} from '@/lib/expenses/rules';

/**
 * «Contabilidad»: whether the review warns of the caps of the LISR beside each invoice (C-25), which never blocks, and how
 * long accounting has to undo one of its decisions (C-29).
 */
export default function RulesAccounting({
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
            title="Contabilidad"
            description="Avisos que acompañan cada factura en la revisión."
        >
            <SettingLine
                id="isr_cap_warnings"
                label="Topes de la ley del ISR"
                hint="Avisa cuando los alimentos o la renta de auto de un día pasan del tope diario de la ley, y en consumos de restaurante. Solo avisa: no cambia la política."
            >
                <Switch
                    checked={rules.isr_cap_warnings}
                    aria-labelledby="isr_cap_warnings"
                    aria-describedby="isr_cap_warnings-hint"
                    onClick={() =>
                        set('isr_cap_warnings', !rules.isr_cap_warnings)
                    }
                />
            </SettingLine>
            <RulesUndo rules={rules} error={error} set={set} />
        </SettingsSection>
    );
}
