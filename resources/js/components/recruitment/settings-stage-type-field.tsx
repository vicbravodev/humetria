import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { RecruitmentStageType } from '@/types';

type StageTypeOption = { value: RecruitmentStageType; label: string };

/** The type of a stage: fixed (shown, not chosen) for the postulación and the contratación, chosen for the rest. */
export default function SettingsStageTypeField({
    id,
    value,
    field,
}: {
    id: string;
    value: RecruitmentStageType;
    field: {
        types: StageTypeOption[];
        fixed: boolean;
        onChange: (type: RecruitmentStageType) => void;
        error?: string | undefined;
    };
}) {
    const label =
        field.types.find((type) => type.value === value)?.label ?? value;

    return (
        <div className="grid gap-2">
            {field.fixed ? (
                <>
                    <span id={`${id}-label`} className="text-sm font-medium">
                        Tipo
                    </span>
                    <p
                        id={id}
                        aria-labelledby={`${id}-label ${id}`}
                        className="flex h-11 items-center rounded-md border bg-muted px-3 text-sm text-muted-foreground"
                    >
                        {label}, fija
                    </p>
                </>
            ) : (
                <>
                    <Label htmlFor={id}>Tipo</Label>
                    <Select
                        value={value}
                        onValueChange={(next) => {
                            const type = field.types.find(
                                (option) => option.value === next,
                            );
                            if (type !== undefined) field.onChange(type.value);
                        }}
                    >
                        <SelectTrigger id={id} className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {field.types
                                .filter(
                                    (type) =>
                                        type.value !== 'applied' &&
                                        type.value !== 'hired',
                                )
                                .map((type) => (
                                    <SelectItem
                                        key={type.value}
                                        value={type.value}
                                    >
                                        {type.label}
                                    </SelectItem>
                                ))}
                        </SelectContent>
                    </Select>
                </>
            )}
            <InputError message={field.error} />
        </div>
    );
}
