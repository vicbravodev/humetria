import OptionCard from '@/components/humetria/option-card';
import { markName } from '@/lib/attendance/next-step';
import type { MarkType } from '@/lib/attendance/next-step';

const TYPES: MarkType[] = ['start', 'end', 'break_start', 'break_end'];

/** Which mark is missing (board «Asistencia: pedir una corrección»): four options of 48 px, two per row. */
export default function CorrectionTypeField({
    name,
    value,
    onChange,
}: {
    /** One per mark added: radios of the same name are one choice. */
    name: string;
    value: MarkType;
    onChange: (type: MarkType) => void;
}) {
    return (
        <fieldset className="grid grid-cols-2 gap-2">
            <legend className="col-span-2 mb-2 text-base font-medium">
                ¿Qué marca le faltó?
            </legend>
            {TYPES.map((type) => (
                <OptionCard
                    key={type}
                    name={name}
                    value={type}
                    checked={value === type}
                    onChange={() => onChange(type)}
                    hideInput
                    compact
                    className="min-h-12 justify-center bg-background text-center text-base"
                >
                    {markName(type)}
                </OptionCard>
            ))}
        </fieldset>
    );
}
