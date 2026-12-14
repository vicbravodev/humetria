import NumberStepper from '@/components/humetria/number-stepper';
import SegmentedControl from '@/components/humetria/segmented-control';
import SettingLine from '@/components/expenses/setting-line';
import { stepWithin, unitOf } from '@/lib/expenses/rules';
import type {
    ExpenseRulesDraft,
    ExpenseRulesSetter,
} from '@/lib/expenses/rules';

/** The business days a limit to undo may have. */
const RANGE: [number, number] = [1, 365];

/**
 * «Plazo para deshacer una decisión» (lienzo AjDeshacer, C-29): «Sin límite» or «Hasta» a number of business days since the
 * decision; the days show only with a limit.
 */
export default function RulesUndo({
    rules,
    error,
    set,
}: {
    rules: ExpenseRulesDraft;
    error: string | undefined;
    set: ExpenseRulesSetter;
}) {
    const label = 'Plazo para deshacer una decisión';

    return (
        <SettingLine
            id="undo_days-label"
            label={label}
            hint="Cuánto tiempo tiene contabilidad para deshacer un comprobante, un pago, una entrega o un rechazo. Después ya no se puede."
        >
            <div className="flex flex-wrap items-center gap-3">
                <div className="w-52">
                    <SegmentedControl
                        label={label}
                        options={[
                            { value: 'none', label: 'Sin límite' },
                            { value: 'days', label: 'Hasta' },
                        ]}
                        value={rules.undo_limited ? 'days' : 'none'}
                        onChange={(value) =>
                            set('undo_limited', value === 'days')
                        }
                    />
                </div>
                {rules.undo_limited && (
                    // The row names it at the left: the label of the stepper is only read.
                    <div className="w-[13.5rem] [&_label]:sr-only">
                        <NumberStepper
                            id="undo_days"
                            name="undo_days"
                            label="Días hábiles para deshacer"
                            value={rules.undo_days}
                            suffix={unitOf(
                                rules.undo_days,
                                'día hábil',
                                'días hábiles',
                            )}
                            error={error}
                            onChange={(value) => set('undo_days', value)}
                            onStep={(direction) =>
                                set(
                                    'undo_days',
                                    stepWithin(
                                        rules.undo_days,
                                        direction,
                                        RANGE,
                                    ),
                                )
                            }
                        />
                    </div>
                )}
            </div>
        </SettingLine>
    );
}
