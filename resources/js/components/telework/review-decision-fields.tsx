import { useState } from 'react';
import DatePicker from '@/components/humetria/date-picker';
import InputError from '@/components/humetria/input-error';
import OptionCardGroup from '@/components/humetria/option-card-group';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { DECISIONS, decisionNeeds } from '@/lib/telework/review';
import type { ReviewDecisionValue } from '@/types';

/** The decision of the Comisión: the three outcomes, the notes, and the plan with its date when it validates with one. */
export default function ReviewDecisionFields({
    idPrefix,
    errors,
    unfavorable = 0,
}: {
    idPrefix: string;
    errors: Partial<Record<string, string>>;
    unfavorable?: number;
}) {
    const [decision, setDecision] = useState<ReviewDecisionValue>('valid');
    const needs = decisionNeeds(decision, unfavorable);

    return (
        <>
            <OptionCardGroup
                name="decision"
                legend="Decisión"
                options={DECISIONS}
                value={decision}
                onChange={setDecision}
                error={errors['decision']}
            />
            <div className="grid gap-2">
                <Label htmlFor={`${idPrefix}-notes`}>
                    Notas{needs.notes ? ' (obligatorias)' : ' (opcionales)'}
                </Label>
                <Textarea
                    id={`${idPrefix}-notes`}
                    name="notes"
                    aria-invalid={
                        errors['notes'] === undefined ? undefined : true
                    }
                />
                <InputError message={errors['notes']} />
            </div>
            {needs.plan && (
                <>
                    <div className="grid gap-2">
                        <Label htmlFor={`${idPrefix}-plan`}>
                            Plan de acción
                        </Label>
                        <Textarea
                            id={`${idPrefix}-plan`}
                            name="action_plan"
                            aria-invalid={
                                errors['action_plan'] === undefined
                                    ? undefined
                                    : true
                            }
                        />
                        <InputError message={errors['action_plan']} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor={`${idPrefix}-due`}>
                            Fecha compromiso
                        </Label>
                        <DatePicker
                            id={`${idPrefix}-due`}
                            name="plan_due_on"
                            invalid={errors['plan_due_on'] !== undefined}
                        />
                        <InputError message={errors['plan_due_on']} />
                    </div>
                </>
            )}
        </>
    );
}
