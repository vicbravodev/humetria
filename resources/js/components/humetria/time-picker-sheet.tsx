import TimeGrid from '@/components/humetria/time-grid';
import { PickerProblem, PickerSheet, PickerText } from '@/components/ui/picker';
import { useTimeField } from '@/hooks/use-time-field';
import type { Voice } from '@/lib/text-problem';
import { sayTime } from '@/lib/time-text';

type Props = {
    /** The field's id: the sheet's own text is `${id}-typed`. */
    id: string;
    title: string;
    voice: Voice;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    value: string;
    onPick: (value: string) => void;
    /** A required time offers no «Borrar». */
    required: boolean;
};

/** A time field on a phone: the time large, to type in and read in words, and the grid under it. «Listo» closes it. */
export default function TimePickerSheet({
    id,
    title,
    voice,
    value,
    onPick,
    required,
    ...sheet
}: Props) {
    const { field, problem } = useTimeField({ value, onChange: onPick, voice });
    const typedId = `${id}-typed`;
    const said = sayTime(value);
    const hint =
        voice === 'usted'
            ? 'Toque la hora y después los minutos.'
            : 'Toca la hora y después los minutos.';

    return (
        <PickerSheet
            {...sheet}
            title={title}
            hint={hint}
            // The grid and «Borrar» go through the sheet's own text, so one that could not be read does not stay.
            onClear={required ? undefined : () => field.pick('')}
        >
            <div className="grid w-full max-w-80 gap-1.5">
                <PickerText
                    id={typedId}
                    field={field}
                    label="Hora"
                    placeholder="hh:mm"
                    inputMode="numeric"
                    invalid={problem !== undefined}
                    describedBy={[
                        said && `${typedId}-reading`,
                        problem && `${typedId}-problem`,
                    ]
                        .filter(Boolean)
                        .join(' ')}
                    className="text-2xl font-semibold"
                />
                {said !== undefined && (
                    <p id={`${typedId}-reading`} className="ph-mask text-base">
                        {said}
                    </p>
                )}
                <PickerProblem id={`${typedId}-problem`} message={problem} />
            </div>
            <TimeGrid value={value} onPick={field.pick} />
        </PickerSheet>
    );
}
