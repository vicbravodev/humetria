import { ArrowLeftRight, Pencil, Trash2 } from 'lucide-react';
import InputError from '@/components/humetria/input-error';
import RowMenu from '@/components/humetria/row-menu';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import type { VacancyCriterion } from '@/types';

export type CriterionDraft = VacancyCriterion & { key: number };

/** One criterion: its text and whether it is indispensable, sent as fields of the form; written in place while editing. */
export default function VacancyCriterionRow({
    criterion,
    index,
    row,
}: {
    criterion: CriterionDraft;
    index: number;
    row: {
        editing: boolean;
        error?: string | undefined;
        onEdit: (editing: boolean) => void;
        onChange: (patch: Partial<VacancyCriterion>) => void;
        onRemove: () => void;
    };
}) {
    const required = criterion.kind === 'required';
    const field = `criteria[${index}]`;

    return (
        <li className="flex flex-col gap-1 border-b py-1.5 pr-1.5 pl-4 last:border-b-0">
            <div className="flex items-center gap-3">
                <input
                    type="hidden"
                    name={`${field}[id]`}
                    value={criterion.id ?? ''}
                />
                <input
                    type="hidden"
                    name={`${field}[kind]`}
                    value={criterion.kind}
                />
                {row.editing ? (
                    <Input
                        name={`${field}[text]`}
                        aria-label={`Criterio ${index + 1}`}
                        maxLength={300}
                        autoFocus
                        value={criterion.text}
                        onChange={(event) =>
                            row.onChange({ text: event.target.value })
                        }
                        onBlur={() =>
                            criterion.text.trim() !== '' && row.onEdit(false)
                        }
                        onKeyDown={(event) => {
                            if (event.key === 'Enter') {
                                event.preventDefault();
                                row.onEdit(false);
                            }
                        }}
                    />
                ) : (
                    <>
                        <input
                            type="hidden"
                            name={`${field}[text]`}
                            value={criterion.text}
                        />
                        <span className="min-w-0 flex-1">{criterion.text}</span>
                    </>
                )}
                <Badge variant={required ? 'default' : 'outline'}>
                    {required ? 'Indispensable' : 'Deseable'}
                </Badge>
                <RowMenu
                    label={`Acciones de ${criterion.text === '' ? `el criterio ${index + 1}` : criterion.text}`}
                    items={[
                        {
                            label: 'Editar criterio',
                            icon: Pencil,
                            onSelect: () => row.onEdit(true),
                        },
                        {
                            label: required
                                ? 'Marcar como deseable'
                                : 'Marcar como indispensable',
                            icon: ArrowLeftRight,
                            onSelect: () =>
                                row.onChange({
                                    kind: required ? 'preferred' : 'required',
                                }),
                        },
                        {
                            label: 'Quitar criterio',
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
