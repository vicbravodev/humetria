import { useState } from 'react';
import TimeGrid from '@/components/humetria/time-grid';
import { PickerProblem, PickerSheet, PickerText } from '@/components/ui/picker';
import { useTimeField } from '@/hooks/use-time-field';
import type { Voice } from '@/lib/text-problem';
import { parseTimeText, sayTime } from '@/lib/time-text';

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

const words: Record<Voice, { hint: string; empty: string }> = {
    tu: {
        hint: 'Toca la hora y después los minutos.',
        empty: 'Elige una hora: no puede quedar vacía.',
    },
    usted: {
        hint: 'Toque la hora y después los minutos.',
        empty: 'Elija una hora: no puede quedar vacía.',
    },
};

/**
 * A time field on a phone: the time large, to type in and read in words, and the grid under it. The field changes only
 * with «Listo» (or «Borrar»): closing the sheet any other way keeps the time it had. «Listo» never empties a required one.
 */
export default function TimePickerSheet({
    id,
    title,
    voice,
    value,
    onPick,
    required,
    ...sheet
}: Props) {
    const [draft, setDraft] = useState(value);
    const [wasOpen, setWasOpen] = useState(sheet.open);
    const { field, problem } = useTimeField({
        value: draft,
        onChange: setDraft,
        voice,
    });
    const [refused, setRefused] = useState(false);
    const typedId = `${id}-typed`;
    const said = sayTime(draft);
    const { hint, empty } = words[voice];
    // Why «Listo» did not close: the text is no time, or a required time was left empty.
    const why = problem ?? (refused && draft === '' ? empty : undefined);
    const done = () => {
        // A text that is no time stays on screen, saying why, instead of emptying the field.
        const invalid = parseTimeText(field.text).kind === 'invalid';

        if (invalid || (required && draft === '')) {
            field.leave();
            setRefused(true);
            document.getElementById(typedId)?.scrollIntoView();

            return false;
        }

        onPick(draft);

        return true;
    };

    // Each opening starts from the field's time.
    if (sheet.open !== wasOpen) {
        setWasOpen(sheet.open);

        if (sheet.open) {
            setDraft(value);
            field.reset();
            setRefused(false);
        }
    }

    return (
        <PickerSheet
            {...sheet}
            title={title}
            hint={hint}
            onClear={required ? undefined : () => onPick('')}
            onDone={done}
        >
            <div className="grid w-full max-w-80 gap-1.5">
                <PickerText
                    id={typedId}
                    field={field}
                    label="Hora"
                    placeholder="hh:mm"
                    inputMode="numeric"
                    invalid={why !== undefined}
                    describedBy={[
                        said && `${typedId}-reading`,
                        why && `${typedId}-problem`,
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
                <PickerProblem id={`${typedId}-problem`} message={why} />
            </div>
            <TimeGrid value={draft} onPick={field.pick} />
        </PickerSheet>
    );
}
