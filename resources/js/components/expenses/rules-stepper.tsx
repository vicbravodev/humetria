import NumberStepper from '@/components/humetria/number-stepper';
import SettingLine from '@/components/expenses/setting-line';
import { stepWithin, unitOf } from '@/lib/expenses/rules';

/** A whole number of the rules of Gastos in its row: − n + with its unit, kept in its range by the buttons. */
export default function RulesStepper({
    id,
    label,
    hint,
    unit,
    range,
    value,
    error,
    onChange,
}: {
    id: string;
    label: string;
    hint: string;
    /** The unit in singular and plural: «nivel», «niveles». */
    unit: [string, string];
    range: [number, number];
    value: string;
    error: string | undefined;
    onChange: (value: string) => void;
}) {
    return (
        <SettingLine id={`${id}-label`} label={label} hint={hint}>
            {/* The row names it at the left: the label of the stepper is only read. */}
            <div className="w-[13.5rem] [&_label]:sr-only">
                <NumberStepper
                    id={id}
                    name={id}
                    label={label}
                    value={value}
                    suffix={unitOf(value, ...unit)}
                    error={error}
                    onChange={onChange}
                    onStep={(direction) =>
                        onChange(stepWithin(value, direction, range))
                    }
                />
            </div>
        </SettingLine>
    );
}
