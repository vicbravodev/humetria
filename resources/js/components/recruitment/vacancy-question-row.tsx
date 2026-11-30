import { Pencil, Trash2 } from 'lucide-react';
import InputError from '@/components/humetria/input-error';
import RowMenu from '@/components/humetria/row-menu';
import VacancyQuestionFields from '@/components/recruitment/vacancy-question-fields';
import { Badge } from '@/components/ui/badge';
import { knockoutText, questionKind } from '@/lib/recruitment/vacancies';
import type { VacancyQuestion } from '@/types';

/** One question of the list: its text, its kind, whether it is a knockout and its menu; its fields go with the form. */
export default function VacancyQuestionRow({
    question,
    index,
    row,
}: {
    question: VacancyQuestion;
    index: number;
    row: {
        error?: string | undefined;
        onEdit: () => void;
        onRemove: () => void;
    };
}) {
    const knockout = knockoutText(question);

    return (
        <li className="flex flex-col gap-1 border-b py-2.5 pr-1.5 pl-4 last:border-b-0">
            <div className="flex items-center gap-3">
                <VacancyQuestionFields question={question} index={index} />
                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <span className="font-medium">{question.text}</span>
                    <span className="text-sm text-muted-foreground">
                        {questionKind(question)}
                    </span>
                    {knockout !== null && (
                        <Badge variant="warning" className="sm:hidden">
                            {knockout}
                        </Badge>
                    )}
                </div>
                {knockout !== null && (
                    <Badge variant="warning" className="max-sm:hidden">
                        {knockout}
                    </Badge>
                )}
                <RowMenu
                    label={`Acciones de la pregunta ${index + 1}`}
                    items={[
                        {
                            label: 'Editar pregunta',
                            icon: Pencil,
                            onSelect: row.onEdit,
                        },
                        {
                            label: 'Quitar pregunta',
                            icon: Trash2,
                            destructive: true,
                            onSelect: row.onRemove,
                        },
                    ]}
                />
            </div>
            <InputError message={row.error} />
        </li>
    );
}
