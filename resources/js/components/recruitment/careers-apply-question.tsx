import { useState } from 'react';
import ChoiceField from '@/components/humetria/choice-field';
import FileDropZone from '@/components/humetria/file-drop-zone';
import InputError from '@/components/humetria/input-error';
import PillChoice from '@/components/humetria/pill-choice';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { CareersQuestion } from '@/types';

const YES_NO = [
    { value: 'yes', label: 'Sí' },
    { value: 'no', label: 'No' },
];

/** One question of the vacancy, answered the way RH set it: sí o no, an option, a text or a file (PDF or Word). */
export default function CareersApplyQuestion({
    question,
    error,
}: {
    question: CareersQuestion;
    error?: string | undefined;
}) {
    const [value, setValue] = useState<string | null>(null);
    const name = `answers[${question.id}]`;

    if (question.type === 'yes_no') {
        return (
            <div className="flex flex-col gap-1">
                <PillChoice
                    name={name}
                    legend={question.text}
                    options={YES_NO}
                    value={value}
                    onChange={setValue}
                />
                <InputError message={error} />
            </div>
        );
    }

    if (question.type === 'choice') {
        return (
            <ChoiceField
                name={name}
                legend={question.text}
                columns={2}
                options={question.options.map((option) => ({
                    value: option,
                    label: option,
                }))}
                value={value}
                onChange={setValue}
                error={error}
            />
        );
    }

    if (question.type === 'file') {
        return (
            <div className="flex flex-col gap-2">
                <p className="text-base font-medium">{question.text}</p>
                <FileDropZone
                    name={name}
                    id={`question-${question.id}`}
                    accept=".pdf,.docx,application/pdf"
                    title="Suba el archivo"
                    hint="PDF o Word de hasta 10 MB."
                    invalid={error !== undefined}
                />
                <InputError message={error} />
            </div>
        );
    }

    return (
        <div className="flex flex-col gap-2">
            <Label htmlFor={`question-${question.id}`}>{question.text}</Label>
            <Textarea
                id={`question-${question.id}`}
                name={name}
                rows={3}
                aria-invalid={error !== undefined}
                className="text-base"
            />
            <InputError message={error} />
        </div>
    );
}
