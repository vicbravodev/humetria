import InputError from '@/components/humetria/input-error';
import SettingOverride from '@/components/humetria/setting-override';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { RuleReading } from '@/lib/attendance/center-rules';

const STATE_LABELS = {
    inherited: 'De la empresa',
    own: 'Propia del centro',
    locked: 'Bloqueada',
} as const;

/**
 * One rule of a center (criterio 4.1): where its value comes from and, for whoever manages attendance while it is not
 * locked, a menu with the company's value first and each value of its own.
 */
export default function CenterRuleRow({
    id,
    title,
    reading,
    choices,
    choice,
    canManage,
    error,
    onChoose,
}: {
    id: string;
    title: string;
    reading: RuleReading;
    choices: { value: string; label: string }[];
    choice: string;
    canManage: boolean;
    error: string | undefined;
    onChoose: (choice: string) => void;
}) {
    const editable = canManage && reading.state !== 'locked';

    return (
        <SettingOverride
            id={id}
            label={title}
            state={reading.state}
            stateLabel={STATE_LABELS[reading.state]}
            value={reading.value}
            note={reading.note}
            control={
                editable ? (
                    <div className="flex flex-col gap-1.5">
                        <Select value={choice} onValueChange={onChoose}>
                            <SelectTrigger
                                aria-labelledby={id}
                                aria-invalid={error !== undefined}
                                className="w-full"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {choices.map((option) => (
                                    <SelectItem
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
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
