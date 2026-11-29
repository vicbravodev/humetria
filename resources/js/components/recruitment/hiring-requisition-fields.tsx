import { useState } from 'react';
import InputError from '@/components/humetria/input-error';
import PillChoice from '@/components/humetria/pill-choice';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { HiringRequisitionForm } from '@/types';

const WHY: { value: HiringRequisitionForm['reason']; label: string }[] = [
    { value: 'new', label: 'Plaza nueva' },
    { value: 'replacement', label: 'Reemplazo' },
];

/** The fields of «Pedir una plaza», filled with what the boss wrote when they send one again. */
export default function HiringRequisitionFields({
    before,
    errors,
}: {
    before: HiringRequisitionForm;
    errors: Partial<Record<string, string>>;
}) {
    const [why, setWhy] = useState(before.reason);
    const invalid = (field: string) =>
        errors[field] === undefined ? undefined : true;

    return (
        <>
            <div className="grid gap-2">
                <Label htmlFor="requisition-job">Puesto</Label>
                <Input
                    id="requisition-job"
                    name="job_title"
                    defaultValue={before.jobTitle}
                    maxLength={120}
                    aria-invalid={invalid('job_title')}
                />
                <InputError message={errors['job_title']} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="requisition-openings">¿Cuántas plazas?</Label>
                <Input
                    id="requisition-openings"
                    name="openings_count"
                    inputMode="numeric"
                    defaultValue={before.openingsCount}
                    aria-invalid={invalid('openings_count')}
                />
                <InputError message={errors['openings_count']} />
            </div>
            <div className="grid gap-2">
                <PillChoice
                    name="reason"
                    legend="¿Es una plaza nueva o un reemplazo?"
                    options={WHY}
                    value={why}
                    onChange={setWhy}
                />
                <InputError message={errors['reason']} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="requisition-why">¿Para qué la necesita?</Label>
                <Textarea
                    id="requisition-why"
                    name="justification"
                    rows={3}
                    maxLength={1000}
                    defaultValue={before.justification}
                    aria-invalid={invalid('justification')}
                />
                <InputError
                    message={errors['justification'] ?? errors['requisition']}
                />
            </div>
        </>
    );
}
