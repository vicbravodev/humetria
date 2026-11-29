import OptionCard from '@/components/humetria/option-card';
import { markName } from '@/lib/attendance/next-step';
import type { ReportMark } from '@/types';

/** Which mark of the day RH corrects: one option per mark in force, with its local time. */
export default function ReportMarkField({
    marks,
    value,
    onChange,
}: {
    marks: ReportMark[];
    value: string;
    onChange: (id: string) => void;
}) {
    return (
        <fieldset className="grid grid-cols-2 gap-2">
            <legend className="col-span-2 mb-2 font-medium">
                ¿Qué marca corriges?
            </legend>
            {marks.map((mark) => (
                <OptionCard
                    key={mark.id}
                    name="mark"
                    value={mark.id}
                    checked={value === mark.id}
                    onChange={() => onChange(mark.id)}
                    hideInput
                    compact
                    className="min-h-12 justify-center gap-1.5 bg-background text-center"
                >
                    {markName(mark.type)}
                    <span className="tabular-nums">{mark.time}</span>
                </OptionCard>
            ))}
        </fieldset>
    );
}
