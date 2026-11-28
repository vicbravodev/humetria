import { Plus } from 'lucide-react';
import { useState } from 'react';
import type { Dispatch, SetStateAction } from 'react';
import InputError from '@/components/humetria/input-error';
import VacancyCriterionRow from '@/components/recruitment/vacancy-criterion-row';
import { Button } from '@/components/ui/button';
import type { VacancyCriterion, VacancyCriterionDraft } from '@/types';

type Errors = Partial<Record<string, string>>;

/**
 * The criteria of the profile, in order: each one indispensable or wanted; a new one opens written in place. The list is
 * held by the editor (useProfileDraft), so a finding of the analysis can change it.
 */
export default function VacancyCriteria({
    criteria,
    setCriteria,
    errors,
}: {
    criteria: VacancyCriterionDraft[];
    setCriteria: Dispatch<SetStateAction<VacancyCriterionDraft[]>>;
    errors: Errors;
}) {
    const [editing, setEditing] = useState<number | null>(null);
    const change = (key: number, patch: Partial<VacancyCriterion>) =>
        setCriteria((current) =>
            current.map((criterion) =>
                criterion.key === key ? { ...criterion, ...patch } : criterion,
            ),
        );
    const add = () => {
        const key =
            Math.max(-1, ...criteria.map((criterion) => criterion.key)) + 1;
        setCriteria((current) => [
            ...current,
            { key, id: null, text: '', kind: 'required' },
        ]);
        setEditing(key);
    };

    return (
        <div className="flex flex-col gap-3">
            <h3 className="text-sm font-medium">Criterios</h3>
            {criteria.length > 0 && (
                <ul
                    aria-label="Criterios del perfil"
                    className="rounded-[10px] border"
                >
                    {criteria.map((criterion, index) => (
                        <VacancyCriterionRow
                            key={criterion.key}
                            criterion={criterion}
                            index={index}
                            row={{
                                editing: editing === criterion.key,
                                error: errors[`criteria.${index}.text`],
                                onEdit: (on) =>
                                    setEditing(on ? criterion.key : null),
                                onChange: (patch) =>
                                    change(criterion.key, patch),
                                onRemove: () =>
                                    setCriteria((current) =>
                                        current.filter(
                                            (other) =>
                                                other.key !== criterion.key,
                                        ),
                                    ),
                            }}
                        />
                    ))}
                </ul>
            )}
            <InputError message={errors['criteria']} />
            <Button
                type="button"
                variant="outline"
                className="self-start"
                onClick={add}
            >
                <Plus aria-hidden />
                Agregar criterio
            </Button>
        </div>
    );
}
