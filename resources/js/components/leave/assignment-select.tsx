import { useState } from 'react';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { LeavePolicyOption } from '@/types';

/** The value of «no policy»: whoever has it follows the law. */
const LAW = 'law';

/**
 * The policy of one target (the company, a staff group or a job grade) as a field of its form: «Ley» sends no policy, which
 * takes the policy away.
 */
export default function AssignmentSelect({
    label,
    value,
    options,
    error,
}: {
    label: string;
    /** The id of the policy; null for the law. */
    value: string | null;
    options: LeavePolicyOption[];
    error: string | undefined;
}) {
    const [choice, setChoice] = useState(value ?? LAW);

    return (
        <div className="grid gap-2">
            <Label htmlFor="assignment-policy">{label}</Label>
            <input
                type="hidden"
                name="policy_id"
                value={choice === LAW ? '' : choice}
            />
            <Select value={choice} onValueChange={setChoice}>
                <SelectTrigger
                    id="assignment-policy"
                    aria-describedby="assignment-policy-error"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={LAW}>Ley (sin política)</SelectItem>
                    {options.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <InputError id="assignment-policy-error" message={error} />
        </div>
    );
}
