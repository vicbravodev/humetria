import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { QUESTION_TYPES } from '@/lib/recruitment/vacancies';
import type { VacancyQuestionType as QuestionType } from '@/types';

/** The kind of a question: yes or no, a choice, free text or a file. */
export default function VacancyQuestionType({
    value,
    onChange,
}: {
    value: QuestionType;
    onChange: (type: QuestionType) => void;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor="question-type">Tipo de respuesta</Label>
            <Select
                value={value}
                onValueChange={(next) => {
                    const type = QUESTION_TYPES.find(
                        (option) => option.value === next,
                    );
                    if (type !== undefined) onChange(type.value);
                }}
            >
                <SelectTrigger id="question-type" className="w-full">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {QUESTION_TYPES.map((type) => (
                        <SelectItem key={type.value} value={type.value}>
                            {type.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}
