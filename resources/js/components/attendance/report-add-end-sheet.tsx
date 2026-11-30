import { useState } from 'react';
import ReportEndDayField from '@/components/attendance/report-end-day-field';
import ReportOpenDay from '@/components/attendance/report-open-day';
import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import TimePicker from '@/components/humetria/time-picker';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { SheetTrigger } from '@/components/ui/sheet';
import { Textarea } from '@/components/ui/textarea';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { addedEndAt } from '@/lib/attendance/report-add-end';
import { dayTitle } from '@/lib/attendance/week-text';
import { add } from '@/routes/tenant/attendance/marks';
import type { ReportMark, ReportPerson } from '@/types';

/**
 * RH adds the end a day of the report is missing (ASI-M6), with no request first: the person may have left and can no longer
 * ask. A new mark by RH with its note, the same day or the next one (a night); the start stays and the answered week reopens.
 */
export default function ReportAddEndSheet({
    person,
    date,
    start,
    timezone,
}: {
    person: Pick<ReportPerson, 'id' | 'name' | 'jobTitle' | 'active'>;
    date: string;
    start: ReportMark;
    timezone: string;
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);
    const [nextDay, setNextDay] = useState(false);
    const [time, setTime] = useState('');
    const title = dayTitle(date).toLowerCase();

    return (
        <FormSheet
            open={open}
            onOpenChange={setOpen}
            title={`Agregar la salida del ${title}`}
            description="Se agrega como una marca nueva a tu nombre, con tu nota. Si su semana ya tenía respuesta, se reabre."
            form={add.form({ tenant: tenantSlug, employee: person.id })}
            submit="Agregar salida"
            trigger={
                <SheetTrigger asChild>
                    <Button size="sm">Agregar salida</Button>
                </SheetTrigger>
            }
        >
            {(errors, clearErrors) => (
                <>
                    <ReportOpenDay
                        person={person}
                        start={start}
                        timezone={timezone}
                    />
                    <ReportEndDayField
                        date={date}
                        nextDay={nextDay}
                        onChange={setNextDay}
                    />
                    <div className="grid gap-2">
                        <Label htmlFor="end-time">Hora de salida</Label>
                        <TimePicker
                            id="end-time"
                            value={time}
                            onChange={(value) => {
                                setTime(value);
                                clearErrors('at');
                            }}
                            invalid={errors['at'] !== undefined}
                            describedBy="end-time-error"
                            required
                            className="w-36"
                        />
                        <input type="hidden" name="type" value="end" />
                        <input
                            type="hidden"
                            name="at"
                            value={addedEndAt(date, nextDay, time)}
                        />
                        <InputError
                            id="end-time-error"
                            message={errors['at']}
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="end-note">Nota</Label>
                        <Textarea
                            id="end-note"
                            name="note"
                            required
                            minLength={10}
                            maxLength={500}
                            rows={3}
                            aria-invalid={
                                errors['note'] === undefined ? undefined : true
                            }
                            aria-describedby="end-note-hint"
                            placeholder="Por ejemplo: Salió a las 17:00; olvidó marcar su salida."
                        />
                        <span
                            id="end-note-hint"
                            className="text-sm text-muted-foreground"
                        >
                            Al menos 10 caracteres. La ven RH y la persona,
                            junto a la marca.
                        </span>
                        <InputError message={errors['note']} />
                    </div>
                </>
            )}
        </FormSheet>
    );
}
