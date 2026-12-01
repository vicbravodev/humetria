import OptionCard from '@/components/humetria/option-card';
import { nextDate } from '@/lib/attendance/report-add-end';
import { dayTitle } from '@/lib/attendance/week-text';

/** Which day a missing end falls on: the day itself, or the next one for a night shift. */
export default function ReportEndDayField({
    date,
    nextDay,
    onChange,
}: {
    date: string;
    nextDay: boolean;
    onChange: (nextDay: boolean) => void;
}) {
    return (
        <fieldset className="grid gap-2 sm:grid-cols-2">
            <legend className="col-span-full mb-2 font-medium">
                ¿Qué día salió?
            </legend>
            <OptionCard
                name="end_day"
                value="same"
                checked={!nextDay}
                onChange={() => onChange(false)}
                hint={dayTitle(date)}
            >
                El mismo día
            </OptionCard>
            <OptionCard
                name="end_day"
                value="next"
                checked={nextDay}
                onChange={() => onChange(true)}
                hint={`${dayTitle(nextDate(date))}, un turno de noche`}
            >
                Al día siguiente
            </OptionCard>
        </fieldset>
    );
}
