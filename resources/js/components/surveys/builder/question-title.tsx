import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { Question } from '@/lib/survey-definition';

/** The question as the person reads it; for a block of text, the text it shows. */
export default function QuestionTitle({
    question,
    readOnly,
    describedBy,
    onChange,
}: {
    question: Question;
    readOnly: boolean;
    describedBy: string | undefined;
    onChange: (title: string) => void;
}) {
    const id = `${question.key}-title`;
    const common = {
        id,
        value: question.title,
        disabled: readOnly,
        maxLength: 300,
        'aria-describedby': describedBy,
    };

    return (
        <div className="flex flex-col gap-2">
            <Label htmlFor={id}>
                {question.type === 'info' ? 'Texto que se lee' : 'Pregunta'}
            </Label>
            {question.type === 'info' ? (
                <Textarea
                    {...common}
                    rows={3}
                    onChange={(event) => onChange(event.target.value)}
                />
            ) : (
                <Input
                    {...common}
                    onChange={(event) => onChange(event.target.value)}
                />
            )}
        </div>
    );
}
