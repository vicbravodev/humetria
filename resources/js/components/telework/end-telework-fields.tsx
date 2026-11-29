import DatePicker from '@/components/humetria/date-picker';
import InputError from '@/components/humetria/input-error';
import OptionCardGroup from '@/components/humetria/option-card-group';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { END_REASONS } from '@/lib/telework/roster';
import type { TeleworkerSummary } from '@/types';

/** Why, from which day and the note of ending a period. */
export default function EndTeleworkFields({
    teleworker,
    errors,
}: {
    teleworker: TeleworkerSummary;
    errors: Partial<Record<string, string>>;
}) {
    return (
        <>
            <OptionCardGroup
                name="reason"
                legend="Motivo"
                options={END_REASONS}
                error={errors['reason']}
            />
            <div className="grid gap-2">
                <Label htmlFor="end-date">Fecha</Label>
                <DatePicker
                    id="end-date"
                    name="ended_on"
                    defaultValue={teleworker.today}
                    min={teleworker.startedOn ?? undefined}
                    invalid={errors['ended_on'] !== undefined}
                    describedBy="end-date-error"
                />
                <InputError id="end-date-error" message={errors['ended_on']} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="end-note" optional>
                    Nota
                </Label>
                <Textarea
                    id="end-note"
                    name="note"
                    aria-invalid={
                        errors['note'] === undefined ? undefined : true
                    }
                />
                <InputError message={errors['note']} />
            </div>
        </>
    );
}
