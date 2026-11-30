import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { ExpensePolicyRow } from '@/types';

/** The staff group a policy goes to: unionized or trusted. */
export default function PolicyStaffGroupField({
    defaultValue,
    error,
}: {
    defaultValue: ExpensePolicyRow['staffGroup'] | undefined;
    error: string | undefined;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor="policy-staff-group">Grupo de personal</Label>
            <Select name="staff_group" defaultValue={defaultValue ?? undefined}>
                <SelectTrigger
                    id="policy-staff-group"
                    aria-invalid={error !== undefined || undefined}
                >
                    <SelectValue placeholder="Elige el grupo" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="unionized">Sindicalizados</SelectItem>
                    <SelectItem value="trusted">De confianza</SelectItem>
                </SelectContent>
            </Select>
            <InputError message={error} />
        </div>
    );
}
