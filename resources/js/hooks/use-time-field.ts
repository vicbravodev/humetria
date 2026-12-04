import type { KeyboardEvent } from 'react';
import { useHeldValue } from '@/hooks/use-held-value';
import { useIsMobile } from '@/hooks/use-mobile';
import { usePickerPopover } from '@/hooks/use-picker-popover';
import { useTypedField } from '@/hooks/use-typed-field';
import { textProblem } from '@/lib/text-problem';
import type { Voice } from '@/lib/text-problem';
import { maskTimeText, parseTimeText, stepTime } from '@/lib/time-text';

export type TimeFieldProps = {
    defaultValue?: string | undefined;
    /** The time, when the page holds it (HH:mm); without it the field keeps its own. */
    value?: string | undefined;
    onChange?: ((value: string) => void) | undefined;
    /** How far the arrow keys move it, in minutes. */
    step?: number;
    voice?: Voice;
};

/** A field's time as typed and as HH:mm, the arrow keys that move it and its grid. */
export function useTimeField({
    defaultValue = '',
    value: held,
    onChange,
    step = 15,
    voice = 'tu',
}: TimeFieldProps) {
    const [value, setValue] = useHeldValue(defaultValue, held, onChange);
    const field = useTypedField(value, setValue, {
        read: parseTimeText,
        write: (time) => (parseTimeText(time).kind === 'ok' ? time : ''),
        mask: maskTimeText,
    });

    const popover = usePickerPopover();

    return {
        value,
        field,
        popover,
        mobile: useIsMobile(),
        problem:
            field.problem === undefined
                ? undefined
                : textProblem(field.problem, { kind: 'time', voice }),
        keys: (event: KeyboardEvent<HTMLInputElement>) => {
            // The arrow alone moves the time; with Alt it goes into the grid.
            if (event.altKey && event.key === 'ArrowDown') {
                popover.fieldKeys(event);

                return;
            }

            // Enter sends the form: the text goes as HH:mm.
            if (event.key === 'Enter') {
                field.leave();
            }

            if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
                event.preventDefault();
                field.pick(
                    stepTime(value, event.key === 'ArrowUp' ? step : -step),
                );
            }
        },
    };
}
