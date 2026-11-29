import Combobox from '@/components/humetria/combobox';
import InputError from '@/components/humetria/input-error';
import OptionCard from '@/components/humetria/option-card';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { catalogOption, clearableOptions } from '@/lib/employee-form';
import type { ChecklistQuestion, RequirementOption } from '@/types';

/** The fields a question is written with; `prefix` keeps ids unique when several forms are open. */
export default function QuestionFields({
    prefix,
    question,
    requirements,
    errors,
}: {
    prefix: string;
    question?: ChecklistQuestion;
    requirements: RequirementOption[];
    errors: Record<string, string>;
}) {
    const options = requirements.map((option) => ({
        value: option.value,
        label: `${option.value} · ${option.label}`,
    }));

    return (
        <>
            <div className="grid gap-2 sm:col-span-2">
                <Label htmlFor={`${prefix}-text`}>Pregunta</Label>
                <Textarea
                    id={`${prefix}-text`}
                    name="text"
                    rows={2}
                    defaultValue={question?.text}
                    required
                />
                <InputError message={errors['text']} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor={`${prefix}-favorable`}>
                    Respuesta favorable
                </Label>
                <Select
                    name="favorable"
                    defaultValue={question?.favorable ?? 'yes'}
                >
                    <SelectTrigger
                        id={`${prefix}-favorable`}
                        className="w-full"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="yes">Sí</SelectItem>
                        <SelectItem value="no">No</SelectItem>
                        <SelectItem value="informative">
                            Solo informativa
                        </SelectItem>
                    </SelectContent>
                </Select>
                <InputError message={errors['favorable']} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor={`${prefix}-requirement`}>
                    Requisito que cubre
                </Label>
                <Combobox
                    id={`${prefix}-requirement`}
                    name="requirement"
                    source={{ options: clearableOptions(options, 'Ninguno') }}
                    defaultValue={catalogOption(
                        options,
                        question?.requirement ?? '',
                    )}
                    placeholder="Ninguno"
                    invalid={errors['requirement'] !== undefined}
                />
                <InputError message={errors['requirement']} />
            </div>
            <OptionCard
                type="checkbox"
                name="sensitive"
                value="1"
                defaultChecked={question?.sensitive}
                className="sm:col-span-2"
                test={`${prefix}-sensitive`}
            >
                Pregunta sensible (dato de salud): se contesta solo con
                consentimiento
            </OptionCard>
        </>
    );
}
