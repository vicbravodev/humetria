import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { decisionWords, overtimeKey } from '@/lib/attendance/overtime';
import { decide } from '@/routes/tenant/attendance/overtime';
import type { OvertimeDayRow } from '@/types';

export type OvertimeChoice = {
    verdict: 'authorized' | 'not_authorized';
    /** The queue's rows or a day of the person's page: who, which day and the minutes RH read. */
    days: Pick<OvertimeDayRow, 'employeeId' | 'name' | 'date' | 'minutes'>[];
};

/**
 * The reason of a decision on one day or on the chosen ones (board Motivo): the days go with the minutes RH read, so a day
 * that changed since is not decided and the server says so.
 */
export default function OvertimeDialog({
    choice,
    onOpenChange,
    onAccepted,
}: {
    choice: OvertimeChoice;
    onOpenChange: (open: boolean) => void;
    onAccepted: () => void;
}) {
    const tenantSlug = useTenantSlug();
    const words = decisionWords(choice.verdict, choice.days);

    return (
        <FormDialog
            open
            onOpenChange={onOpenChange}
            title={words.title}
            description={
                <>
                    <span className="ph-mask">{words.what}</span>
                    {words.rest}
                </>
            }
            form={decide.form({ tenant: tenantSlug })}
            submit={words.submit}
            onAccepted={onAccepted}
        >
            {(errors) => (
                <div className="grid gap-2">
                    <input
                        type="hidden"
                        name="decision"
                        value={choice.verdict}
                    />
                    {choice.days.map((day, place) => (
                        <span key={overtimeKey(day)} className="hidden">
                            <input
                                type="hidden"
                                name={`days[${place}][employee_id]`}
                                value={day.employeeId}
                            />
                            <input
                                type="hidden"
                                name={`days[${place}][date]`}
                                value={day.date}
                            />
                            <input
                                type="hidden"
                                name={`days[${place}][minutes]`}
                                value={day.minutes}
                            />
                        </span>
                    ))}
                    <Label htmlFor="overtime-reason">Motivo</Label>
                    <Textarea
                        id="overtime-reason"
                        name="reason"
                        rows={3}
                        aria-invalid={
                            errors['reason'] === undefined ? undefined : true
                        }
                    />
                    <InputError message={errors['reason'] ?? errors['days']} />
                </div>
            )}
        </FormDialog>
    );
}
