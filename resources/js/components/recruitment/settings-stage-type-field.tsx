import InputError from '@/components/humetria/input-error';
import { Badge } from '@/components/ui/badge';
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
            <Label htmlFor={id}>Tipo</Label>
            {field.fixed ? (
                <Badge
                    id={id}
                    variant="outline"
                    className="h-11 justify-start px-3"
                >
                    {label}
                </Badge>
            ) : (
                <Select
                    value={value}
                    onValueChange={(next) => {
                        const type = field.types.find(
                            (option) => option.value === next,
                        );
                        if (type !== undefined) field.onChange(type.value);
                    }}
                >
                    <SelectTrigger id={id}>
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
                                <SelectItem key={type.value} value={type.value}>
                                    {type.label}
                                </SelectItem>
                            ))}
                    </SelectContent>
                </Select>
            )}
            <InputError message={field.error} />
        </div>
    );
}
